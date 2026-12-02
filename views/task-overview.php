<?php
$id = $task['id'];
$live = $task['status'] !== 'deleted';
$open = $live && $task['status'] !== 'completed';
$today = (new DateTimeImmutable('today', new DateTimeZone($firm['timezone'])))->format('Y-m-d');
$permissions = $task['my_permissions'];
$statuses = \FirmFlow\TaskStatus::TRANSITIONS[$task['status']];
$caption = static fn (string $state): string => ucfirst(str_replace('_', ' ', $state));
$action = static fn (string $name = ''): string => $http->url('/api/v1/tasks/'.$id.($name ? '/'.$name : ''));
$version = ['version' => $task['version']];
$people = array_column($staff, 'full_name', 'id');
$issues = array_filter($task['issues'], static fn (array $issue): bool => $issue['status'] === 'open');
$pending = count(array_filter($task['milestones'], static fn (array $progress): bool => $progress['status'] === 'pending'));
$mandatory = count(array_filter($task['todos'], static fn (array $todo): bool => $todo['is_mandatory'] && !$todo['is_done']));
$blocking = count(array_filter($issues, static fn (array $issue): bool => $issue['blocks_completion']));
$details = [$pending ? $pending.' milestone(s)' : null, $mandatory ? $mandatory.' mandatory to-do(s)' : null, $blocking ? $blocking.' blocking issue(s)' : null];
$class = $task['due_date'] === $today && $open ? 'today' : ($task['due_date'] < $today && in_array($task['status'], ['not_started','in_process'], true) ? 'overdue' : null);
$canMarkCompleted = $permissions['can_complete'] && in_array('completed', $statuses, true);
$moves = [];
if ($live && $permissions['can_change_status'] && $task['status'] !== 'completed') {
    foreach ($statuses as $status) {
        if (!in_array($status, ['deleted', 'completed'], true)) {
            $moves[$status] = $caption($status);
        }
    }
}
$canReopen = $permissions['can_reopen'] && $task['status'] === 'completed';
$taken = array_flip(array_filter([$task['assigned_user'], $task['leader_user'], $task['manager_user'], ...array_column($task['members'], 'user')]));
$addable = array_diff_key($people, $taken);
// Small modal used by the header actions and tab rows; opened by task-ui.js through data-task-modal.
$modal = static function (string $modalId, string $heading, Closure $body, string $icon = ''): void {
    ?>
    <dialog class="task-modal" id="<?= e($modalId) ?>" aria-labelledby="<?= e($modalId.'-heading') ?>">
        <div class="dialog-head">
            <h2 id="<?= e($modalId.'-heading') ?>" tabindex="-1"><?php if ($icon) icon($icon); ?><?= e($heading) ?></h2>
            <form method="dialog"><button type="submit" class="dialog-close" aria-label="Close"><?php icon('X'); ?></button></form>
        </div>
        <?php $body(); ?>
    </dialog>
    <?php
};
$modalButtons = static function (string $label, string $class = ''): void {
    echo '<div class="dialog-actions task-modal-actions"><button type="button" class="btn-secondary" data-task-modal-close>Cancel</button>'
        .'<button type="submit"'.htmlAttributes(['class' => $class ?: null]).'>'.e($label).'</button></div>';
};
$presets = static function (array $options, string $field): void {
    echo '<div class="reason-presets" role="group" aria-label="Common reasons" data-preset-target="'.e($field).'">';
    foreach ($options as $option) {
        echo '<button type="button" data-preset="'.e($option).'" aria-pressed="false">'.e($option).'</button>';
    }
    echo '</div>';
};
?>
<div class="task-detail-banner" data-task-banner>
    <div class="task-detail-meta">
        <span class="task-number"><span data-task-number><?= e($task['task_number']) ?></span>
            <button type="button" data-copy-task-number aria-label="Copy task number" title="Copy task number"><?php icon('Copy', 'copy-idle'); ?><?php icon('CheckCheck', 'copy-done'); ?></button></span>
        <span class="task-status-badge" data-state="<?= e($task['status']) ?>"><?= e($caption($task['status'])) ?></span>
        <span class="task-type-badge"><?= e($task['task_type_name']) ?></span>
        <span class="task-period-label"><?= e($task['period_label'] ?: ($task['fy_label'] ?: 'No period')) ?>
            <?php if ($task['ay_label']): ?> · <?= e($task['ay_label']) ?><?php endif; ?>
        </span>
        <?php if ($task['priority'] === 'high'): ?><span class="task-priority-badge">High priority</span><?php endif; ?>
    </div>
    <h1><?= e($task['title']) ?></h1>
    <p><?= e($task['client_name']) ?> <span class="task-client-ids"><?php if ($task['client_pan']): ?>· PAN <?= e($task['client_pan']) ?><?php endif; ?>
        <?php if ($task['client_gstin']): ?> · GSTIN <?= e($task['client_gstin']) ?><?php endif; ?></span></p>
    <div class="task-detail-top-actions" data-task-header-actions>
        <?php if ($canMarkCompleted): ?>
            <?php actionStart($action('change_status'), hidden: $version + ['status' => 'completed'], attributes: ['class' => 'task-action task-detail-completion']); ?>
            <button type="submit" class="btn-sm btn-primary" title="<?= $mandatory || $pending || $blocking ? 'Some items are still open (see the yellow bar).' : 'Everything is done.' ?>"><?php icon('Check'); ?> Mark completed</button>
            <?php actionEnd(); ?>
        <?php endif; ?>
        <?php if ($moves): ?>
            <?php actionStart($action('change_status'), hidden: $version, attributes: ['class' => 'task-action task-move-form', 'data-task-move-form' => true]); ?>
            <select name="status" aria-label="Change status" data-task-move required>
                <option value="">Move to…</option>
                <?php foreach ($moves as $status => $label): ?><option value="<?= e($status) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
            <?php actionEnd(); ?>
        <?php endif; ?>
        <?php if ($permissions['can_pickup']): ?>
            <?php actionStart($action('pickup'), attributes: ['class' => 'task-action task-header-form']); ?>
            <button type="submit" class="btn-sm btn-purple"><?php icon('Sparkles'); ?> Assign to me</button>
            <?php actionEnd(); ?>
        <?php endif; ?>
        <?php if ($permissions['can_edit'] && $live): ?>
            <button type="button" class="btn-sm" data-task-modal="task-edit-dialog" aria-haspopup="dialog"><?php icon('Pencil'); ?> Edit</button>
        <?php endif; ?>
        <?php if ($permissions['can_reassign'] && $live): ?>
            <button type="button" class="btn-sm" data-task-modal="task-reassign-dialog" aria-haspopup="dialog"><?php icon('UserCog'); ?> Re-assign</button>
        <?php endif; ?>
        <?php if ($canReopen): ?>
            <button type="button" class="btn-sm" data-task-modal="task-reopen-dialog" aria-haspopup="dialog"><?php icon('RotateCcw'); ?> Reopen</button>
        <?php endif; ?>
        <a class="btn btn-sm" href="<?= e($http->url('/tasks/'.$id.'/print?print=1')) ?>" target="_blank" rel="noopener" aria-label="Print or save task as PDF"><?php icon('Printer'); ?> Print / PDF</a>
        <?php if ($permissions['can_delete'] && $live): ?>
            <button type="button" class="btn-sm btn-danger-text task-delete-button" data-task-modal="task-delete-dialog" aria-haspopup="dialog"><?php icon('Trash2'); ?> Delete</button>
        <?php endif; ?>
    </div>
</div>
<div class="task-detail-layout">
<div class="task-detail-main">
<?php if ($open && ($mandatory || $pending || $blocking)): ?>
    <p class="task-completion-banner"><?php icon('AlertTriangle'); ?><span><strong>Before completing:</strong> <?= e(implode(', ', array_filter($details))) ?> still open.</span></p>
<?php endif; ?>
<?php if ($task['status'] === 'on_hold' && $task['on_hold_reason']): ?>
    <p class="task-completion-banner task-hold-banner"><span><strong>On hold:</strong> <?= e($task['on_hold_reason']) ?></span></p>
<?php endif; ?>
<?php if ($task['description']): ?>
    <div class="task-summary-notes"><h3>Notes</h3><p class="preserve-lines"><?= e($task['description']) ?></p></div>
<?php endif; ?>
<?php require __DIR__.'/task-tab-panels.php'; ?>
</div>
<aside class="task-detail-summary task-detail-side" data-task-summary aria-labelledby="task-summary-heading">
    <h2 id="task-summary-heading">Details</h2>
    <dl class="task-side-list">
        <div>
            <dt>Due date</dt>
            <dd><span class="task-due"<?= htmlAttributes(['data-due' => $class]) ?>><?= e(firmDate($task['due_date'], $firm)) ?><?= $class === 'overdue' ? ' · overdue' : ($class === 'today' ? ' · today' : '') ?></span>
                <small><?= $task['due_date_source'] === 'manual' ? 'Set by hand' : 'Based on a due-date rule' ?></small></dd>
        </div>
        <?php foreach (['Assigned to' => $task['assigned_user'] ? $task['assigned_user_name'] : '', 'Leader' => $task['leader_user_name'], 'Manager' => $task['manager_user_name']] as $role => $name): ?>
            <div><dt><?= e($role) ?></dt><dd>
                <?php if ($name): ?><span class="task-side-person"><span class="avatar avatar-sm" aria-hidden="true"><?= e(mb_strtoupper(implode('', array_map(static fn (string $word): string => mb_substr($word, 0, 1), array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2))))) ?></span><?= e($name) ?></span>
                <?php else: ?><span class="muted"><?= $role === 'Assigned to' ? 'Unassigned pool' : '—' ?></span><?php endif; ?>
            </dd></div>
        <?php endforeach; ?>
        <div><dt>Priority</dt><dd><?php if ($task['priority'] === 'high'): ?><span class="chip chip-red">High</span><?php else: ?>Normal<?php endif; ?></dd></div>
        <?php $billingInvoice = \FirmFlow\BillingReads::taskInvoice($this->db, $firm['id'], $task['id']); ?>
        <div><dt>Billing</dt><dd>
            <span class="chip <?= e(['billed' => 'chip-emerald', 'free' => 'chip-purple'][$task['billing_state']] ?? ($task['status'] === 'completed' ? 'chip-amber' : 'chip-outline')) ?>"><?= e(['free' => 'Non-billable'][$task['billing_state']] ?? ucfirst($task['billing_state'])) ?></span>
            <?php if ($billingInvoice && \FirmFlow\Auth::isAdmin($actor)): ?>
                <a href="<?= e($http->url('/billing/invoices/'.$billingInvoice['id'])) ?>"><?= e($billingInvoice['invoice_number'] ?? 'Draft invoice') ?></a>
            <?php elseif ($billingInvoice): ?><small><?= e($billingInvoice['invoice_number'] ?? 'On a draft invoice') ?></small><?php endif; ?>
        </dd></div>
        <?php if ($task['start_date']): ?><div><dt>Start date</dt><dd><?= e(firmDate($task['start_date'], $firm)) ?></dd></div><?php endif; ?>
    </dl>
    <div class="task-summary-members">
        <h3>Members</h3>
        <div class="task-summary-chips">
            <?php if (!$task['members']): ?><span class="muted">None</span><?php endif; ?>
            <?php foreach ($task['members'] as $member): ?>
                <div class="task-summary-member"><?= e($member['name']) ?>
                    <?php if ($permissions['can_reassign']): ?>
                        <?php actionStart($action('remove_member'), hidden: ['user_id' => $member['user']], attributes: ['data-confirm' => 'Remove this task member?', 'class' => 'task-action task-inline-form']);
                        echo '<button type="submit" class="btn-icon is-danger" aria-label="'.e('Remove '.$member['name']).'" title="Remove member">';
                        icon('UserMinus');
                        echo '</button>';
                        actionEnd(); ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($permissions['can_reassign'] && $live && $addable): ?>
            <?php actionStart($action('add_member'), attributes: ['class' => 'task-action task-inline-form task-member-add']); ?>
            <select name="user_id" id="new-task-member" aria-label="Add member" required>
                <option value="">Add member…</option>
                <?php foreach ($addable as $userId => $name): ?><option value="<?= e($userId) ?>"><?= e($name) ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn-sm btn-primary task-member-add-button" aria-label="Add member" title="Add member"><?php icon('Plus'); ?></button>
            <?php actionEnd(); ?>
        <?php endif; ?>
    </div>
</aside>
</div>
<?php
if ($permissions['can_edit'] && $live) {
    $modal('task-edit-dialog', 'Edit task', static function () use ($action, $version, $task, $modalButtons): void {
        actionStart($action(), 'PATCH', $version, ['class' => 'settings-form task-action task-modal-form']);
        inputField('Title', 'title', $task['title'], ['id' => 'edit-task-title', 'maxlength' => 255, 'required' => true]);
        textField('Description', 'description', $task['description'], ['id' => 'edit-task-description', 'rows' => 3]);
        echo '<div class="task-modal-grid">';
        selectField('Priority', 'priority', ['normal' => 'Normal', 'high' => 'High'], $task['priority'], ['id' => 'edit-task-priority']);
        inputField('Due date', 'due_date', $task['due_date'], ['id' => 'edit-task-due', 'type' => 'date', 'required' => true]);
        inputField('Start date', 'start_date', $task['start_date'], ['id' => 'edit-task-start', 'type' => 'date', 'data-nullable' => true]);
        echo '</div>';
        $modalButtons('Save task');
        actionEnd();
    }, 'Pencil');
}
if ($moves) {
    $modal('task-hold-dialog', 'Put on hold', static function () use ($action, $version, $presets, $modalButtons): void {
        actionStart($action('change_status'), hidden: $version + ['status' => 'on_hold'], attributes: ['class' => 'settings-form task-action task-modal-form']);
        echo '<p class="muted task-modal-note">Pick a common reason or write your own. The reason is saved in the task history. Tasks on hold do not count as overdue.</p>';
        $presets(\FirmFlow\TaskStatus::HOLD_PRESETS, 'on_hold_reason');
        textField('Reason', 'on_hold_reason', null, ['id' => 'task-hold-reason', 'rows' => 3, 'required' => true, 'maxlength' => 2000]);
        $modalButtons('Put on hold');
        actionEnd();
    }, 'AlertTriangle');
}
if ($permissions['can_reassign'] && $live) {
    $modal('task-reassign-dialog', 'Re-assign', static function () use ($action, $version, $people, $modalButtons): void {
        actionStart($action('reassign'), hidden: $version, attributes: ['class' => 'settings-form task-action task-modal-form']);
        echo '<div class="task-modal-grid">';
        selectField('Role', 'field', ['assigned' => 'Assigned to', 'leader' => 'Leader', 'manager' => 'Manager'], attributes: ['id' => 'reassign-task-field']);
        selectField('New person', 'new_user_id', ['' => 'Unassigned'] + $people, attributes: ['id' => 'reassign-task-user', 'data-nullable' => true]);
        echo '</div>';
        textField('Reason', 'reason', null, ['id' => 'reassign-task-reason', 'rows' => 2, 'minlength' => 3, 'required' => true, 'placeholder' => 'Why is this changing? (saved in the history)']);
        $modalButtons('Re-assign');
        actionEnd();
    }, 'UserCog');
}
if ($canReopen) {
    $modal('task-reopen-dialog', 'Reopen task', static function () use ($action, $version, $modalButtons): void {
        actionStart($action('change_status'), hidden: $version + ['status' => 'in_process'], attributes: ['class' => 'settings-form task-action task-modal-form']);
        echo '<p class="muted task-modal-note">The task goes back to In process. The reason is saved in the task history.</p>';
        textField('Reason for reopening', 'reason', null, ['id' => 'task-reopen-reason', 'rows' => 3, 'minlength' => 3, 'required' => true, 'maxlength' => 2000]);
        $modalButtons('Reopen task');
        actionEnd();
    }, 'RotateCcw');
}
if ($permissions['can_delete'] && $live) {
    $modal('task-delete-dialog', 'Delete task', static function () use ($action, $version, $task, $http, $modalButtons): void {
        actionStart($action(), 'DELETE', $version, ['data-reload' => false, 'data-redirect' => $http->url('/tasks'), 'class' => 'settings-form task-action task-modal-form']);
        echo '<p class="ff-alert ff-alert-error">'.e($task['task_number']).' will be removed from every list. Admins can still find it with “Include deleted”.</p>';
        textField('Reason for deletion', 'reason', null, ['id' => 'delete-task-reason', 'rows' => 3, 'required' => true, 'maxlength' => 2000]);
        $modalButtons('Delete task', 'btn-danger');
        actionEnd();
    }, 'Trash2');
}
if ($task['issues'] && $permissions['can_work']) {
    $modal('task-resolve-dialog', 'Resolve issue', static function () use ($action, $presets, $modalButtons): void {
        actionStart($action('resolve_issue'), hidden: ['issue_id' => ''], attributes: ['class' => 'settings-form task-action task-modal-form']);
        echo '<p class="muted task-modal-note" data-modal-text="issue_label"></p>';
        $presets(\FirmFlow\TaskStatus::RESOLVE_PRESETS, 'note');
        textField('Resolution note', 'note', null, ['id' => 'task-resolve-note', 'rows' => 3, 'maxlength' => 2000, 'placeholder' => 'How was it resolved? (optional)']);
        $modalButtons('Resolve');
        actionEnd();
    }, 'CheckCircle2');
}
?>
