/**
 * Read-only code visualizer for the Agentic Chat workspace.
 *
 * Model output is always escaped server-side and arrives as plain text inside
 * <code>; highlight.js only decorates it with spans and never executes it.
 */

import hljs from 'highlight.js/lib/core';
import bash from 'highlight.js/lib/languages/bash';
import css from 'highlight.js/lib/languages/css';
import javascript from 'highlight.js/lib/languages/javascript';
import json from 'highlight.js/lib/languages/json';
import php from 'highlight.js/lib/languages/php';
import python from 'highlight.js/lib/languages/python';
import sql from 'highlight.js/lib/languages/sql';
import typescript from 'highlight.js/lib/languages/typescript';
import xml from 'highlight.js/lib/languages/xml';

const LANGUAGES = { bash, css, javascript, json, php, python, sql, typescript, xml };

Object.entries(LANGUAGES).forEach(([name, definition]) => hljs.registerLanguage(name, definition));

function highlight(element) {
    const source = element.textContent ?? '';

    // Livewire re-renders the panel when the session changes; only redo work
    // when the underlying code text actually differs.
    if (source === '' || element.dataset.highlightSource === source) {
        return;
    }

    element.textContent = source;
    element.dataset.highlightSource = source;
    element.removeAttribute('data-highlighted');

    hljs.highlightElement(element);
}

function highlightAll() {
    document.querySelectorAll('[data-code-highlight]').forEach(highlight);
}

async function copyCode(button) {
    const block = button.closest('[data-code-block]');
    const code = block?.querySelector('[data-code-highlight]')?.textContent ?? '';
    const label = button.querySelector('[data-code-copy-label]');

    try {
        await navigator.clipboard.writeText(code);
    } catch {
        // Clipboard is unavailable (insecure context or denied permission).
        if (label) {
            label.textContent = 'Gagal';
            window.setTimeout(() => { label.textContent = 'Salin'; }, 1500);
        }

        return;
    }

    button.dataset.copied = 'true';

    if (label) {
        label.textContent = 'Tersalin';
    }

    window.setTimeout(() => {
        delete button.dataset.copied;

        if (label) {
            label.textContent = 'Salin';
        }
    }, 1500);
}

export function initCodeVisualizer() {
    highlightAll();

    // Livewire morphs the panel instead of reloading the page, so watch for new
    // or replaced code blocks and highlight them once they settle.
    let pending = null;
    const observer = new MutationObserver(() => {
        window.clearTimeout(pending);
        pending = window.setTimeout(highlightAll, 60);
    });

    observer.observe(document.body, { childList: true, subtree: true, characterData: true });

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-code-copy]');

        if (button) {
            copyCode(button);
        }
    });
}
