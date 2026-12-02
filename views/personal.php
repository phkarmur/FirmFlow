<div class="task-detail-grid">
    <section class="workspace-panel">
        <h2>Personal to-dos</h2>
        <?php foreach ($todos as $todo): ?>
            <div class="task-detail-item">
                <span <?= $todo['is_done'] ? 'style="text-decoration: line-through"' : '' ?>><?= e($todo['text']) ?></span>
                <?php if ($todo['due_date']): ?><small><?= e(firmDate($todo['due_date'], $firm)) ?></small><?php endif; ?>
                <?php $endpoint = e($http->url('/api/v1/tasks/personal-todos/'.$todo['id'])); ?>
                <form method="post" action="<?= $endpoint ?>" data-api-form data-method="PATCH" data-reload class="settings-form task-action">
                    <input type="hidden" name="is_done" value="<?= $todo['is_done'] ? 0 : 1 ?>">
                    <button type="submit" class="btn-sm"><?= $todo['is_done'] ? 'Reopen' : 'Done' ?></button>
                    <p role="status" data-form-status></p>
                </form>
                <form method="post" action="<?= $endpoint ?>" data-api-form data-method="DELETE" data-reload class="settings-form task-action" data-confirm="Remove this to-do?">
                    <button type="submit" class="btn-sm btn-danger-text">Remove</button>
                    <p role="status" data-form-status></p>
                </form>
            </div>
        <?php endforeach; ?>
        <form method="post" action="<?= e($http->url('/api/v1/tasks/personal-todos')) ?>" data-api-form data-method="POST" data-reload class="settings-form task-action">
            <label for="text">New to-do <input id="text" name="text" maxlength="255" required></label>
            <label for="due_date">Due date (optional) <input id="due_date" name="due_date" type="date" data-nullable></label>
            <button type="submit">Add to-do</button>
            <p role="status" data-form-status></p>
        </form>
    </section>
    <section class="workspace-panel">
        <h2>Sticky notes</h2>
        <?php foreach ($notes as $note): ?>
            <details class="task-detail-item">
                <summary><?= e($note['title'] ?: 'Note') ?></summary>
                <p class="preserve-lines"><?= e($note['content']) ?></p>
                <?php $endpoint = e($http->url('/api/v1/tasks/sticky-notes/'.$note['id'])); ?>
                <form method="post" action="<?= $endpoint ?>" data-api-form data-method="PATCH" data-reload class="settings-form task-action">
                    <label>Title <input name="title" value="<?= e($note['title']) ?>" maxlength="100"></label>
                    <label>Note <textarea name="content"><?= e($note['content']) ?></textarea></label>
                    <button type="submit" class="btn-sm">Save</button>
                    <p role="status" data-form-status></p>
                </form>
                <form method="post" action="<?= $endpoint ?>" data-api-form data-method="DELETE" data-reload class="settings-form task-action" data-confirm="Remove this note?">
                    <button type="submit" class="btn-sm btn-danger-text">Remove</button>
                    <p role="status" data-form-status></p>
                </form>
            </details>
        <?php endforeach; ?>
        <form method="post" action="<?= e($http->url('/api/v1/tasks/sticky-notes')) ?>" data-api-form data-method="POST" data-reload class="settings-form task-action">
            <label for="title">Title <input id="title" name="title" maxlength="100"></label>
            <label for="content">New note <textarea id="content" name="content"></textarea></label>
            <button type="submit">Add note</button>
            <p role="status" data-form-status></p>
        </form>
    </section>
</div>
