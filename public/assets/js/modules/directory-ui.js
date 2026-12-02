// directory-ui: clients, catalogue, team and reports enhancements. No dependencies.
// Everything is delegated from document so it also works inside dialogs loaded later.

const contactFields = { name: 'contactName', role: 'contactRole', email: 'contactEmail', phone: 'contactPhone' };

function openContactForm(trigger) {
    const root = trigger.closest('[data-client-contacts]');
    const form = root?.querySelector('[data-contact-form]');
    if (!form) return;
    const url = trigger.getAttribute('data-contact-edit');
    const editing = Boolean(url);
    form.setAttribute('action', editing ? url : form.dataset.createUrl);
    if (editing) form.dataset.method = 'PATCH';
    else delete form.dataset.method;
    for (const [field, key] of Object.entries(contactFields)) {
        const input = form.elements[field];
        if (input) input.value = trigger.dataset[key] ?? (field === 'role' ? 'owner' : '');
    }
    form.elements.is_primary.checked = trigger.dataset.contactPrimary === '1';
    form.elements.receives_task_emails.checked = (trigger.dataset.contactEmails ?? '1') === '1';
    const title = form.querySelector('[data-contact-form-title]');
    if (title) title.textContent = editing ? 'Edit ' + (trigger.dataset.contactName || 'contact') : 'New contact';
    const status = form.querySelector('[data-form-status]');
    if (status) {
        status.textContent = '';
        status.classList.remove('auth-alert-error');
    }
    form.hidden = false;
    form.elements.name.focus();
}

function detectedPan(input) {
    const badge = input.closest('form')?.querySelector('[data-pan-detected]');
    if (!badge) return;
    queueMicrotask(() => {
        const type = input.form.elements.client_type;
        if (input.value.length < 4 || !type) {
            badge.hidden = true;
            return;
        }
        badge.hidden = false;
        badge.textContent = `4th Char '${input.value[3]}' = ${type.value.toUpperCase()}`;
    });
}

document.addEventListener('input', event => {
    if (event.target.matches?.('[data-client-pan]')) detectedPan(event.target);
});

document.addEventListener('click', event => {
    const target = event.target;
    const contactEdit = target.closest('[data-contact-edit]');
    if (contactEdit) {
        openContactForm(contactEdit);
        return;
    }
    const contactCancel = target.closest('[data-contact-cancel]');
    if (contactCancel) {
        contactCancel.closest('[data-contact-form]').hidden = true;
        return;
    }
    const rename = target.closest('[data-group-rename]');
    if (rename) {
        const item = rename.closest('[data-group-item]');
        item.querySelector('[data-group-view]').hidden = true;
        const form = item.querySelector('[data-group-form]');
        form.hidden = false;
        form.elements.name.select();
        return;
    }
    const groupCancel = target.closest('[data-group-cancel]');
    if (groupCancel) {
        const item = groupCancel.closest('[data-group-item]');
        const form = item.querySelector('[data-group-form]');
        form.reset();
        form.hidden = true;
        item.querySelector('[data-group-view]').hidden = false;
        item.querySelector('[data-group-rename]').focus();
        return;
    }
    const preset = target.closest('.reason-presets [data-reveal-reason]');
    if (preset) {
        for (const button of preset.parentElement.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(button === preset));
        }
    }
});

// Reports: filters re-run the report when they change. The "Run report" button stays as the no-JS fallback.
for (const form of document.querySelectorAll('[data-report-filters]')) {
    const run = form.querySelector('[data-report-run]');
    if (run) run.hidden = true;
    const submit = () => {
        const page = form.elements.page;
        if (page) page.disabled = true;
        form.requestSubmit();
    };
    // Text fields run on change (blur) or Enter so typing is never interrupted by a reload.
    form.addEventListener('change', event => {
        if (event.target.matches('select, input')) submit();
    });
    form.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('input')) {
            event.preventDefault();
            submit();
        }
    });
    form.addEventListener('submit', () => form.setAttribute('aria-busy', 'true'));
}
