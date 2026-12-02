<?php $initials = static function (string $name): string {
    $words = preg_split('/\s+/u', trim($name)) ?: [];
    return mb_strtoupper(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), array_slice($words, 0, 2))));
}; ?>
<p role="status" data-board-status></p>
<div class="task-board" data-kanban>
    <?php foreach (array_diff_key($statuses, ['deleted' => true]) as $state => $caption): ?>
        <?php $cards = array_filter($listing['results'], static fn (array $task) => $task['status'] === $state); ?>
        <section class="board-column" data-board-column="<?= e($state) ?>" aria-label="<?= e($caption) ?>">
            <h2><?= e($caption) ?> <span class="task-state" data-state="<?= e($state) ?>"><?= e(count($cards)) ?></span></h2>
            <div class="board-column-cards">
                <?php if (!$cards): ?><p class="board-empty">Drop tasks here</p><?php endif; ?>
                <?php foreach ($cards as $task): ?>
                    <?php
                    $admin = \FirmFlow\Auth::isAdmin($actor);
                    $direct = in_array($actor['id'], [$task['assigned_user'], $task['leader_user'], $task['manager_user']], true);
                    $canMove = $admin || $direct;
                    $canComplete = $admin || ($firm['staff_can_complete'] && in_array($actor['id'], [$task['assigned_user'], $task['leader_user']], true));
                    ?>
                    <article class="board-task" data-board-card draggable="<?= $canMove ? 'true' : 'false' ?>" data-board-task data-status="<?= e($state) ?>"
                        data-task-version="<?= e($task['version']) ?>" data-status-url="<?= e($http->url('/api/v1/tasks/'.$task['id'].'/change_status')) ?>">
                        <div class="board-task-row">
                            <code class="task-reference"><?= e($task['task_number']) ?></code>
                            <span class="task-priority" data-priority="<?= e($task['priority']) ?>"><?= e($task['priority']) ?></span>
                        </div>
                        <div>
                            <a class="board-task-title" href="<?= e($http->url('/tasks/'.$task['id'])) ?>" data-task-open><?= e($task['title'] ?: $task['task_type_name']) ?></a>
                            <p class="muted"><?= e($task['client_name']) ?> · <?= e($task['client_pan'] ?: 'No PAN') ?></p>
                            <?php if ($task['is_blocked']): ?><span class="task-priority" data-priority="high">Blocked</span><?php endif; ?>
                        </div>
                        <div class="board-task-row board-task-metadata">
                            <span><?= e($task['period_label'] ?: ($task['fy_label'] ?: 'One-off')) ?></span>
                            <?php require __DIR__.'/task-due-chip.php'; ?>
                        </div>
                        <div class="board-task-row board-task-metadata">
                            <?php if (\FirmFlow\Auth::mayPickUpTask($firm, $task)): require __DIR__.'/task-pickup.php'; else: ?>
                                <span class="board-assignee"><?php if ($task['assigned_user']): ?><span class="avatar avatar-sm" aria-hidden="true"><?= e($initials($task['assigned_user_name'])) ?></span><?php endif; ?><?= e($task['assigned_user'] ? $task['assigned_user_name'] : 'Unassigned') ?></span>
                            <?php endif; ?>
                            <?php if ($canMove): ?>
                                <select aria-label="Change status for <?= e($task['task_number']) ?>" data-board-status-select>
                                    <option value="<?= e($state) ?>"><?= e($caption) ?></option>
                                    <?php foreach (\FirmFlow\TaskStatus::TRANSITIONS[$state] as $next): ?>
                                        <?php if ($next !== 'deleted' && ($next !== 'completed' || $canComplete)): ?>
                                            <option value="<?= e($next) ?>"><?= e($statuses[$next]) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<dialog class="task-modal" id="board-hold-dialog" aria-labelledby="board-hold-heading">
    <div class="dialog-head">
        <h2 id="board-hold-heading" tabindex="-1"><?php icon('AlertTriangle'); ?>On-hold reason</h2>
        <form method="dialog"><button type="submit" class="dialog-close" aria-label="Close"><?php icon('X'); ?></button></form>
    </div>
    <form class="settings-form task-modal-form" data-board-hold-form>
        <p class="muted task-modal-note">Select a standard compliance reason or write your own note. This reason is recorded in the task history.</p>
        <div class="reason-presets" role="group" aria-label="Common reasons" data-preset-target="on_hold_reason">
            <?php foreach (\FirmFlow\TaskStatus::HOLD_PRESETS as $preset): ?><button type="button" data-preset="<?= e($preset) ?>" aria-pressed="false"><?= e($preset) ?></button><?php endforeach; ?>
        </div>
        <?php textField('Reason', 'on_hold_reason', null, ['id' => 'board-hold-reason', 'rows' => 2, 'required' => true, 'maxlength' => 2000, 'placeholder' => 'Specific details regarding the hold…']); ?>
        <div class="dialog-actions task-modal-actions"><button type="button" class="btn-secondary" data-task-modal-close>Cancel</button><button type="submit">Put on hold</button></div>
    </form>
</dialog>
