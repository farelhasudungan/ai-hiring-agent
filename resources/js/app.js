import './ui';
import './chat';
import { icon } from './icons';

const workspaceMenu = document.querySelector('#workspace-menu');
const openWorkspaceMenu = document.querySelector('[data-open-workspace-menu]');

if (workspaceMenu && openWorkspaceMenu) {
    openWorkspaceMenu.addEventListener('click', () => {
        workspaceMenu.showModal();
        openWorkspaceMenu.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
    });

    workspaceMenu.addEventListener('close', () => {
        openWorkspaceMenu.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
    });

    workspaceMenu.querySelector('[data-close-workspace-menu]').addEventListener('click', () => {
        workspaceMenu.close();
    });

    workspaceMenu.addEventListener('click', (event) => {
        if (event.target === workspaceMenu) {
            const bounds = workspaceMenu.getBoundingClientRect();

            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
                workspaceMenu.close();
            }
        }

        if (event.target.closest('a')) {
            workspaceMenu.close();
        }
    });

    window.matchMedia('(min-width: 64rem)').addEventListener('change', (event) => {
        if (event.matches && workspaceMenu.open) {
            workspaceMenu.close();
        }
    });
}

document.querySelectorAll('[data-open-dialog]').forEach((trigger) => {
    const dialog = document.getElementById(trigger.dataset.openDialog);

    if (!dialog) {
        return;
    }

    trigger.addEventListener('click', () => dialog.showModal());

    dialog.querySelectorAll('[data-close-dialog]').forEach((button) => {
        button.addEventListener('click', () => dialog.close());
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    if (dialog.hasAttribute('data-open-on-load')) {
        dialog.showModal();
    }
});

document.querySelectorAll('[data-copy]').forEach((button) => {
    const source = document.getElementById(button.dataset.copy);

    if (!source) {
        return;
    }

    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(source.value);
            showToast('success', 'Copied to the clipboard.');
        } catch {
            source.select();
            showToast('warning', 'Press Ctrl+C to copy the selected text.');
        }
    });
});

const toastStyles = {
    success: { classes: 'border-success-line bg-success-bg text-success-fg', role: 'status' },
    error: { classes: 'border-danger-line bg-danger-bg text-danger-fg', role: 'alert' },
    warning: { classes: 'border-warning-line bg-warning-bg text-warning-fg', role: 'status' },
};

/**
 * Shows a toast notification. Reusable from any script: window.toast.success('Saved').
 * The timer pauses while the pointer is over the toast or a control inside it has focus.
 */
function showToast(type, message, duration = 5000) {
    const region = document.getElementById('toast-region');
    const style = toastStyles[type];

    if (!region || !style || !message) {
        return;
    }

    const toast = document.createElement('div');
    toast.setAttribute('role', style.role);
    toast.className = `pointer-events-auto relative flex w-full animate-toast-in items-start gap-3 overflow-hidden rounded-xl border px-4 py-3.5 text-sm shadow-pop backdrop-blur transition duration-200 ${style.classes}`;

    const iconWrapper = document.createElement('span');
    iconWrapper.className = 'mt-px shrink-0';
    iconWrapper.append(icon(type, 'size-5'));

    const text = document.createElement('p');
    text.className = 'min-w-0 flex-1 leading-5 wrap-anywhere';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Dismiss notification');
    close.className = 'flex size-6 shrink-0 items-center justify-center rounded-full opacity-70 transition hover:bg-black/5 hover:opacity-100 dark:hover:bg-white/10';
    close.append(icon('close', 'size-4'));

    toast.append(iconWrapper, text, close);

    let timer = null;
    let remaining = duration;
    let startedAt = 0;
    let bar = null;

    const dismiss = () => {
        clearTimeout(timer);
        toast.classList.add('opacity-0', 'translate-x-4');
        setTimeout(() => toast.remove(), 200);
    };

    const startTimer = () => {
        startedAt = Date.now();
        timer = setTimeout(dismiss, remaining);

        if (bar) {
            bar.style.transition = `transform ${remaining}ms linear`;
            bar.style.transform = 'scaleX(0)';
        }
    };

    const pauseTimer = () => {
        clearTimeout(timer);
        remaining = Math.max(remaining - (Date.now() - startedAt), 1000);

        if (bar) {
            bar.style.transition = 'none';
            bar.style.transform = `scaleX(${Math.max(remaining / duration, 0)})`;
        }
    };

    close.addEventListener('click', dismiss);

    if (duration > 0) {
        bar = document.createElement('span');
        bar.className = 'absolute inset-x-0 bottom-0 h-0.5 origin-left bg-current opacity-30';
        bar.setAttribute('aria-hidden', 'true');
        toast.append(bar);

        toast.addEventListener('mouseenter', pauseTimer);
        toast.addEventListener('mouseleave', startTimer);
        toast.addEventListener('focusin', pauseTimer);
        toast.addEventListener('focusout', startTimer);
    }

    region.append(toast);

    if (duration > 0) {
        requestAnimationFrame(() => requestAnimationFrame(startTimer));
    }
}

window.toast = {
    success: (message, duration) => showToast('success', message, duration),
    error: (message, duration) => showToast('error', message, duration),
    warning: (message, duration) => showToast('warning', message, duration),
};

const toastRegion = document.getElementById('toast-region');

if (toastRegion) {
    JSON.parse(toastRegion.dataset.toasts || '[]').forEach(({ type, message }) => showToast(type, message));
}

document.querySelectorAll('[data-dropzone]').forEach((zone) => {
    const input = zone.querySelector('input[type="file"]');
    const summary = zone.querySelector('[data-dropzone-summary]');
    const highlight = ['border-brand', 'bg-brand-soft/60'];
    const extensions = input.accept.split(',').map((type) => type.trim().toLowerCase()).filter((type) => type.startsWith('.'));
    const isAllowed = (file) => extensions.length === 0 || extensions.some((extension) => file.name.toLowerCase().endsWith(extension));

    const updateSummary = () => {
        const names = Array.from(input.files).map((file) => file.name);
        summary.textContent = names.length === 0
            ? ''
            : names.length <= 3 ? names.join(', ') : `${names.length} files selected`;
    };

    input.addEventListener('change', updateSummary);

    ['dragenter', 'dragover'].forEach((type) => {
        zone.addEventListener(type, (event) => {
            event.preventDefault();
            zone.classList.add(...highlight);
        });
    });

    ['dragleave', 'dragend'].forEach((type) => {
        zone.addEventListener(type, () => zone.classList.remove(...highlight));
    });

    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove(...highlight);

        const dropped = Array.from(event.dataTransfer.files);
        const accepted = dropped.filter(isAllowed).slice(0, input.multiple ? undefined : 1);
        const transfer = new DataTransfer();

        accepted.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        updateSummary();

        if (accepted.length < dropped.length) {
            summary.textContent = `${summary.textContent} (${dropped.length - accepted.length} file(s) ignored)`.trim();
        }
    });
});

['dragover', 'drop'].forEach((type) => {
    window.addEventListener(type, (event) => {
        if (!event.target.closest('[data-dropzone]')) {
            event.preventDefault();
        }
    });
});

const liveCandidates = document.querySelector('[data-live-candidates]');

if (liveCandidates?.hasAttribute('data-poll')) {
    const pollIntervalMs = 1500;

    const refreshCandidates = async () => {
        if (document.hidden) {
            setTimeout(refreshCandidates, pollIntervalMs);

            return;
        }

        const section = document.querySelector('[data-live-candidates]');
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' }, cache: 'no-store' }).catch(() => null);

        if (!response?.ok || response.redirected) {
            return;
        }

        const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-live-candidates]');

        if (!fresh) {
            return;
        }

        const checkedIds = [...section.querySelectorAll('input[name="application_ids[]"]:checked')].map((input) => input.value);
        const openTraceIds = [...section.querySelectorAll('details[data-trace-id][open]')].map((el) => el.dataset.traceId);
        const closedTraceIds = [...section.querySelectorAll('details[data-trace-id]:not([open])')].map((el) => el.dataset.traceId);
        const focusedId = document.activeElement?.id;

        section.querySelectorAll('[data-live]').forEach((region) => {
            region.replaceWith(fresh.querySelector(`[data-live="${region.dataset.live}"]`) ?? region);
        });

        checkedIds.forEach((id) => {
            const input = section.querySelector(`input[name="application_ids[]"][value="${id}"]`);

            if (input && !input.disabled) {
                input.checked = true;
            }
        });

        openTraceIds.forEach((id) => {
            const detail = section.querySelector(`details[data-trace-id="${id}"]`);
            if (detail) {
                detail.open = true;
            }
        });

        closedTraceIds.forEach((id) => {
            const detail = section.querySelector(`details[data-trace-id="${id}"]`);
            if (detail) {
                detail.open = false;
            }
        });

        if (focusedId) {
            document.getElementById(focusedId)?.focus();
        }

        document.dispatchEvent(new CustomEvent('candidates:updated'));

        if (fresh.hasAttribute('data-poll')) {
            setTimeout(refreshCandidates, pollIntervalMs);
        }
    };

    setTimeout(refreshCandidates, pollIntervalMs);
}
