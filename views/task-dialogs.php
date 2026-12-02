<?php if ($canCreate): ?>
    <dialog class="task-create-dialog" id="task-create-dialog" data-task-dialog="create" aria-labelledby="task-create-heading">
        <header class="page-heading">
            <h2 id="task-create-heading" tabindex="-1">Create task</h2>
            <form method="dialog"><button type="submit" aria-label="Close"><?php icon('X'); ?></button></form>
        </header>
        <div data-task-dialog-content></div>
    </dialog>
<?php endif; ?>
<dialog class="task-detail-dialog" id="task-detail-dialog" data-task-dialog="detail" aria-labelledby="task-detail-heading">
    <h2 id="task-detail-heading" class="visually-hidden" tabindex="-1">Task details</h2>
    <form class="task-detail-dialog-close" method="dialog">
        <button type="submit" aria-label="Close task details"><?php icon('X'); ?></button>
    </form>
    <div data-task-dialog-content></div>
</dialog>
