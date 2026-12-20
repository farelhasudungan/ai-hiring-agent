/**
 * Interface behaviour that is shared by every page: colour theme, motion, loading and
 * confirmation states. Everything here is progressive enhancement; pages work without it.
 */
const root = document.documentElement;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ------------------------------------------------------------------ Theme */

const syncThemeToggles = () => {
    const dark = root.classList.contains('dark');

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', String(dark));
        button.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
    });
};

const setTheme = (dark) => {
    const apply = () => {
        root.classList.toggle('dark', dark);
        syncThemeToggles();
    };

    if (document.startViewTransition && !reduceMotion) {
        document.startViewTransition(apply);
    } else {
        apply();
    }

    try {
        localStorage.setItem('roku-theme', dark ? 'dark' : 'light');
    } catch (error) {
        // Storage can be blocked; the theme still applies for this page view.
    }
};

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-theme-toggle]')) {
        setTheme(!root.classList.contains('dark'));
    }
});

window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (event) => {
    try {
        if (localStorage.getItem('roku-theme')) {
            return;
        }
    } catch (error) {
        // Fall through and follow the system preference.
    }

    root.classList.toggle('dark', event.matches);
    syncThemeToggles();
});

syncThemeToggles();

/* ------------------------------------------------------- Reveal on scroll */

const revealTargets = [...document.querySelectorAll('[data-reveal]')];

if ('IntersectionObserver' in window && !reduceMotion) {
    const revealer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                revealer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });

    revealTargets.forEach((target) => revealer.observe(target));
} else {
    revealTargets.forEach((target) => target.classList.add('is-visible'));
}

/* ---------------------------------------------------------------- Count up */

const formatCount = (value, decimals) => value.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

const countUp = (element) => {
    const target = Number.parseFloat(element.dataset.countUp);
    const decimals = Number.parseInt(element.dataset.countDecimals ?? '0', 10);
    const suffix = element.dataset.countSuffix ?? '';

    if (Number.isNaN(target) || reduceMotion) {
        element.classList.add('is-counted');

        return;
    }

    const duration = 1100;
    const start = performance.now();

    const frame = (now) => {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - (2 ** (-10 * progress));

        element.textContent = formatCount(target * (progress === 1 ? 1 : eased), decimals) + suffix;
        element.classList.add('is-counted');

        if (progress < 1) {
            requestAnimationFrame(frame);
        }
    };

    requestAnimationFrame(frame);
};

const countTargets = [...document.querySelectorAll('[data-count-up]')];

if ('IntersectionObserver' in window && !reduceMotion) {
    const counter = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                counter.unobserve(entry.target);
                countUp(entry.target);
            }
        });
    }, { threshold: 0.4 });

    countTargets.forEach((target) => counter.observe(target));
} else {
    countTargets.forEach((target) => target.classList.add('is-counted'));
}

/* ------------------------------------------------------- Header elevation */

const elevated = [...document.querySelectorAll('[data-scroll-shadow]')];

if (elevated.length > 0) {
    const update = () => elevated.forEach((element) => element.setAttribute('data-scrolled', String(window.scrollY > 8)));

    window.addEventListener('scroll', update, { passive: true });
    update();
}

/* ----------------------------------------------------------- Greeting text */

document.querySelectorAll('[data-greeting]').forEach((element) => {
    const hour = new Date().getHours();

    if (hour >= 5 && hour < 12) {
        element.textContent = 'Good morning';
    } else if (hour >= 12 && hour < 18) {
        element.textContent = 'Good afternoon';
    } else if (hour >= 18 && hour < 22) {
        element.textContent = 'Good evening';
    }
});

/* ---------------------------------------------------------- Password field */

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-password-toggle]');

    if (!toggle) {
        return;
    }

    const input = toggle.parentElement.querySelector('input');
    const reveal = input.type === 'password';
    const label = toggle.getAttribute('aria-label') ?? 'Show password';

    input.type = reveal ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(reveal));
    toggle.setAttribute('aria-label', reveal ? label.replace('Show', 'Hide') : label.replace('Hide', 'Show'));
});

/* ---------------------------------------------------- Confirmation dialog */

const confirmDialog = document.getElementById('confirm-dialog');
let pendingConfirmation = null;

if (confirmDialog) {
    const title = confirmDialog.querySelector('[data-confirm-title]');
    const message = confirmDialog.querySelector('[data-confirm-message]');
    const accept = confirmDialog.querySelector('[data-confirm-accept]');
    const cancel = confirmDialog.querySelector('[data-confirm-cancel]');
    const defaults = { title: title.textContent, accept: accept.textContent.trim() };

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('form[data-confirm-message]') || form.dataset.confirmed === 'true') {
            return;
        }

        event.preventDefault();
        pendingConfirmation = { form, submitter: event.submitter };
        title.textContent = form.dataset.confirmTitle ?? defaults.title;
        message.textContent = form.dataset.confirmMessage;
        accept.querySelector('.btn-label').textContent = form.dataset.confirmAccept ?? defaults.accept;
        confirmDialog.showModal();
    });

    accept.addEventListener('click', () => {
        const pending = pendingConfirmation;

        pendingConfirmation = null;
        confirmDialog.close();

        if (pending) {
            pending.form.dataset.confirmed = 'true';

            try {
                pending.form.requestSubmit(pending.submitter ?? undefined);
            } catch (error) {
                pending.form.requestSubmit();
            }
        }
    });

    cancel.addEventListener('click', () => confirmDialog.close());
    confirmDialog.addEventListener('close', () => {
        pendingConfirmation = null;
    });
    confirmDialog.addEventListener('click', (event) => {
        if (event.target === confirmDialog) {
            confirmDialog.close();
        }
    });
}

/* -------------------------------------------- Submit buttons: loading state */

const resetLoading = (form) => {
    delete form.dataset.submitting;
    form.querySelectorAll('.is-loading').forEach((button) => {
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
    });
    document.querySelectorAll(`[form="${form.id}"].is-loading`).forEach((button) => {
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
    });
};

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-chat-form') || form.hasAttribute('data-no-loading')) {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();

        return;
    }

    // Wait one task so a confirmation dialog (or any other handler) can cancel the submit first.
    setTimeout(() => {
        if (event.defaultPrevented) {
            return;
        }

        const submitter = event.submitter ?? form.querySelector('button[type="submit"]');

        form.dataset.submitting = 'true';
        submitter?.classList.add('is-loading');
        submitter?.setAttribute('aria-busy', 'true');

        // Downloads keep the page open, so never leave a form locked for good.
        setTimeout(() => resetLoading(form), form.enctype === 'multipart/form-data' ? 120000 : 15000);
    }, 0);
});

window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-submitting]').forEach(resetLoading);
    }
});

/* -------------------------------------------- Candidate list: bulk select */

const refreshSelection = (form) => {
    const boxes = [...form.querySelectorAll('input[name="application_ids[]"]:not(:disabled)')];
    const checked = boxes.filter((box) => box.checked);
    const selectAll = form.querySelector('[data-select-all]');
    const count = form.querySelector('[data-selection-count]');

    if (selectAll) {
        selectAll.disabled = boxes.length === 0;
        selectAll.checked = boxes.length > 0 && checked.length === boxes.length;
        selectAll.indeterminate = checked.length > 0 && checked.length < boxes.length;
    }

    if (count) {
        count.textContent = checked.length > 0 ? `${checked.length} selected` : '';
    }
};

document.addEventListener('change', (event) => {
    const form = event.target.closest?.('[data-selection-form]');

    if (!form) {
        return;
    }

    if (event.target.matches('[data-select-all]')) {
        form.querySelectorAll('input[name="application_ids[]"]:not(:disabled)').forEach((box) => {
            box.checked = event.target.checked;
        });
    }

    refreshSelection(form);
});

const refreshAllSelections = () => document.querySelectorAll('[data-selection-form]').forEach(refreshSelection);

document.addEventListener('candidates:updated', refreshAllSelections);
refreshAllSelections();

/* -------------------------------------------------- List: instant filtering */

document.querySelectorAll('[data-filter-input]').forEach((input) => {
    const list = document.getElementById(input.dataset.filterInput);
    const empty = document.querySelector('[data-filter-empty]');

    if (!list) {
        return;
    }

    input.addEventListener('input', () => {
        const query = input.value.trim().toLowerCase();
        let visible = 0;

        list.querySelectorAll('[data-filter-item]').forEach((item) => {
            const match = query === '' || item.dataset.filterItem.includes(query);

            item.hidden = !match;
            visible += match ? 1 : 0;
        });

        if (empty) {
            empty.hidden = visible > 0;
        }
    });
});

/* ----------------------------------------------------------- Local times */

const localTimeFormatter = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
});

const formatLocalTime = (iso) => {
    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return localTimeFormatter.format(date).replace(',', '');
};

const refreshLocalTimes = () => {
    document.querySelectorAll('time[data-local-time]').forEach((node) => {
        const formatted = formatLocalTime(node.getAttribute('datetime'));

        if (formatted) {
            node.textContent = formatted;
        }
    });

    document.querySelectorAll('time[data-local-title]').forEach((node) => {
        const formatted = formatLocalTime(node.getAttribute('datetime'));

        if (formatted) {
            node.title = formatted;
        }
    });
};

refreshLocalTimes();
document.addEventListener('candidates:updated', refreshLocalTimes);
