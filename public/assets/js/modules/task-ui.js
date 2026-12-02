// task-ui: tasks-area enhancements for the UI parity pass. No dependencies.
// Everything is delegated from document so it also works inside task details loaded into the task dialog.
import { wireApiForms } from './api-forms.js';

/* ---------- Header / row action dialogs (data-task-modal="dialog-id") ---------- */

function resetModal(dialog) {
    for (const form of dialog.querySelectorAll('form[data-api-form]')) {
        form.reset();
        const status = form.querySelector('[data-form-status]');
        if (status) {
            status.textContent = '';
            status.classList.remove('auth-alert-error');
        }
    }
    for (const button of dialog.querySelectorAll('[data-preset]')) button.setAttribute('aria-pressed', 'false');
}

function openModal(dialog, trigger = null) {
    if (!dialog?.showModal || dialog.open) return;
    resetModal(dialog);
    if (trigger?.dataset.modalValues) {
        const values = JSON.parse(trigger.dataset.modalValues);
        for (const [name, value] of Object.entries(values)) {
            for (const field of dialog.querySelectorAll(`[name="${CSS.escape(name)}"]`)) field.value = value;
        }
    }
    for (const target of dialog.querySelectorAll('[data-modal-text]')) {
        target.textContent = trigger?.getAttribute('data-modal-text-' + target.dataset.modalText) ?? '';
    }
    dialog.showModal();
    const field = dialog.querySelector('textarea:not([hidden]), input:not([type=hidden]):not([hidden]), select');
    (field ?? dialog.querySelector('h2'))?.focus();
}

document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-task-modal]');
    if (trigger) {
        event.preventDefault();
        const scope = trigger.closest('[data-task-dialog-content]') ?? document;
        openModal(scope.querySelector('#' + CSS.escape(trigger.dataset.taskModal)), trigger);
        return;
    }
    const close = event.target.closest('[data-task-modal-close]');
    if (close) close.closest('dialog')?.close();
});

// Closing the hold dialog without saving puts the "Move to…" select back.
document.addEventListener('close', event => {
    if (!event.target.matches?.('dialog.task-modal')) return;
    const scope = event.target.closest('[data-task-dialog-content]') ?? document;
    for (const select of scope.querySelectorAll('[data-task-move]')) select.value = '';
}, true);

/* ---------- Preset reasons ---------- */

function syncPresets(group, value) {
    for (const button of group.querySelectorAll('[data-preset]')) {
        button.setAttribute('aria-pressed', String(button.dataset.preset === value.trim()));
    }
}

document.addEventListener('click', event => {
    const button = event.target.closest('.reason-presets [data-preset]');
    if (!button) return;
    const group = button.closest('.reason-presets');
    const field = button.closest('form')?.elements[group.dataset.presetTarget];
    if (!field) return;
    field.value = button.dataset.preset;
    syncPresets(group, field.value);
    field.focus();
});
document.addEventListener('input', event => {
    const form = event.target.form;
    if (!form) return;
    for (const group of form.querySelectorAll('.reason-presets')) {
        if (group.dataset.presetTarget === event.target.name) syncPresets(group, event.target.value);
    }
});

/* ---------- "Move to…" status select, checklist checkboxes, time quick picks ---------- */

document.addEventListener('change', event => {
    const move = event.target.closest('[data-task-move]');
    if (move) {
        if (!move.value) return;
        if (move.value === 'on_hold') {
            const scope = move.closest('[data-task-dialog-content]') ?? document;
            const dialog = scope.querySelector('#task-hold-dialog');
            if (dialog?.showModal) {
                openModal(dialog);
                return;
            }
        }
        move.form.requestSubmit();
        return;
    }
    const box = event.target.closest('input[data-autosubmit]');
    if (box) box.form?.requestSubmit();
});

function syncMinutes(form) {
    const minutes = form.elements.minutes?.value;
    for (const button of form.querySelectorAll('[data-minutes]')) {
        button.setAttribute('aria-pressed', String(button.dataset.minutes === minutes));
    }
}
document.addEventListener('click', event => {
    const button = event.target.closest('[data-time-form] [data-minutes]');
    if (!button) return;
    button.form.elements.minutes.value = button.dataset.minutes;
    syncMinutes(button.form);
});
document.addEventListener('input', event => {
    if (event.target.name === 'minutes' && event.target.form?.matches('[data-time-form]')) syncMinutes(event.target.form);
});

/* ---------- Task list: whole-row open ---------- */

document.addEventListener('click', event => {
    const row = event.target.closest('.task-list-table tr[data-task-row]');
    if (!row || event.defaultPrevented || event.target.closest('a, button, input, select, textarea, label, form')) return;
    if (window.getSelection()?.toString()) return;
    const link = row.querySelector('a[data-task-open]');
    if (!link) return;
    if (event.metaKey || event.ctrlKey) {
        window.open(link.href, '_blank', 'noopener');
        return;
    }
    link.click();
});

/* ---------- Task list: search as you type, filters apply on change ---------- */

const filterForm = document.querySelector('[data-task-filter-form]');
const workspace = filterForm?.closest('.task-workspace');
if (filterForm && workspace && window.fetch && window.DOMParser) {
    const search = filterForm.querySelector('[data-task-search]');
    const clear = filterForm.querySelector('[data-task-search-clear]');
    const swapped = ['[data-task-results]', '[data-task-count]', '.task-filter-tabs', '.task-exports', '[data-more-filters-summary]'];
    let timer = 0;
    let pending = null;

    function targetUrl() {
        const url = new URL(filterForm.action, location.href);
        const params = new URLSearchParams();
        for (const [key, value] of new FormData(filterForm)) {
            if (value !== '') params.append(key, value);
        }
        url.search = params.toString();
        return url;
    }

    async function refresh() {
        clearTimeout(timer);
        const url = targetUrl();
        pending?.abort();
        const request = new AbortController();
        pending = request;
        workspace.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal, headers: { Accept: 'text/html' } });
            if (response.redirected || !response.ok) throw new Error('reload');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (request.signal.aborted) return;
            const pairs = swapped.map(selector => [workspace.querySelector(selector), page.querySelector(selector)]);
            if (pairs.some(([current, next]) => Boolean(current) !== Boolean(next))) throw new Error('reload');
            for (const [current, next] of pairs) {
                if (!current) continue;
                if (current.matches('[data-more-filters-summary]')) {
                    current.innerHTML = next.innerHTML;
                    continue;
                }
                current.replaceWith(next);
                wireApiForms(next);
            }
            history.replaceState(history.state, '', url);
            workspace.dispatchEvent(new CustomEvent('task-list:refreshed'));
        } catch (error) {
            if (error.name === 'AbortError') return;
            location.assign(url);
        } finally {
            if (pending === request) workspace.removeAttribute('aria-busy');
        }
    }

    function syncClear() {
        if (clear) clear.hidden = !search.value;
    }

    search?.addEventListener('input', () => {
        syncClear();
        clearTimeout(timer);
        timer = setTimeout(refresh, 350);
    });
    clear?.addEventListener('click', () => {
        search.value = '';
        syncClear();
        search.focus();
        refresh();
    });
    filterForm.addEventListener('change', event => {
        if (event.target === search) return;
        refresh();
    });
    filterForm.addEventListener('submit', event => {
        event.preventDefault();
        refresh();
    });
}
