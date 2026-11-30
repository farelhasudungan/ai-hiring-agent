/**
 * Progressive SSE transport for the Agentic Chat workspace.
 *
 * Livewire owns validation, the submission gate (`isProcessing`) and the
 * persistence trigger; this module only streams the answer into the DOM and
 * reports the outcome back through Livewire methods, so the disabled state and
 * loading copy are never decorative.
 */

const STREAM_TIMEOUT_MS = 120_000;

const state = {
    controller: null,
    streaming: false,
    timedOut: false,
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
const wire = () => root()?.$wire;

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
    input.style.height = `${Math.min(input.scrollHeight, 200)}px`;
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
 * database and the processing flag is released.
 */
async function syncWithServer(sessionId) {
    const component = wire();

    if (!sessionId || !component) {
        window.location.reload();

        return;
    }

    try {
        await component.call('conversationCompleted', sessionId);
    } catch {
        window.location.reload();
    }
}

async function reportFailure(message) {
    setStatus('Permintaan gagal.');

    const component = wire();

    if (!component) {
        return;
    }

    try {
        await component.call('conversationFailed', message);
    } catch {
        window.location.reload();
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
            live?.typing?.remove();
            live?.text?.append(document.createTextNode(payload.chunk));
            scrollToLatest();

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

    if (!element || state.streaming || promptText === '') {
        return;
    }

    state.streaming = true;
    state.timedOut = false;
    lockComposer();
    setStatus('Menunggu jawaban dari penyedia LLM…');

    appendUserBubble(promptText);
    const live = appendAssistantBubble();

    const controller = new AbortController();
    const timeout = window.setTimeout(() => {
        state.timedOut = true;
        controller.abort();
    }, STREAM_TIMEOUT_MS);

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
        await syncWithServer(metadata?.session_id);
        scrollToLatest();
        root()?.querySelector(selectors.input)?.focus();
    } catch (error) {
        live?.node?.remove();
        removeOptimisticBubbles();

        if (error.name === 'AbortError' && !state.timedOut) {
            // Session switch or navigation cancelled the stream on purpose.
            await reportFailure('Permintaan dibatalkan.');

            return;
        }

        await reportFailure(
            state.timedOut
                ? 'Permintaan melebihi batas waktu 120 detik. Silakan ulangi.'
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

    // Switching conversations intentionally cancels an in-flight stream.
    document.addEventListener('click', (event) => {
        if (event.target.closest?.(selectors.newChat) || event.target.closest?.(selectors.session)) {
            state.controller?.abort();
        }
    });
}
