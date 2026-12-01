import { apiFormError } from './api-forms.js';

const filter = document.querySelector('[data-team-filter]');
const directory = document.querySelector('[data-team-directory]');
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

async function request(url, method, data) {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(data),
    });
    const result = await response.json();
    if (!response.ok) throw new Error(apiFormError(result));
    return result;
}

if (filter) {
    let debounce;
    let pending;
    async function refresh(url) {
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        const endpoint = new URL(url);
        endpoint.searchParams.set('fragment', 'directory');
        directory.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(endpoint, { signal: controller.signal });
            if (response.redirected) return location.assign(response.url);
            if (!response.ok) throw new Error('Team list unavailable.');
            const html = await response.text();
            if (controller.signal.aborted) return;
            directory.innerHTML = html;
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(url);
        } finally {
            if (!controller.signal.aborted) directory.removeAttribute('aria-busy');
        }
    }
    filter.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(debounce);
        const url = new URL(filter.action);
        for (const [key, value] of new FormData(filter)) {
            if (value.trim()) url.searchParams.set(key, value.trim());
        }
        refresh(url);
    });
    filter.elements.role.addEventListener('change', () => filter.requestSubmit());
    filter.elements.search.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(() => filter.requestSubmit(), 300);
    });
    directory.addEventListener('change', async event => {
        const form = event.target.closest('[data-team-permission]');
        if (!form) return;
        const select = form.elements.can_create_tasks;
        const previous = [...select.options].find(option => option.defaultSelected).value;
        const status = form.querySelector('[data-form-status]');
        select.disabled = true;
        status.textContent = 'Saving…';
        status.classList.remove('auth-alert-error');
        try {
            const value = select.value === '' ? null : select.value === '1';
            const result = await request(form.action, 'PATCH', { can_create_tasks: value });
            select.selectedOptions[0].defaultSelected = true;
            for (const option of select.options) {
                if (option.value !== select.value) option.defaultSelected = false;
            }
            form.querySelector('[data-team-effective]').textContent = 'Now: ' +
                (result.effective_can_create_tasks ? 'can create' : 'cannot create');
            status.textContent = 'Permission saved.';
        } catch (error) {
            select.value = previous;
            status.textContent = error.message;
            status.classList.add('auth-alert-error');
        } finally {
            select.disabled = false;
        }
    });
}

document.addEventListener('api-form:saved', event => {
    const form = event.target;
    if (!form.matches('[data-team-password]')) return;
    event.preventDefault();
    form.querySelector('[data-team-password-confirm]').hidden = true;
    form.querySelector('[data-form-status]').textContent = event.detail.message;
    form.querySelector('code').textContent = event.detail.temporary_password;
    form.querySelector('[data-team-password-result]').hidden = false;
    form.querySelector('[data-team-copy]').focus();
});

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-team-copy]');
    if (!button) return;
    const password = button.closest('form').querySelector('code');
    try {
        await navigator.clipboard.writeText(password.textContent);
        button.textContent = 'Copied';
    } catch {
        const range = document.createRange();
        range.selectNodeContents(password);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
    }
});

async function handover(form) {
    const status = form.querySelector('[data-form-status]');
    const submit = form.querySelector('[data-team-handover-submit]');
    const roles = [...form.querySelectorAll('[name=roles]')];
    const deactivate = form.dataset.deactivateUrl;
    let counts;
    let saving = false;
    let changed = false;
    const selected = () => roles.filter(input => input.checked).map(input => input.value);
    const total = () => selected().reduce((sum, role) => sum + (counts[role] ?? 0), 0);
    const controls = () => {
        const moving = counts && total() > 0;
        form.elements.to_user_id.required = moving;
        form.elements.reason.required = moving;
        submit.disabled = saving || !counts || (!moving && !deactivate);
        if (deactivate) submit.textContent = moving ? 'Move tasks and deactivate' : 'Deactivate';
    };

    async function preview() {
        const result = await request(form.action, 'POST', { preview: true });
        counts = result.counts;
        for (const count of form.querySelectorAll('[data-team-role]')) {
            count.textContent = `(${counts[count.dataset.teamRole] ?? 0})`;
        }
        const hasTasks = Object.values(counts).some(count => count > 0);
        form.querySelector('[data-team-no-tasks]').hidden = hasTasks;
        form.querySelector('[data-team-has-tasks]').hidden = !hasTasks;
        form.querySelector('[data-team-handover-fields]').hidden = false;
        const sample = form.querySelector('[data-team-task-sample]');
        sample.hidden = !result.tasks.length;
        sample.querySelector('ul').replaceChildren(...result.tasks.map(task => {
            const item = document.createElement('li');
            item.textContent = `${task.task_number} · ${task.title}`;
            return item;
        }));
        controls();
    }

    try {
        await preview();
        status.textContent = '';
    } catch (error) {
        status.textContent = error.message;
        status.classList.add('auth-alert-error');
        return;
    }
    form.addEventListener('change', controls);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        saving = true;
        controls();
        status.textContent = 'Saving…';
        status.classList.remove('auth-alert-error');
        try {
            if (total() > 0) {
                const result = await request(form.action, 'POST', {
                    to_user_id: form.elements.to_user_id.value, roles: selected(), reason: form.elements.reason.value,
                });
                changed ||= Object.values(result.moved).some(count => count > 0);
                if (result.errors.length) {
                    throw new Error(result.errors.slice(0, 10).map(entry =>
                        `${entry.task_number} (${entry.role}): ${entry.error}`).join(' '));
                }
            }
            if (deactivate) await request(deactivate, 'PATCH', { is_active: false });
            const dialog = form.closest('dialog[data-workbench-dialog]');
            if (dialog) dialog.dispatchEvent(new CustomEvent('workbench:changed', { detail: { close: true } }));
            else location.assign(form.dataset.returnUrl);
        } catch (error) {
            status.textContent = error.message;
            status.classList.add('auth-alert-error');
            if (changed) {
                try {
                    await preview();
                } catch {
                    counts = null;
                }
            }
        } finally {
            saving = false;
            controls();
        }
    });
}

function wireHandover(root) {
    for (const form of root.querySelectorAll('[data-team-handover]')) handover(form);
}

wireHandover(document);
document.addEventListener('workbench:ready', event => wireHandover(event.target));
