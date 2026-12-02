const notice = document.querySelector('[data-batch-notice]');
const noticeKey = 'firmflow.batchNotice';
if (notice) {
    const message = sessionStorage.getItem(noticeKey);
    if (message) {
        sessionStorage.removeItem(noticeKey);
        notice.textContent = message;
        notice.hidden = false;
    }
}

document.addEventListener('change', event => {
    const form = event.target.closest('[data-batch-preview]');
    if (form) form.nextElementSibling.hidden = true;
});

document.addEventListener('api-form:saved', event => {
    const form = event.target;
    const result = event.detail;
    if (form.matches('[data-batch-commit]')) {
        sessionStorage.setItem(noticeKey, `${result.created_count} task(s) created, ${result.skipped_count} skipped, ${result.error_count} error(s) for ${result.period_label}.`);
        return;
    }
    if (form.matches('.batch-editor') && notice) {
        sessionStorage.setItem(noticeKey, 'Batch saved.');
        return;
    }
    if (!form.matches('[data-batch-preview]')) return;

    event.preventDefault();
    form.querySelector('[data-form-status]').textContent = '';
    if (String(result.period) !== form.elements.period_id.value) return;

    const preview = form.nextElementSibling;
    preview.querySelector('[data-batch-count]').textContent =
        `${result.created_count} task(s) will be created, ${result.skipped_count} skipped. Check the list, then confirm.`;
    const tbody = preview.querySelector('tbody');
    tbody.replaceChildren(...result.items.map(item => {
        const row = document.createElement('tr');
        row.insertCell().textContent = item.client_name;
        const outcome = document.createElement('span');
        outcome.className = 'batch-outcome';
        outcome.dataset.outcome = item.outcome;
        const label = item.outcome.replaceAll('_', ' ');
        outcome.textContent = label[0].toUpperCase() + label.slice(1);
        row.insertCell().append(outcome);
        row.insertCell().textContent = item.message;
        return row;
    }));
    const commit = preview.querySelector('[data-batch-commit]');
    commit.elements.run_id.value = result.id;
    commit.querySelector('[data-form-status]').textContent = '';
    const button = commit.querySelector('[data-batch-create]');
    button.disabled = result.created_count === 0;
    button.textContent = `Create ${result.created_count} task(s)`;
    preview.hidden = false;
});
