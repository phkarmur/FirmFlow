import { wireApiForms } from './api-forms.js';

const dialog = document.querySelector('#bulk-task-confirmation');
if (dialog) {
    const workspace = dialog.closest('.task-workspace');
    const panel = workspace.querySelector('.selected-task-panel');
    const summary = panel.querySelector('[data-selection-summary]');
    const result = workspace.querySelector('[data-bulk-result]');
    const form = dialog.querySelector('form');
    const confirm = form.querySelector('[data-bulk-confirm]');
    const cancel = form.querySelector('[data-bulk-cancel]');
    const buttons = panel.querySelectorAll('[data-bulk-action]');
    const rowSelector = 'input[type=checkbox][name=ids]';
    let refreshing = false;

    function rows() {
        return [...workspace.querySelectorAll(rowSelector)];
    }

    function updateSelection() {
        const fields = rows();
        const selected = fields.filter(field => field.checked).length;
        const selectPage = workspace.querySelector('[data-select-page]');
        selectPage.checked = selected > 0 && selected === fields.length;
        selectPage.indeterminate = selected > 0 && selected < fields.length;
        panel.hidden = selected === 0;
        summary.textContent = selected + (selected === 1 ? ' task selected' : ' tasks selected');
        for (const button of buttons) button.disabled = refreshing;
    }

    workspace.addEventListener('change', event => {
        if (event.target.matches('[data-select-page]')) {
            for (const row of rows()) row.checked = event.target.checked;
        } else if (!event.target.matches(rowSelector)) {
            return;
        }
        updateSelection();
    });

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const selected = rows().filter(row => row.checked).length;
            if (!selected || refreshing) return;

            const action = button.dataset.bulkAction;
            const label = button.textContent.trim();
            dialog.dataset.action = action;
            form.elements.action.value = action;
            for (const field of form.querySelectorAll('[data-bulk-field]')) {
                const show = field.dataset.bulkField.split(',').includes(action);
                const input = field.querySelector('input, select');
                field.hidden = !show;
                input.disabled = !show;
                if (input instanceof HTMLSelectElement) input.selectedIndex = 0;
                else input.value = '';
            }
            dialog.querySelector('h2').textContent = label;
            dialog.querySelector('[data-bulk-description]').textContent =
                'Confirm this action for ' + selected + (selected === 1 ? ' selected task.' : ' selected tasks.');
            const status = form.querySelector('[data-form-status]');
            status.textContent = '';
            status.classList.remove('auth-alert-error');
            confirm.textContent = action === 'delete' ? 'Delete tasks' : 'Confirm ' + label.toLowerCase();
            dialog.showModal();
        });
    }

    panel.querySelector('[data-bulk-clear]')?.addEventListener('click', () => {
        for (const row of rows()) row.checked = false;
        updateSelection();
        workspace.querySelector('[data-select-page]')?.focus();
    });
    workspace.addEventListener('task-list:refreshed', updateSelection);

    cancel.addEventListener('click', () => {
        if (!confirm.disabled) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (confirm.disabled) event.preventDefault();
    });

    async function refreshList() {
        const url = new URL(location.href);
        let response = await fetch(url);
        if (response.status === 404 && url.searchParams.has('page') && url.searchParams.get('page') !== 'last') {
            url.searchParams.set('page', 'last');
            response = await fetch(url);
        }
        if (response.redirected) {
            location.assign(response.url);
            return;
        }
        if (!response.ok) throw new Error('Task list could not be refreshed.');

        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const selectors = ['.task-list-table', '[data-task-count]', '.task-filter-tabs'];
        const sections = selectors.map(selector => [workspace.querySelector(selector), page.querySelector(selector)]);
        if (sections.some(pair => pair.some(section => !section))) throw new Error('The refreshed task list was incomplete.');

        for (const [current, replacement] of sections) {
            const scrollLeft = current.scrollLeft;
            current.replaceWith(replacement);
            replacement.scrollLeft = scrollLeft;
            wireApiForms(replacement);
        }
        if (url.href !== location.href) history.replaceState(history.state, '', url);
    }

    form.addEventListener('api-form:saved', async event => {
        event.preventDefault();
        const { done, errors } = event.detail;
        refreshing = true;
        dialog.close();
        updateSelection();
        result.classList.toggle('auth-alert-error', errors.length > 0);
        result.textContent = `${done} updated. ${errors.length} failed.`;
        for (const entry of errors) {
            const line = document.createElement('span');
            line.className = 'import-result-line';
            line.textContent = `${entry.task_number}. ${entry.error}`;
            result.append(line);
        }
        try {
            if (done) await refreshList();
        } catch {
            result.append(' The task list could not be refreshed. Reopening the current task view.');
            location.reload();
        } finally {
            refreshing = false;
            updateSelection();
            result.focus({ preventScroll: true });
        }
    });

    updateSelection();
}
