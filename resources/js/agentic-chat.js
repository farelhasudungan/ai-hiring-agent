/**
 * Progressive SSE transport for the Agentic Chat workspace.
 *
 * Livewire owns validation, the submission gate (`isProcessing`) and the
 * persistence trigger; this module only streams the answer into the DOM and
 * reports the outcome back through Livewire methods, so the disabled state and
 * loading copy are never decorative.
 */

const DEFAULT_STREAM_TIMEOUT_MS = 120_000;

/** Timeout is 120s by default and can be overridden per workspace via data attribute. */
function streamTimeout() {
    const configured = Number(root()?.dataset.streamTimeout);

    return Number.isFinite(configured) && configured > 0 ? configured : DEFAULT_STREAM_TIMEOUT_MS;
}

const state = {
    controller: null,
    streaming: false,
    timedOut: false,
    cancelledOnServer: false,
};

let composerLock = null;

const selectors = {
    root: '[data-agentic-chat]',
    messages: '[data-chat-messages]',
    form: '[data-chat-form]',
    input: '[data-chat-input]',
    send: '[data-chat-send]',
    counter: '[data-chat-counter]',
    status: '[data-chat-status]',
    session: '[data-chat-session]',
    newChat: '[data-chat-new]',
    cancel: '[data-chat-cancel]',
    optimistic: '[data-chat-optimistic]',
    meta: {
        model: '[data-meta-model]',
        provider: '[data-meta-provider]',
        promptTokens: '[data-meta-prompt-tokens]',
        completionTokens: '[data-meta-completion-tokens]',
        totalTokens: '[data-meta-total-tokens]',
    },
};

const root = () => document.querySelector(selectors.root);
const messages = () => root()?.querySelector(selectors.messages);

/**
 * Resolve the workspace component through Livewire's public JS API.
 *
 * `window.Livewire.find(wire:id)` returns the `$wire`-style proxy in Livewire 4
 * and the component instance (which exposes `$wire`) in Livewire 3. Both expose
 * `call()`, the documented way to invoke public PHP methods from a script.
 */
function wire() {
    const element = root();

    if (!element || typeof window.Livewire?.find !== 'function') {
        return null;
    }

    const componentId = element.getAttribute('wire:id') ?? element.__livewire?.id ?? null;

    if (!componentId) {
        return null;
    }

    try {
        const found = window.Livewire.find(componentId);
        const proxy = found?.$wire;

        // Only a real object is a proxy; Livewire 4 returns one that resolves
        // `. $wire` to a method fallback, so prefer the found object there.
        if (proxy && typeof proxy === 'object') {
            return proxy;
        }

        return found && typeof found === 'object' ? found : null;
    } catch {
        return null;
    }
}

/**
 * Invoke a public Livewire method; resolves `false` when the component is not
 * reachable so every caller can fall back to a safe recovery.
 */
async function callLivewire(method, ...params) {
    const component = wire();

    if (!component) {
        return false;
    }

    try {
        if (typeof component.call === 'function') {
            await component.call(method, ...params);
        } else {
            await component[method](...params);
        }

        return true;
    } catch (error) {
        console.error(`[roku] Livewire method "${method}" failed.`, error);

        return false;
    }
}

/**
 * Last-resort recovery: a reload re-mounts the component with isProcessing = false.
 */
function recoverWorkspace() {
    window.location.reload();
}

function setText(selector, value) {
    const element = root()?.querySelector(selector);

    if (element) {
        element.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
    }
}

function setStatus(message) {
    const element = root()?.querySelector(selectors.status);

    if (element) {
        element.textContent = message;
    }
}

function scrollToLatest() {
    const container = messages();

    if (container) {
        container.scrollTop = container.scrollHeight;
    }
}

function updateCounter(input) {
    const counter = root()?.querySelector(selectors.counter);

    if (counter && input) {
        counter.textContent = String(input.value.length);
    }
}

const sendButton = () => root()?.querySelector(selectors.send);

/**
 * Livewire releases its own submit button as soon as its request ends, which is
 * before the SSE stream finishes. Hold the button disabled for the whole pending
 * operation by re-asserting the lock whenever Livewire clears it.
 */
function lockComposer() {
    const button = sendButton();

    if (button) {
        button.disabled = true;
    }

    composerLock?.disconnect();
    composerLock = new MutationObserver(() => {
        const current = sendButton();

        if (current && state.streaming && !current.disabled) {
            current.disabled = true;
        }
    });
    composerLock.observe(root(), { attributes: true, attributeFilter: ['disabled'], subtree: true });
}

function unlockComposer() {
    composerLock?.disconnect();
    composerLock = null;

    const button = sendButton();

    if (button) {
        button.disabled = false;
    }
}

function autoGrow(input) {
    input.style.height = 'auto';
    input.style.height = `${Math.min(input.scrollHeight, 140)}px`;
}

function appendUserBubble(prompt) {
    const template = root()?.querySelector('[data-chat-user-template]');
    const node = template?.content?.firstElementChild?.cloneNode(true);

    if (!node) {
        return;
    }

    node.querySelector('[data-chat-user-text]').textContent = prompt;
    messages()?.append(node);
    scrollToLatest();
}

function appendAssistantBubble() {
    const template = root()?.querySelector('[data-chat-assistant-template]');
    const node = template?.content?.firstElementChild?.cloneNode(true);

    if (!node) {
        return null;
    }

    messages()?.append(node);
    scrollToLatest();

    return {
        node,
        text: node.querySelector('[data-chat-stream-text]'),
        typing: node.querySelector('[data-chat-typing]'),
    };
}

function removeOptimisticBubbles() {
    root()?.querySelectorAll(selectors.optimistic).forEach((node) => node.remove());
}

function updateMeta(metadata) {
    const tokens = metadata?.tokens ?? {};

    setText(selectors.meta.model, metadata?.model_used);
    setText(selectors.meta.provider, metadata?.provider);
    setText(selectors.meta.promptTokens, tokens.prompt);
    setText(selectors.meta.completionTokens, tokens.completion);
    setText(selectors.meta.totalTokens, tokens.total);
}

function parseEventBlock(block) {
    let event = 'message';
    const data = [];

    block.split('\n').forEach((line) => {
        if (line.startsWith('event:')) {
            event = line.slice(6).trim();
        } else if (line.startsWith('data:')) {
            data.push(line.slice(5).trim());
        }
    });

    return { event, data: data.join('\n') };
}

/**
 * Hand the persisted session back to Livewire so the panel re-renders from the
 * database, the sidebar highlights it, and the processing flag is released.
 */
async function syncWithServer(metadata) {
    const persistedSessionId = Number(metadata?.session_id);

    if (!Number.isInteger(persistedSessionId) || persistedSessionId <= 0) {
        // Streamed but not persisted: without a session id the panel cannot
        // reconcile from the database, so reload to show the real state.
        recoverWorkspace();

        return;
    }

    if (!(await callLivewire('conversationCompleted', persistedSessionId))) {
        recoverWorkspace();
    }
}

async function reportFailure(message) {
    setStatus('Permintaan gagal.');

    if (!(await callLivewire('conversationFailed', message))) {
        recoverWorkspace();
    }
}

async function reportCancelled() {
    setStatus('Permintaan dibatalkan.');

    if (!(await callLivewire('cancelProcessing'))) {
        recoverWorkspace();
    }
}

async function readStream(body, live) {
    const reader = body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let metadata = null;

    const handleBlock = (block) => {
        const { event, data } = parseEventBlock(block);

        if (data === '') {
            return false;
        }

        if (data === '[DONE]') {
            return true;
        }

        let payload;

        try {
            payload = JSON.parse(data);
        } catch {
            return false;
        }

        if (event === 'error' || payload.status === 'error') {
            throw new Error(payload.message || 'Streaming gagal diproses.');
        }

        if (typeof payload.chunk === 'string') {
            const isFirstText = (live?.text?.textContent ?? '') === '';
            const chunk = isFirstText ? payload.chunk.replace(/^[\r\n]+/, '') : payload.chunk;

            if (chunk !== '') {
                live?.typing?.remove();
                live?.text?.append(document.createTextNode(chunk));
                scrollToLatest();
            }

            return false;
        }

        if (payload.status === '[DONE]') {
            metadata = payload;

            return true;
        }

        return false;
    };

    while (true) {
        const { value, done } = await reader.read();

        if (done) {
            break;
        }

        buffer += decoder.decode(value, { stream: true });

        let boundary = buffer.indexOf('\n\n');

        while (boundary !== -1) {
            const block = buffer.slice(0, boundary);
            buffer = buffer.slice(boundary + 2);

            if (handleBlock(block)) {
                return metadata;
            }

            boundary = buffer.indexOf('\n\n');
        }
    }

    if (buffer.trim() !== '' && handleBlock(buffer)) {
        return metadata;
    }

    throw new Error('Streaming berakhir tanpa penanda selesai. Silakan ulangi permintaan.');
}

async function startStream({ prompt, sessionId }) {
    const element = root();
    const promptText = typeof prompt === 'string' ? prompt.trim() : '';

    if (!element) {
        // The workspace was replaced or removed; nothing left to unlock here.
        return;
    }

    if (state.streaming) {
        // A duplicate submission; the server already rejected it, so the
        // running stream stays the single owner of the processing state.
        return;
    }

    if (promptText === '') {
        // Nothing to stream, so release the server-side processing flag.
        await reportCancelled();

        return;
    }

    state.streaming = true;
    state.timedOut = false;
    state.cancelledOnServer = false;
    lockComposer();
    setStatus('Menunggu jawaban dari penyedia LLM…');

    appendUserBubble(promptText);
    const live = appendAssistantBubble();

    const controller = new AbortController();
    const timeout = window.setTimeout(() => {
        state.timedOut = true;
        controller.abort();
    }, streamTimeout());

    state.controller = controller;

    try {
        const response = await fetch(element.dataset.streamUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'text/event-stream',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({
                prompt: promptText,
                session_id: sessionId ? Number(sessionId) : null,
            }),
            signal: controller.signal,
        });

        if (!response.ok || !response.body) {
            const payload = await response.json().catch(() => ({}));

            throw new Error(payload.message || 'Permintaan tidak dapat diproses.');
        }

        const metadata = await readStream(response.body, live);

        live?.typing?.remove();

        if (metadata) {
            updateMeta(metadata);
        }

        setStatus('Jawaban selesai diterima.');
        removeOptimisticBubbles();
        await syncWithServer(metadata);
        scrollToLatest();
        root()?.querySelector(selectors.input)?.focus();
    } catch (error) {
        live?.node?.remove();
        removeOptimisticBubbles();

        if (error.name === 'AbortError' && !state.timedOut) {
            // The server action that cancelled already resets the state, so no
            // extra round trip is queued behind the closing stream request.
            if (state.cancelledOnServer) {
                setStatus('Permintaan dibatalkan.');

                return;
            }

            // Session switch or navigation cancelled the stream on purpose.
            await reportCancelled();

            return;
        }

        await reportFailure(
            state.timedOut
                ? `Permintaan melebihi batas waktu ${Math.round(streamTimeout() / 1000)} detik. Silakan ulangi.`
                : error.message || 'Koneksi ke layanan LLM terputus.'
        );
    } finally {
        window.clearTimeout(timeout);
        state.streaming = false;
        state.controller = null;
        unlockComposer();
    }
}

export function initAgenticChat() {
    // Livewire dispatches this after `sendPrompt` validates and clears the input.
    window.addEventListener('stream-requested', (event) => {
        const detail = event.detail ?? {};
        const input = root()?.querySelector(selectors.input);

        if (input) {
            input.style.height = 'auto';
        }

        startStream({ prompt: detail.prompt, sessionId: detail.sessionId ?? null });
    });

    document.addEventListener('submit', (event) => {
        // Livewire owns submission (wire:submit); only guard non-Livewire forms.
        if (event.target.closest?.(selectors.form) && !event.target.hasAttribute('wire:submit')) {
            event.preventDefault();
        }
    });

    document.addEventListener('keydown', (event) => {
        const input = event.target.closest?.(selectors.input);

        if (!input || event.key !== 'Enter' || event.shiftKey || event.isComposing) {
            return;
        }

        event.preventDefault();
        input.form?.requestSubmit();
    });

    document.addEventListener('input', (event) => {
        const input = event.target.closest?.(selectors.input);

        if (input) {
            autoGrow(input);
            updateCounter(input);
        }
    });

    // The workspace's "Batalkan" action resets the server state; stop the fetch too.
    window.addEventListener('stream-cancelled', () => {
        state.controller?.abort();
    });

    document.addEventListener('click', (event) => {
        // "Batalkan" also sends a Livewire action; stop reading chunks at once.
        if (event.target.closest?.(selectors.cancel)) {
            state.cancelledOnServer = true;
            state.controller?.abort();

            return;
        }

        // Switching conversations intentionally cancels an in-flight stream.
        if (event.target.closest?.(selectors.newChat) || event.target.closest?.(selectors.session)) {
            state.controller?.abort();
        }
    });
}
