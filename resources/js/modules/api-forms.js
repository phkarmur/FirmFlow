const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
const confirmation = document.querySelector('#account-confirmation');

function confirmChange(message, entries = []) {
    if (!confirmation?.showModal) return Promise.resolve(window.confirm(message));
    if (confirmation.open) return Promise.resolve(false);

    const warning = confirmation.querySelector('[data-confirmation-text]');
    warning.textContent = message;
    warning.nextElementSibling?.matches('[data-confirmation-entries]') && warning.nextElementSibling.remove();
    if (entries.length) {
        const list = document.createElement('ul');
        list.setAttribute('data-confirmation-entries', '');
        for (const text of entries) {
            const item = document.createElement('li');
            item.textContent = text;
            list.append(item);
        }
        warning.after(list);
    }
    confirmation.returnValue = '';
    confirmation.showModal();

    return new Promise((resolve) => {
        confirmation.addEventListener('close', () => resolve(confirmation.returnValue === 'confirm'), { once: true });
    });
}

function formPayload(form) {
    const formData = new FormData(form);

    if (form.enctype === 'multipart/form-data') return formData;

    const values = Object.fromEntries(formData);
    for (const input of form.elements) {
        if (input.matches(':disabled')) continue;
        if (input.hasAttribute('data-boolean')) values[input.name] = input.checked;
        if (input.hasAttribute('data-nullable') && input.value === '') values[input.name] = null;
        if (input.hasAttribute('data-array')) values[input.name] = formData.getAll(input.name);
    }

    const schedule = form.querySelectorAll('[data-schedule]');
    if (schedule.length) {
        values.schedule = {};
        for (const input of schedule) {
            values.schedule[input.name] = values[input.name];
            delete values[input.name];
        }
    }
    for (const input of form.querySelectorAll('[data-json]')) {
        try {
            values[input.name] = JSON.parse(input.value || '{}');
        } catch {
            throw new Error('Enter a valid JSON rule.');
        }
    }
    const order = Array.from(form.querySelectorAll('[data-order-id]'));
    if (order.length) {
        const positions = order.map((input) => Number(input.value));
        if (new Set(positions).size !== order.length) throw new Error('Use each position once.');
        values.ids = order.sort((first, second) => Number(first.value) - Number(second.value))
            .map((input) => input.dataset.orderId);
    }

    return values;
}

async function submitForm(form, payload) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken };
    const multipart = payload instanceof FormData;
    if (!multipart) headers['Content-Type'] = 'application/json';

    const response = await fetch(form.getAttribute('action'), {
        method: form.dataset.method ?? 'POST',
        headers,
        body: multipart ? payload : JSON.stringify(payload),
    });
    const result = response.status === 204 ? {} : await response.json();

    return [response, result];
}

function showResult(form, status, result) {
    const workbench = form.closest('dialog[data-workbench-dialog]');
    if (workbench && (form.hasAttribute('data-reload') || form.hasAttribute('data-workbench-close'))) {
        workbench.dispatchEvent(new CustomEvent('workbench:changed', { detail: {
            close: form.hasAttribute('data-workbench-close'),
            panel: form.closest('[data-client-panel]')?.dataset.clientPanel,
        } }));
        return;
    }
    if (workbench && form.hasAttribute('data-import-results')) {
        workbench.dispatchEvent(new CustomEvent('workbench:changed', { detail: { keepContent: true } }));
    }
    if (form.hasAttribute('data-pan-reveal')) {
        form.hidden = true;
        const revealed = form.nextElementSibling;
        revealed.hidden = false;
        revealed.querySelector('output').textContent = result.pan;
        revealed.querySelector('button').focus();
        return;
    }
    if (form.hasAttribute('data-reload')) {
        const panel = form.closest('[data-task-panel]');
        const dialog = form.closest('dialog[data-task-dialog=detail]');
        if (dialog) {
            dialog.dispatchEvent(new CustomEvent('task:refresh', { detail: panel?.dataset.taskPanel }));
            return;
        }
        if (panel) {
            const url = new URL(window.location.href);
            url.hash = panel.dataset.taskPanel;
            window.history.replaceState(null, '', url);
        }
        window.location.reload();
        return;
    }
    if (form.dataset.redirect) {
        window.location.assign(form.dataset.redirect);
        return;
    }
    if (form.dataset.recordUrl && result.id) {
        const link = document.createElement('a');
        link.href = form.dataset.recordUrl + '/' + encodeURIComponent(result.id);
        const label = form.dataset.recordLabel ?? 'client';
        link.textContent = 'View ' + label;
        status.replaceChildren(result.warnings?.join(' ') ?? `${label[0].toUpperCase()}${label.slice(1)} created.`, ' ', link);
        form.reset();
        return;
    }
    if (form.hasAttribute('data-move-preview') || form.hasAttribute('data-move-results')) {
        const counts = Object.entries(result.counts ?? result.moved ?? {})
            .map(([role, count]) => `${role}: ${count}`).join(' · ');
        status.textContent = counts + (result.errors?.length ? ` · ${result.errors.length} errors` : '');
        return;
    }
    if (form.hasAttribute('data-selected-tasks')) {
        status.textContent = `${result.done} updated. ${result.errors.length} failed.`;
        for (const entry of result.errors) {
            const line = document.createElement('span');
            line.className = 'import-result-line';
            line.textContent = `${entry.task_number}. ${entry.error}`;
            status.append(line);
        }
        return;
    }
    if (form.hasAttribute('data-import-results')) {
        const entries = result.errors ?? [];
        status.replaceChildren(`${result.imported_count} imported. ${entries.length} errors.`);
        for (const entry of entries) {
            const line = document.createElement('span');
            line.className = 'import-result-line';
            line.textContent = `Row ${entry.row}. ${entry.error}`;
            status.append(line);
        }
        return;
    }
    if (form.dataset.showField) {
        status.textContent = result[form.dataset.showField] ?? '';
        return;
    }

    status.textContent = result.temporary_password
        ? result.message + ' ' + result.temporary_password
        : result.message ?? 'Changes saved.';
}

export function apiFormError(result) {
    const errors = [result.error, result.detail].filter(Boolean);
    return (errors.length ? errors : Object.values(result)).flat().join(' ') || 'Could not save changes.';
}

export function wireApiForms(root = document) {
    for (const form of root.querySelectorAll('[data-api-form]')) {
        if (form.hasAttribute('data-api-ready')) continue;
        form.setAttribute('data-api-ready', '');
        const delta = form.hasAttribute('data-dirty-form');
        let original = delta ? formPayload(form) : null;
        let saving = false;
        const changed = () => Object.fromEntries(Object.entries(formPayload(form))
            .filter(([key, value]) => JSON.stringify(value) !== JSON.stringify(original?.[key])));
        const updateSave = () => {
            for (const button of form.querySelectorAll('[data-dirty-submit]')) {
                button.disabled = saving || Object.keys(changed()).length === 0;
            }
        };
        if (delta) {
            form.addEventListener('input', updateSave);
            form.addEventListener('change', updateSave);
            updateSave();
        }
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (saving) return;
            const confirmationMessage = form.hasAttribute('data-selected-tasks') && form.elements.action.value === 'delete'
                ? 'Delete the selected tasks?' : form.dataset.confirm;
            if (confirmationMessage && !await confirmChange(confirmationMessage)) return;

            const status = form.querySelector('[data-form-status]');
            const submit = event.submitter;
            saving = true;
            if (submit) submit.disabled = true;
            status.textContent = 'Saving…';
            status.classList.remove('auth-alert-error');

            try {
                const payload = delta ? changed() : formPayload(form);
                let [response, result] = await submitForm(form, payload);
                if (response.status === 409 && result.duplicate && payload instanceof FormData) {
                    if (!await confirmChange(result.error)) {
                        status.textContent = 'Upload cancelled.';
                        return;
                    }
                    payload.set('confirm_duplicate', '1');
                    [response, result] = await submitForm(form, payload);
                }
                if (response.status === 409 && result.requires_confirmation) {
                    const openTasks = (result.open_tasks ?? []).slice(0, 10).map(task => task.task_number + ' · ' + task.title);
                    if (!await confirmChange(result.error, openTasks)) {
                        status.textContent = 'Changes cancelled.';
                        return;
                    }
                    [response, result] = await submitForm(form, { ...payload, confirm_deactivate: true });
                }

                if (!response.ok) throw new Error(apiFormError(result));
                if (delta) original = { ...original, ...payload };
                if (form.dispatchEvent(new CustomEvent('api-form:saved', { bubbles: true, cancelable: true, detail: result }))) {
                    showResult(form, status, result);
                }
            } catch (error) {
                status.textContent = error.message;
                status.classList.add('auth-alert-error');
            } finally {
                saving = false;
                if (delta) updateSave();
                else if (submit) submit.disabled = false;
            }
        });
    }
}

wireApiForms();

const selectedTasks = document.querySelector('[data-selected-tasks]');
if (selectedTasks) {
    const action = selectedTasks.elements.action;
    const updateFields = () => {
        for (const field of selectedTasks.querySelectorAll('[data-bulk-field]')) {
            const show = field.dataset.bulkField.split(',').includes(action.value);
            field.hidden = !show;
            field.querySelector('input, select').disabled = !show;
        }
    };
    action.addEventListener('change', updateFields);
    updateFields();

    const panel = selectedTasks.closest('details');
    const summary = panel.querySelector('[data-selection-summary]');
    const selectPage = document.querySelector('[data-select-page]');
    const rows = [...selectedTasks.elements].filter(field => field.type === 'checkbox' && field.name === 'ids');
    const updatePageSelection = () => {
        const selected = rows.filter(field => field.checked).length;
        selectPage.checked = rows.length > 0 && selected === rows.length;
        selectPage.indeterminate = selected > 0 && selected < rows.length;
        if (panel.hidden && selected > 0) panel.open = true;
        panel.hidden = selected === 0;
        summary.textContent = selected + (selected === 1 ? ' task selected' : ' tasks selected');
    };
    if (selectPage) {
        selectPage.addEventListener('change', () => {
            for (const field of rows) field.checked = selectPage.checked;
            updatePageSelection();
        });
        for (const field of rows) field.addEventListener('change', updatePageSelection);
        updatePageSelection();
    }
}
