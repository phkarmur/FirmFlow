const board = document.querySelector('[data-kanban]');

if (board) {
    const status = document.querySelector('[data-board-status]');
    let dragged = null;
    async function changeStatus(card, next) {
        const hold = next === 'on_hold' ? window.prompt('Reason for putting this task on hold')?.trim() : '';
        if (next === 'on_hold' && !hold) return;

        const token = document.querySelector('meta[name=csrf-token]').content;
        status.textContent = 'Updating task…';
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
        }
    }

    board.addEventListener('change', async event => {
        const select = event.target.closest('[data-board-status-select]');
        if (!select) return;
        const card = select.closest('[data-board-task]');
        const next = select.value;
        select.disabled = true;
        try {
            await changeStatus(card, next);
        } finally {
            select.value = card.dataset.status;
            select.disabled = false;
        }
    });
    board.addEventListener('dragstart', (event) => {
        dragged = event.target.closest('[data-board-task]');
        if (!dragged?.draggable) {
            dragged = null;
            return;
        }
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.dataset.status);
    });
    board.addEventListener('dragend', () => {
        dragged = null;
        for (const column of board.querySelectorAll('[data-drag-over]')) column.removeAttribute('data-drag-over');
    });
    for (const column of board.querySelectorAll('[data-board-column]')) {
        column.addEventListener('dragover', (event) => {
            if (!dragged || dragged.dataset.status === column.dataset.boardColumn) return;
            event.preventDefault();
            column.setAttribute('data-drag-over', '');
        });
        column.addEventListener('dragleave', (event) => {
            if (!column.contains(event.relatedTarget)) column.removeAttribute('data-drag-over');
        });
        column.addEventListener('drop', async (event) => {
            event.preventDefault();
            column.removeAttribute('data-drag-over');
            const card = dragged;
            const next = column.dataset.boardColumn;
            if (!card || card.dataset.status === next) return;
            await changeStatus(card, next);
        });
    }
}
