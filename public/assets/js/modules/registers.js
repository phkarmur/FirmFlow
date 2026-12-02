// registers module UI: DSC register and document inward/outward register. No dependencies.
// Dialog content is loaded on demand by workbench-dialogs.js, so everything here is delegated from document.

const filterForm = (element) => element.closest('[data-register-filter]');

// ---------- Filter bars: apply on change, and keep the URL free of empty parameters ----------
document.addEventListener('change', (event) => {
    const form = filterForm(event.target);
    if (form && event.target.matches('select, input[type=date]')) form.requestSubmit();
});
document.addEventListener('search', (event) => {
    const form = filterForm(event.target);
    if (form && event.target.value === '') form.requestSubmit();
}, true);
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!form.matches?.('[data-register-filter]')) return;
    for (const field of form.elements) {
        if (field.name && field.value === '') field.disabled = true;
    }
});
// Fields disabled for a cleaner URL must come back if the page is restored from the back/forward cache.
window.addEventListener('pageshow', () => {
    for (const form of document.querySelectorAll('[data-register-filter]')) {
        for (const field of form.elements) field.disabled = false;
    }
});

// ---------- Conditional sections driven by radio groups (custody, give-to, direction) ----------
function syncSwitches(form) {
    for (const section of form.querySelectorAll('[data-show-when]')) {
        const control = form.elements[section.dataset.showWhen];
        const current = control instanceof RadioNodeList ? control.value : control?.value;
        const show = current === section.dataset.showValue;
        section.hidden = !show;
        section.disabled = !show;
    }
    const direction = form.elements.direction;
    const label = form.querySelector('[data-register-staff-label]');
    if (label && direction) label.textContent = direction.value === 'outward' ? 'Sent by' : 'Received by';
}

// ---------- Original / returnable fields on the document form ----------
function syncReturn(form) {
    const box = form.querySelector('[data-register-returnbox]');
    const type = form.querySelector('[data-register-doctype]');
    if (!box || !type) return;
    const original = type.value === 'original';
    box.hidden = !original;
    box.disabled = !original;
    const returnable = form.querySelector('[data-register-returnable]');
    const fields = form.querySelector('[data-register-returnfields]');
    const open = original && returnable.checked;
    fields.hidden = !open;
    for (const input of fields.querySelectorAll('input, select')) input.disabled = !open;
    // An original no longer marked returnable must clear the flag on the server too.
    if (!original) returnable.checked = false;
}

// ---------- DSC validity: valid to must be after valid from ----------
function syncValidity(form) {
    const from = form.querySelector('[data-register-from]');
    const to = form.querySelector('[data-register-to]');
    if (!from || !to) return;
    const bad = from.value && to.value && to.value <= from.value;
    to.setCustomValidity(bad ? 'Valid to must be after valid from.' : '');
    to.min = from.value || '';
    const hint = form.querySelector('[data-register-validity]');
    if (hint) {
        if (from.value && to.value && !bad) {
            const days = Math.round((Date.parse(to.value) - Date.parse(from.value)) / 86400000);
            const years = days / 365.25;
            hint.textContent = `Valid for ${days} days${years >= 0.9 ? ` (about ${Math.round(years * 10) / 10} ${years < 1.5 ? 'year' : 'years'})` : ''}.`;
            hint.hidden = false;
        } else {
            hint.hidden = true;
        }
    }
}

// ---------- Client checklist on the DSC form ----------
function syncPicked(form) {
    const counter = form.querySelector('[data-register-picked]');
    if (!counter) return;
    const count = form.querySelectorAll('[data-register-picker] input[type=checkbox]:checked').length;
    counter.textContent = `${count} selected`;
}

function filterPicker(input) {
    const form = input.closest('form');
    const query = input.value.trim().toLowerCase();
    let shown = 0;
    for (const option of form.querySelectorAll('[data-register-option]')) {
        const match = !query || option.dataset.registerOption.includes(query) || option.querySelector('input').checked;
        option.hidden = !match;
        if (match) shown += 1;
    }
    const empty = form.querySelector('[data-register-picker-empty]');
    if (empty) empty.hidden = shown > 0;
}

// ---------- Task picker scoped to the chosen client ----------
let taskRequest;
async function loadTasks(select) {
    const form = select.closest('form');
    const target = form.querySelector('[data-register-task]');
    if (!target) return;
    taskRequest?.abort();
    const blank = new Option(select.value ? 'No task' : 'Choose a client first', '');
    if (!select.value) {
        target.replaceChildren(blank);
        target.disabled = true;
        return;
    }
    const request = new AbortController();
    taskRequest = request;
    target.replaceChildren(new Option('Loading tasks…', ''));
    target.disabled = true;
    try {
        const url = new URL(select.dataset.tasksUrl, window.location.href);
        url.searchParams.set('client', select.value);
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
        if (!response.ok) throw new Error('Could not load tasks.');
        const data = await response.json();
        const options = data.results.map((task) => new Option(`${task.task_number} · ${task.title}${task.status === 'completed' ? ' (completed)' : ''}`, task.id));
        target.replaceChildren(new Option(options.length ? 'No task' : 'No tasks for this client', ''), ...options);
        target.disabled = false;
    } catch (error) {
        if (error.name === 'AbortError') return;
        target.replaceChildren(new Option('Could not load tasks', ''));
        target.disabled = false;
    }
}

function initialise(root) {
    for (const form of root.querySelectorAll('[data-register-form]')) {
        syncSwitches(form);
        syncReturn(form);
        syncValidity(form);
        syncPicked(form);
    }
}

document.addEventListener('change', (event) => {
    const form = event.target.closest('[data-register-form]');
    if (!form) return;
    if (event.target.matches('[data-register-switch]')) syncSwitches(form);
    if (event.target.matches('[data-register-doctype], [data-register-returnable]')) syncReturn(form);
    if (event.target.matches('[data-register-from], [data-register-to]')) syncValidity(form);
    if (event.target.matches('[data-register-picker] input')) syncPicked(form);
    if (event.target.matches('[data-register-client]')) loadTasks(event.target);
});

document.addEventListener('input', (event) => {
    const target = event.target;
    if (target.matches('[data-register-picker-filter]')) filterPicker(target);
    if (target.matches('[data-register-form] input[name=pan]')) {
        const position = target.selectionStart;
        target.value = target.value.toUpperCase();
        target.setSelectionRange(position, position);
    }
    if (target.matches('[data-register-preset-target]')) {
        for (const button of target.form.querySelectorAll('[data-register-preset]')) {
            button.setAttribute('aria-pressed', String(button.dataset.registerPreset === target.value));
        }
    }
});

document.addEventListener('click', (event) => {
    const preset = event.target.closest('[data-register-preset]');
    if (preset) {
        const input = preset.closest('form').querySelector('[data-register-preset-target]');
        input.value = preset.dataset.registerPreset;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
        return;
    }
    // A link inside an open dialog that should replace that dialog's content (detail → edit).
    const swap = event.target.closest('a[data-register-swap]');
    if (swap && !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) {
        const current = swap.closest('dialog');
        if (!current) return;
        event.preventDefault();
        current.close();
        const opener = document.createElement('a');
        opener.href = swap.href;
        opener.hidden = true;
        opener.dataset.openDialog = swap.dataset.registerSwap;
        if (swap.dataset.dialogTitle) opener.dataset.dialogTitle = swap.dataset.dialogTitle;
        document.body.append(opener);
        opener.click();
        opener.remove();
    }
});

// Content loaded into a workbench dialog announces itself; the full-page fallback is ready at load.
document.addEventListener('workbench:ready', (event) => initialise(event.target));
initialise(document);
