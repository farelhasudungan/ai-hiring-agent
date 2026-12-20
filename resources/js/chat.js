import { icon } from './icons';

const element = (tag, className, text) => {
    const node = document.createElement(tag);
    node.className = className;

    if (text !== undefined && text !== null) {
        node.textContent = text;
    }

    return node;
};

const growTextarea = (textarea) => {
    textarea.style.height = 'auto';
    const height = Math.min(textarea.scrollHeight, 192);
    textarea.style.height = `${height}px`;
    textarea.style.overflowY = textarea.scrollHeight > 192 ? 'auto' : 'hidden';
};

/**
 * Enter sends, Shift+Enter inserts a new line, and the box grows with its text.
 */
const updateCounter = (textarea) => {
    const counter = textarea.closest('form')?.querySelector('[data-chat-counter]');

    if (!counter) {
        return;
    }

    const max = Number.parseInt(counter.dataset.max, 10);
    const length = textarea.value.length;

    counter.hidden = !(max > 0 && length >= max * 0.7);
    counter.textContent = `${length.toLocaleString('en-US')} / ${max.toLocaleString('en-US')}`;
    counter.classList.toggle('text-warning-fg', length >= max * 0.9);
    counter.classList.toggle('text-muted', length < max * 0.9);
};

document.querySelectorAll('[data-chat-input]').forEach((textarea) => {
    textarea.addEventListener('input', () => {
        growTextarea(textarea);
        updateCounter(textarea);
    });
    textarea.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            textarea.form?.requestSubmit();
        }
    });
    growTextarea(textarea);
    updateCounter(textarea);
});

document.querySelectorAll('[data-chat-example]').forEach((button) => {
    button.addEventListener('click', () => {
        const textarea = button.closest('form')?.querySelector('[data-chat-input]');

        if (textarea && !textarea.disabled) {
            textarea.value = button.dataset.chatExample;
            growTextarea(textarea);
            updateCounter(textarea);
            textarea.focus();
        }
    });
});

/**
 * Appends inline markdown (**bold**, *italic*, `code`, <br>). Built with DOM
 * nodes only, never innerHTML, so AI output can not inject markup.
 */
const appendInline = (parent, text) => {
    text.split(/<br\s*\/?>/i).forEach((segment, index) => {
        if (index > 0) {
            parent.append(document.createElement('br'));
        }

        segment.split(/(\*\*[^*]+\*\*|`[^`]+`|\*[^*\s][^*]*\*)/g).forEach((part) => {
            if (/^\*\*[^*]+\*\*$/.test(part)) {
                parent.append(element('strong', 'font-semibold', part.slice(2, -2)));
            } else if (/^`[^`]+`$/.test(part)) {
                parent.append(element('code', 'rounded-md bg-fill px-1.5 py-0.5 font-mono text-[0.9em]', part.slice(1, -1)));
            } else if (/^\*[^*\s][^*]*\*$/.test(part)) {
                parent.append(element('em', 'italic', part.slice(1, -1)));
            } else if (part !== '') {
                parent.append(document.createTextNode(part));
            }
        });
    });
};

const tableCells = (line) => line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((cell) => cell.trim());

const isTableSeparator = (line) => /^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?\s*$/.test(line ?? '') && (line ?? '').includes('-');

const isTableRow = (line) => /^\s*\|.*\|?\s*$/.test(line ?? '') && (line ?? '').includes('|');

const buildTable = (header, rows) => {
    const wrapper = element('div', 'overflow-x-auto rounded-xl border border-line');
    const table = element('table', 'w-full border-collapse text-left text-sm');
    const head = element('tr', 'bg-fill');

    header.forEach((cell) => {
        const th = element('th', 'px-3 py-2 font-medium whitespace-nowrap');
        appendInline(th, cell);
        head.append(th);
    });

    const thead = element('thead', '');
    thead.append(head);
    table.append(thead);

    const body = element('tbody', '');

    rows.forEach((cells) => {
        const tr = element('tr', 'border-t border-line align-top');

        header.forEach((_, index) => {
            const td = element('td', 'px-3 py-2');
            appendInline(td, cells[index] ?? '');
            tr.append(td);
        });

        body.append(tr);
    });

    table.append(body);
    wrapper.append(table);

    return wrapper;
};

/**
 * Minimal markdown: headings, paragraphs, bullets, numbered items, tables,
 * horizontal rules and inline formatting.
 */
const renderMarkdown = (target, source) => {
    target.replaceChildren();

    const lines = source.split('\n');
    let list = null;

    for (let index = 0; index < lines.length; index++) {
        const line = lines[index];

        if (isTableRow(line) && isTableSeparator(lines[index + 1])) {
            const rows = [];
            let cursor = index + 2;

            while (cursor < lines.length && isTableRow(lines[cursor])) {
                rows.push(tableCells(lines[cursor]));
                cursor++;
            }

            list = null;
            target.append(buildTable(tableCells(line), rows));
            index = cursor - 1;

            continue;
        }

        const bullet = /^\s*[-*•]\s+(.*)$/.exec(line);
        const numbered = /^\s*\d+[.)]\s+(.*)$/.exec(line);
        const item = bullet ?? numbered;

        if (item) {
            const type = bullet ? 'ul' : 'ol';

            if (!list || list.tagName.toLowerCase() !== type) {
                list = element(type, `${bullet ? 'list-disc' : 'list-decimal'} flex flex-col gap-1 pl-5`);
                target.append(list);
            }

            const li = element('li', '');
            appendInline(li, item[1]);
            list.append(li);

            continue;
        }

        list = null;

        if (/^\s*([-*_])\1{2,}\s*$/.test(line)) {
            target.append(element('hr', 'border-line my-1'));
        } else if (/^#{1,6}\s+/.test(line)) {
            const heading = element('p', 'pt-1 text-lg font-semibold');
            appendInline(heading, line.replace(/^#{1,6}\s+/, ''));
            target.append(heading);
        } else if (line.trim() !== '') {
            const paragraph = element('p', '');
            appendInline(paragraph, line);
            target.append(paragraph);
        }
    }
};

/**
 * Accessible tabs: click or arrow keys switch between the Chat and History panels.
 */
document.querySelectorAll('[data-chat-tabs]').forEach((tabs) => {
    const buttons = [...tabs.querySelectorAll('[data-chat-tab]')];

    const select = (button, focus = false) => {
        buttons.forEach((item) => {
            const active = item === button;

            item.setAttribute('aria-selected', active ? 'true' : 'false');
            item.tabIndex = active ? 0 : -1;
            document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
        });

        if (focus) {
            button.focus();
        }
    };

    buttons.forEach((button, index) => {
        button.addEventListener('click', () => select(button));
        button.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];

            if (step) {
                event.preventDefault();
                select(buttons[(index + step + buttons.length) % buttons.length], true);
            }
        });
    });
});

/**
 * One shared confirmation dialog for every delete button.
 */
const deleteDialog = document.getElementById('chat-delete-dialog');

if (deleteDialog) {
    const deleteForm = deleteDialog.querySelector('[data-chat-delete-form]');
    const deleteName = deleteDialog.querySelector('[data-chat-delete-name]');

    document.querySelectorAll('[data-chat-delete]').forEach((button) => {
        button.addEventListener('click', () => {
            deleteForm.action = button.dataset.chatDelete;
            deleteName.textContent = `"${button.dataset.chatDeleteTitle}"`;
            deleteDialog.showModal();
        });
    });

    deleteDialog.querySelector('[data-chat-delete-cancel]').addEventListener('click', () => deleteDialog.close());
    deleteDialog.addEventListener('click', (event) => {
        if (event.target === deleteDialog) {
            deleteDialog.close();
        }
    });
}

const root = document.querySelector('[data-chat]');

if (root) {
    const scroller = root.querySelector('[data-chat-scroll]');
    const list = root.querySelector('[data-chat-messages]');
    const form = root.querySelector('[data-chat-form]');
    const input = form.querySelector('[data-chat-input]');
    const submit = form.querySelector('[data-chat-submit]');
    const providerReady = !input.disabled;

    const scrollToEnd = () => scroller.scrollTo({ top: scroller.scrollHeight });

    const addMessage = (role) => {
        if (role === 'user') {
            const row = element('div', 'flex animate-fade-up justify-end');
            const bubble = element('div', 'max-w-[85%] rounded-3xl rounded-br-lg bg-ink px-5 py-3 text-base text-paper whitespace-pre-wrap wrap-anywhere');

            row.append(bubble);
            list.append(row);

            return { bubble, cards: null };
        }

        const row = element('div', 'flex animate-fade-up gap-4');
        row.dataset.chatRow = '';
        const avatar = element('span', 'flex size-8 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-bold text-paper', 'R');
        avatar.setAttribute('aria-hidden', 'true');

        const body = element('div', 'flex min-w-0 flex-1 flex-col gap-3');
        const trace = element('div', 'hidden');
        const bubble = element('div', 'flex flex-col gap-3 text-base leading-relaxed wrap-anywhere');
        const cards = element('div', 'flex flex-col gap-2');
        const actions = element('div', 'flex items-center gap-1');

        body.append(trace, bubble, cards, actions);
        row.append(avatar, body);
        list.append(row);

        return { trace, bubble, cards, actions };
    };

    const formatWorkedDuration = (ms) => {
        const seconds = Math.max(1, Math.round((Number(ms) || 0) / 1000));

        if (seconds >= 60) {
            return `${Math.round(seconds / 60)}m`;
        }

        return `${seconds}s`;
    };

    const summarizeReasoningTitle = (text) => {
        const cleaned = text
            .replace(/^\s*#{1,6}\s+/gm, '')
            .replace(/\*\*/g, '')
            .replace(/\s+/g, ' ')
            .trim();

        let stripped = cleaned;

        for (let pass = 0; pass < 3; pass++) {
            const next = stripped.replace(/^(okay|ok|alright|well|hmm+|so|wait|let'?s see|let me see|let me think)[,.\s:;!-]+/i, '').trim();

            if (next === stripped || next === '') {
                break;
            }

            stripped = next;
        }

        const sentences = stripped.match(/[^.!?]+[.!?]?/g)?.map((part) => part.trim()).filter(Boolean) ?? [];
        let title = sentences[0] ?? stripped;

        if (title.length < 20 && sentences[1]) {
            title = `${title} ${sentences[1]}`;
        }

        title = title.replace(/[.!?]+$/, '').trim();

        if (title.length > 88) {
            title = `${title.slice(0, 88).replace(/\s+\S*$/, '').trim()}…`;
        }

        if (title === '') {
            return 'AI reasoning';
        }

        return title.charAt(0).toUpperCase() + title.slice(1);
    };

    const renderToolTrace = (container, steps, { openByDefault = false, running = false, workedMs = null, collapseIfUntouched = false } = {}) => {
        if (!Array.isArray(steps) || steps.length === 0) {
            container.className = 'hidden';
            container.replaceChildren();

            return;
        }

        const existingDetails = container.querySelector(':scope > details');
        const openReasoningKeys = new Set(
            [...container.querySelectorAll('details[data-reasoning-key][open]')].map((node) => node.dataset.reasoningKey),
        );
        const userToggled = existingDetails?.dataset.userToggled === 'true';
        const shouldBeOpen = collapseIfUntouched && !userToggled
            ? false
            : (existingDetails ? existingDetails.open : openByDefault);
        const hasRunningStep = running || steps.some((step) => step.status === 'running');

        const derivedMs = workedMs
            ?? steps.find((step) => typeof step.worked_ms === 'number')?.worked_ms
            ?? steps.reduce((sum, step) => sum + (Number(step.duration_ms) || 0), 0);

        const details = element('details', 'group/trace');
        details.open = shouldBeOpen;

        if (userToggled) {
            details.dataset.userToggled = 'true';
        }

        const summary = element('summary', 'inline-flex cursor-pointer list-none items-center gap-1.5 text-sm text-muted transition hover:text-ink select-none');
        summary.addEventListener('click', () => {
            details.dataset.userToggled = 'true';
        });

        if (hasRunningStep) {
            summary.append(element('span', 'size-1.5 shrink-0 animate-pulse-dot rounded-full bg-brand'));
            summary.append(element('span', '', 'Working…'));
        } else {
            summary.append(element('span', '', `Worked for ${formatWorkedDuration(derivedMs)}`));
        }

        summary.append(icon('chevron-down', 'size-3.5 shrink-0 text-muted transition-transform duration-200 group-open/trace:rotate-180'));
        details.append(summary);

        const body = element('div', 'mt-2.5 flex flex-col gap-2.5');
        const seenReasoning = new Set();

        const appendReasoning = (text) => {
            const trimmed = typeof text === 'string' ? text.trim() : '';

            if (trimmed === '' || seenReasoning.has(trimmed)) {
                return;
            }

            seenReasoning.add(trimmed);

            const reasoningKey = `${seenReasoning.size}:${trimmed.slice(0, 48)}`;
            const thoughtDetails = element('details', 'group/thought');
            thoughtDetails.dataset.reasoningKey = reasoningKey;
            thoughtDetails.open = openReasoningKeys.has(reasoningKey);

            const thoughtSummary = element('summary', 'inline-flex max-w-full cursor-pointer list-none items-start gap-2.5 text-sm text-muted transition hover:text-ink select-none');
            thoughtSummary.append(icon('sparkles', 'mt-0.5 size-4 shrink-0 text-muted/80'));
            thoughtSummary.append(element('span', 'min-w-0 leading-snug wrap-anywhere', summarizeReasoningTitle(trimmed)));
            thoughtSummary.append(icon('chevron-down', 'mt-1 size-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-open/thought:rotate-180'));

            const thoughtBody = element('p', 'mt-2 ml-2 border-l-2 border-line pl-3 text-xs leading-relaxed text-muted whitespace-pre-wrap wrap-anywhere', trimmed);

            thoughtDetails.append(thoughtSummary, thoughtBody);
            body.append(thoughtDetails);
        };

        steps.forEach((step) => {
            if (step.type === 'reasoning') {
                appendReasoning(step.content ?? step.text);

                return;
            }

            if (step.reasoning) {
                appendReasoning(step.reasoning);
            }

            const row = element('div', 'flex items-start gap-2.5 text-sm text-muted');

            if (step.status === 'running') {
                const dotWrap = element('span', 'mt-1.5 flex size-4 shrink-0 items-center justify-center');
                dotWrap.append(element('span', 'size-2 animate-pulse-dot rounded-full bg-brand'));
                row.append(dotWrap);
            } else {
                row.append(icon(step.status === 'failed' ? 'error' : 'bot', `mt-0.5 size-4 shrink-0 ${step.status === 'failed' ? 'text-danger-fg' : 'text-muted/80'}`));
            }

            const line = step.status === 'running'
                ? (step.label ?? 'Working…')
                : (step.summary ?? step.label ?? 'Completed step');

            const textWrap = element('span', 'min-w-0 leading-snug wrap-anywhere');

            if (step.name) {
                textWrap.append(element('code', 'rounded bg-fill px-1.5 py-0.5 font-mono text-xs text-ink', step.name));
                textWrap.append(document.createTextNode(` · ${line}`));
            } else {
                textWrap.textContent = line;
            }

            row.append(textWrap);
            body.append(row);
        });

        details.append(body);
        container.className = 'block';
        container.replaceChildren(details);
    };

    const showThinking = (bubble, label = 'Thinking…') => {
        const dots = element('span', 'flex items-center gap-2 py-2 text-sm text-muted');
        dots.setAttribute('role', 'status');

        [0, 150, 300].forEach((delay) => {
            const dot = element('span', 'size-2 animate-bounce rounded-full bg-brand/70');
            dot.style.animationDelay = `${delay}ms`;
            dots.append(dot);
        });

        dots.append(element('span', '', label));
        bubble.replaceChildren(dots);
    };

    const initials = (name) => (name.match(/[\p{L}\p{N}]+/gu) ?? ['?']).slice(0, 2).map((word) => word[0].toUpperCase()).join('');

    const hue = (name) => [...name].reduce((total, character) => (total * 31 + character.charCodeAt(0)) % 360, 7);

    const scoreStyle = (score) => {
        if (score === null) {
            return 'bg-fill text-muted';
        }

        return score >= 75 ? 'bg-success-bg text-success-fg' : score >= 50 ? 'bg-warning-bg text-warning-fg' : 'bg-danger-bg text-danger-fg';
    };

    const addCards = (container, candidates) => {
        container.replaceChildren();

        candidates.forEach((candidate) => {
            const card = element('a', 'card card-hover group flex animate-fade-up flex-col gap-3 p-4');
            card.href = candidate.url;

            const head = element('div', 'flex items-center gap-3');
            const avatar = element('span', 'avatar size-9 text-xs', initials(candidate.name));
            avatar.style.setProperty('--h', String(hue(candidate.name)));
            avatar.setAttribute('aria-hidden', 'true');

            const who = element('div', 'flex min-w-0 flex-1 flex-col');
            who.append(element('span', 'truncate font-medium transition-colors group-hover:text-brand-fg', candidate.name));

            const meta = [candidate.job, candidate.recommendation?.replace('_', ' ')].filter(Boolean).join(' · ');

            if (meta) {
                who.append(element('span', 'truncate text-xs text-muted capitalize', meta));
            }

            head.append(avatar, who);
            head.append(element('span', `rounded-full px-3 py-1 text-xs font-medium whitespace-nowrap ${scoreStyle(candidate.score)}`, candidate.score === null ? 'Not screened' : `Score ${candidate.score}`));
            card.append(head);

            if (candidate.matched_skills.length > 0) {
                const skills = element('div', 'flex flex-wrap gap-1.5');
                candidate.matched_skills.slice(0, 6).forEach((skill) => skills.append(element('span', 'rounded-full bg-fill px-2.5 py-1 text-xs text-muted', skill)));
                card.append(skills);
            }

            container.append(card);
        });
    };

    const addCopyButton = (actions, getText) => {
        actions.replaceChildren();

        const button = element('button', 'inline-flex min-h-8 items-center gap-1.5 rounded-lg px-2.5 text-xs text-muted transition hover:bg-fill hover:text-ink');
        button.type = 'button';
        button.setAttribute('aria-label', 'Copy answer');
        button.append(icon('copy', 'size-3.5'), element('span', '', 'Copy'));

        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(getText());
            } catch (error) {
                window.toast?.error('Copying is not available in this browser.');

                return;
            }

            button.replaceChildren(icon('check', 'size-3.5 text-success'), element('span', '', 'Copied'));
            setTimeout(() => button.replaceChildren(icon('copy', 'size-3.5'), element('span', '', 'Copy')), 1800);
        });

        actions.append(button);
    };

    const parseEvents = (buffer) => {
        const parts = buffer.split('\n\n');
        const rest = parts.pop();
        const events = parts.map((part) => {
            const event = /^event: (.+)$/m.exec(part)?.[1];
            const data = /^data: (.+)$/m.exec(part)?.[1];

            return event && data ? { event, data: JSON.parse(data) } : null;
        });

        return { events: events.filter(Boolean), rest };
    };

    const setBusy = (busy) => {
        submit.disabled = busy || !providerReady;
        input.disabled = busy || !providerReady;
    };

    const useFallbackModel = ({ setting_id: settingId, message }) => {
        const select = root.querySelector('[data-chat-model]');

        if (select && [...select.options].some((option) => option.value === String(settingId))) {
            select.value = String(settingId);
        }

        window.toast?.warning(message, 8000);
    };

    const send = async (message) => {
        addMessage('user').bubble.textContent = message;
        setBusy(true);

        const answer = addMessage('assistant');
        showThinking(answer.bubble);
        scrollToEnd();

        try {
            const response = await fetch(root.dataset.chatUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'text/event-stream',
                    'X-CSRF-TOKEN': root.dataset.chatToken,
                },
                body: JSON.stringify({ message, ai_setting_id: root.querySelector('[data-chat-model]')?.value || null }),
            });

            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                const firstError = body.errors ? Object.values(body.errors)[0][0] : null;

                throw new Error(firstError ?? body.message ?? 'The message could not be sent.');
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            const startedAt = performance.now();
            let buffer = '';
            let text = '';
            const liveTools = [];

            while (true) {
                const { done, value } = await reader.read();

                if (done) {
                    break;
                }

                buffer += decoder.decode(value, { stream: true });

                const parsed = parseEvents(buffer);
                buffer = parsed.rest;

                parsed.events.forEach(({ event: name, data }) => {
                    if (name === 'reasoning') {
                        liveTools.push({ type: 'reasoning', content: data.text });
                        renderToolTrace(answer.trace, liveTools, { openByDefault: true, running: true });
                    } else if (name === 'tool') {
                        liveTools.push(data);
                        renderToolTrace(answer.trace, liveTools, { openByDefault: true, running: true });
                        showThinking(answer.bubble, data.label);
                    } else if (name === 'tool_result') {
                        const existingIndex = liveTools.findIndex((item) => item.type !== 'reasoning' && item.step === data.step);
                        if (existingIndex >= 0) {
                            liveTools[existingIndex] = data;
                        } else {
                            liveTools.push(data);
                        }
                        renderToolTrace(answer.trace, liveTools, { running: true });
                    } else if (name === 'candidates') {
                        addCards(answer.cards, data.candidates);
                    } else if (name === 'chunk') {
                        text += data.text;
                        renderMarkdown(answer.bubble, text);
                    } else if (name === 'done') {
                        if (liveTools.length > 0) {
                            renderToolTrace(answer.trace, liveTools, {
                                running: false,
                                workedMs: data.worked_ms ?? (performance.now() - startedAt),
                                collapseIfUntouched: true,
                            });
                        }
                    } else if (name === 'fallback') {
                        useFallbackModel(data);
                    } else if (name === 'error') {
                        throw new Error(data.message);
                    }
                });

                scrollToEnd();
            }

            if (text !== '') {
                addCopyButton(answer.actions, () => text);
            }
        } catch (error) {
            answer.bubble.closest('[data-chat-row]').remove();
            window.toast?.error(error.message);
        } finally {
            setBusy(false);
            input.focus();
        }
    };

    JSON.parse(document.getElementById('chat-history')?.textContent ?? '[]').forEach((message) => {
        const { trace, bubble, cards, actions } = addMessage(message.role);

        if (message.role === 'user') {
            bubble.textContent = message.content;
        } else {
            renderToolTrace(trace, message.tool_calls ?? [], { openByDefault: false });
            renderMarkdown(bubble, message.content);
            addCards(cards, message.candidates ?? []);
            addCopyButton(actions, () => message.content);
        }
    });

    scrollToEnd();

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const message = input.value.trim();

        if (message === '' || input.disabled) {
            return;
        }

        input.value = '';
        growTextarea(input);
        updateCounter(input);
        send(message);
    });

    if (root.dataset.chatFirstMessage && providerReady) {
        send(root.dataset.chatFirstMessage);
    } else {
        input.focus();
    }
}
