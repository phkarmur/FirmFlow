<?php
$taskCount = array_sum(array_map(static fn (array $group): int => count($group['tasks']), $groups));
?>
<section class="report-card bill-card" data-bill-selection>
    <div class="bill-toolbar">
        <nav class="bill-segment" aria-label="Billing state">
            <a href="<?= e($billingUrl('/unbilled')) ?>"<?= !$showFree ? ' aria-current="page"' : '' ?>>Unbilled</a>
            <a href="<?= e($billingUrl('/unbilled', ['show' => 'free'])) ?>"<?= $showFree ? ' aria-current="page"' : '' ?>>Non-billable</a>
        </nav>
        <span class="muted bill-toolbar-count"><?= e($taskCount) ?> task<?= $taskCount === 1 ? '' : 's' ?> · <?= e(count($groups)) ?> client<?= count($groups) === 1 ? '' : 's' ?></span>
        <div class="bill-toolbar-actions">
            <span class="bill-selected" data-bill-selected-count aria-live="polite">0 selected</span>
            <?php if (!$showFree): ?>
                <button type="button" class="btn-sm" data-bill-bulk="<?= e($billingApi('/tasks/billing_state')) ?>" data-bill-extra='{"billing_state":"free"}'
                    data-bill-confirm="Mark the selected tasks as non-billable? They leave the unbilled list." disabled><?php icon('Undo2'); ?> Mark non-billable</button>
                <button type="button" class="btn-sm btn-primary" data-bill-bulk="<?= e($billingApi('/invoices/bulk_draft')) ?>"
                    data-bill-after="<?= e($billingUrl('/invoices', ['status' => 'draft'])) ?>" disabled><?php icon('FileText'); ?> Create draft invoices</button>
            <?php else: ?>
                <button type="button" class="btn-sm btn-primary" data-bill-bulk="<?= e($billingApi('/tasks/billing_state')) ?>" data-bill-extra='{"billing_state":"unbilled"}' disabled><?php icon('Undo2'); ?> Move back to unbilled</button>
            <?php endif; ?>
        </div>
        <p class="bill-bulk-status" role="status" data-bill-status></p>
    </div>
    <?php if (!$groups): ?>
        <div class="empty-state"><?php icon($showFree ? 'Layers' : 'CheckCircle2'); ?>
            <strong><?= $showFree ? 'No non-billable tasks' : 'All caught up' ?></strong>
            <span><?= $showFree ? 'Tasks marked non-billable appear here.' : 'Every completed task is invoiced or marked non-billable.' ?></span></div>
    <?php endif; ?>
    <?php foreach ($groups as $group): ?>
        <?php $suggested = array_sum(array_column($group['tasks'], 'suggested')); $groupId = 'grp-'.$group['client_id']; ?>
        <div class="bill-group" data-bill-group>
            <div class="bill-group-head">
                <label class="check-row"><input type="checkbox" data-bill-group-toggle aria-label="<?= e('Select all tasks of '.$group['client_name']) ?>"></label>
                <div class="bill-group-title">
                    <a href="<?= e($billingUrl('/clients/'.$group['client_id'])) ?>"><strong><?= e($group['client_name']) ?></strong></a>
                    <span class="muted"><?= $group['gstin'] !== '' ? '<span class="chip chip-mono chip-outline">'.e($group['gstin']).'</span>' : 'Unregistered' ?>
                        · <?= e(count($group['tasks'])) ?> task<?= count($group['tasks']) === 1 ? '' : 's' ?>
                        <?php if (!$showFree && $suggested): ?> · last fees ≈ <?= e($inr($suggested)) ?><?php endif; ?></span>
                </div>
                <?php if (!$showFree): ?>
                    <a class="btn btn-sm" href="<?= e($billingUrl('/invoices/new', ['client' => $group['client_id'],
                        'tasks' => implode(',', array_column(array_filter($group['tasks'], static fn ($t) => !$t['draft_invoice_id']), 'id'))])) ?>"><?php icon('Plus'); ?> Invoice</a>
                <?php endif; ?>
            </div>
            <div class="table-scroll"><table class="bill-table">
                <thead><tr>
                    <th scope="col" class="bill-check"><span class="visually-hidden">Select</span></th>
                    <th scope="col">Task</th><th scope="col">Work</th><th scope="col">Service</th>
                    <th scope="col">Completed</th><th scope="col" class="num">Age</th><th scope="col" class="num">Last fee</th>
                </tr></thead>
                <tbody>
                    <?php foreach ($group['tasks'] as $task): ?>
                        <?php $age = $task['age_days']; $onDraft = !$showFree && $task['draft_invoice_id']; ?>
                        <tr>
                            <td class="bill-check"><input type="checkbox" value="<?= e($task['id']) ?>" data-bill-task
                                aria-label="<?= e('Select '.$task['task_number']) ?>"<?= $onDraft ? ' disabled' : '' ?>></td>
                            <td><a class="task-number" href="<?= e($http->url('/tasks/'.$task['id'])) ?>"><?= e($task['task_number']) ?></a></td>
                            <td><?= e($task['title']) ?>
                                <?php if ($task['period_label'] ?: $task['fy_label']): ?><small class="muted"> · <?= e($task['period_label'] ?: $task['fy_label']) ?></small><?php endif; ?>
                                <?php if ($onDraft): ?> <a class="chip chip-outline" href="<?= e($billingUrl('/invoices/'.$task['draft_invoice_id'])) ?>"><?php icon('Pencil'); ?>On a draft</a><?php endif; ?>
                                <?php if (!$showFree && !$task['is_billable_default']): ?> <span class="chip chip-purple" title="This task type is set as non-billable by default">Usually free</span><?php endif; ?>
                            </td>
                            <td class="muted"><?= e($task['service_name']) ?></td>
                            <td><?= e(firmDate($task['completed_at'], $firm)) ?></td>
                            <td class="num"><span class="chip <?= $age === null ? '' : ($age > 60 ? 'chip-rose' : ($age > 30 ? 'chip-amber' : 'chip-outline')) ?>"><?= $age === null ? '—' : e($age.' d') ?></span></td>
                            <td class="num"><?= $task['suggested'] ? e($inr($task['suggested'])) : '<span class="muted">—</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        </div>
    <?php endforeach; ?>
</section>
