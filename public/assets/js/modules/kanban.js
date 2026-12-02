// Kanban board: drag-and-drop or the per-card select changes status; on-hold asks for a reason in an in-app dialog.
// Listeners are delegated so the board keeps working after the task list refreshes it in place.
let dragged = null;

function askHoldReason() {
    const dialog = document.getElementById('board-hold-dialog');
    if (!dialog?.showModal) {
        return Promise.resolve(window.prompt('Reason for putting this task on hold')?.trim() || null);
    }
    const form = dialog.querySelector('[data-board-hold-form]');
    const field = form.elements.on_hold_reason;
    form.reset();
    for (const button of form.querySelectorAll('[data-preset]')) button.setAttribute('aria-pressed', 'false');
    dialog.returnValue = '';
    dialog.showModal();
    field.focus();

    return new Promise(resolve => {
        const controller = new AbortController();
        form.addEventListener('submit', event => {
            event.preventDefault();
            const reason = field.value.trim();
            if (!reason) {
                field.focus();
                return;
            }
            dialog.returnValue = reason;
            dialog.close();
        }, { signal: controller.signal });
        dialog.addEventListener('close', () => {
            controller.abort();
            resolve(dialog.returnValue.trim() || null);
        }, { once: true });
    });
}

async function changeStatus(card, next) {
    const status = document.querySelector('[data-board-status]');
    let hold = '';
    if (next === 'on_hold') {
        hold = await askHoldReason();
        if (!hold) return;
    }

    const token = document.querySelector('meta[name=csrf-token]').content;
    status.textContent = 'Updating task…';
    status.classList.remove('auth-alert-error');
    try {
        const response = await fetch(card.dataset.statusUrl, {
            method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ status: next, version: Number(card.dataset.taskVersion), on_hold_reason: hold }),
        });
        if (!response.ok) {
            const result = await response.json();
            throw new Error(result.error ?? result.detail ?? Object.values(result).flat().join(' '));
        }
        window.location.reload();
    } catch (error) {
        status.textContent = error.message;
        status.classList.add('auth-alert-error');
    }
}

function clearTargets() {
    for (const column of document.querySelectorAll('[data-kanban] [data-drag-over]')) column.removeAttribute('data-drag-over');
}

document.addEventListener('change', async event => {
    const select = event.target.closest('[data-kanban] [data-board-status-select]');
    if (!select) return;
    const card = select.closest('[data-board-task]');
    select.disabled = true;
    try {
        await changeStatus(card, select.value);
    } finally {
        select.value = card.dataset.status;
        select.disabled = false;
    }
});

// The whole card opens the task, except its own controls.
document.addEventListener('click', event => {
    const card = event.target.closest('[data-kanban] [data-board-card]');
    if (!card || event.defaultPrevented || event.target.closest('a, button, input, select, textarea, label, form')) return;
    if (window.getSelection()?.toString()) return;
    card.querySelector('a[data-task-open]')?.click();
});

document.addEventListener('dragstart', event => {
    const card = event.target.closest?.('[data-kanban] [data-board-task]');
    dragged = card?.draggable ? card : null;
    if (!dragged) return;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', dragged.dataset.status);
    dragged.setAttribute('data-dragging', '');
});
document.addEventListener('dragend', () => {
    dragged?.removeAttribute('data-dragging');
    dragged = null;
    clearTargets();
});
document.addEventListener('dragover', event => {
    const column = event.target.closest?.('[data-kanban] [data-board-column]');
    if (!column || !dragged || dragged.dataset.status === column.dataset.boardColumn) return;
    event.preventDefault();
    if (!column.hasAttribute('data-drag-over')) {
        clearTargets();
        column.setAttribute('data-drag-over', '');
    }
});
document.addEventListener('dragleave', event => {
    const column = event.target.closest?.('[data-kanban] [data-board-column]');
    if (column && !column.contains(event.relatedTarget)) column.removeAttribute('data-drag-over');
});
document.addEventListener('drop', async event => {
    const column = event.target.closest?.('[data-kanban] [data-board-column]');
    if (!column) return;
    event.preventDefault();
    column.removeAttribute('data-drag-over');
    const card = dragged;
    const next = column.dataset.boardColumn;
    if (!card || card.dataset.status === next) return;
    await changeStatus(card, next);
});
