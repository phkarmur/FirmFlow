<?php
use FirmFlow\DocumentRegister;

$monthLabel = $today->format('F');
$tiles = [
    ['inward_month', 'Inward in '.$monthLabel, 'ArrowDownToLine', ['direction' => 'inward', 'from' => $summary['month_from'], 'to' => $summary['month_to']]],
    ['outward_month', 'Outward in '.$monthLabel, 'ArrowUpFromLine', ['direction' => 'outward', 'from' => $summary['month_from'], 'to' => $summary['month_to']]],
    ['pending', 'Originals pending return', 'Undo2', ['return' => 'pending']],
    ['overdue', 'Overdue returns', 'AlertTriangle', ['return' => 'overdue']],
];
$filtered = (bool) array_filter($filters);
$mode = DocumentRegister::MODES;
$typeChip = ['original' => 'chip-purple', 'copy' => 'chip-outline', 'soft_copy' => 'chip-sky'];
$day = $today->format('Y-m-d');
?>
<div class="register-strip register-strip-4" role="list" aria-label="Document register summary">
    <?php foreach ($tiles as [$key, $label, $glyph, $set]): ?>
        <?php $active = array_intersect_assoc($set, $filters) === $set; ?>
        <a role="listitem" class="register-tile" data-tone="<?= e($key) ?>" href="<?= e($tabUrl.$query($active ? [] : $set)) ?>"<?= $active ? ' aria-current="true"' : '' ?>
            title="<?= e($active ? 'Clear this filter' : 'Show '.strtolower($label)) ?>">
            <span class="register-tile-icon"><?php icon($glyph); ?></span>
            <span class="register-tile-text"><strong><?= e($summary[$key]) ?></strong><span><?= e($label) ?></span></span>
        </a>
    <?php endforeach; ?>
</div>

<form class="workspace-panel register-filter" method="get" action="<?= e($tabUrl) ?>" data-register-filter>
    <label class="client-search register-search">
        <span class="visually-hidden">Search documents</span>
        <?php icon('Search'); ?>
        <input name="search" type="search" placeholder="Search description, reference, client or task" autocomplete="off" value="<?= e($filters['search']) ?>">
    </label>
    <?php if ($filters['task'] !== ''): ?><input type="hidden" name="task" value="<?= e($filters['task']) ?>"><?php endif; ?>
    <label>Client
        <select name="client" class="register-client-filter">
            <option value="">All clients</option>
            <?php foreach ($clientOptions as $option): ?><option value="<?= e($option['id']) ?>"<?= $filters['client'] === $option['id'] ? ' selected' : '' ?>><?= e($option['name']) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Direction
        <select name="direction">
            <option value="">Both</option>
            <?php foreach (DocumentRegister::DIRECTIONS as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['direction'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Type
        <select name="type">
            <option value="">All types</option>
            <?php foreach (DocumentRegister::TYPES as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['type'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>Return
        <select name="return">
            <option value="">Any</option>
            <?php foreach (DocumentRegister::RETURNS as $value => $label): ?><option value="<?= e($value) ?>"<?= $filters['return'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select>
    </label>
    <label>From <input type="date" name="from" value="<?= e($filters['from']) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($filters['to']) ?>"></label>
    <span class="register-count"><?= e($total) ?> <?= $total === 1 ? 'entry' : 'entries' ?></span>
    <?php if ($filtered): ?><a class="btn btn-ghost register-clear" href="<?= e($tabUrl) ?>">Clear</a><?php endif; ?>
    <noscript><button type="submit" class="btn-secondary">Apply</button></noscript>
</form>
<?php if (!empty($filterTask)): ?>
    <p class="register-scope"><?php icon('ClipboardList'); ?> Showing documents linked to task
        <a href="<?= e($http->url('/tasks/'.$filterTask['id'])) ?>"><strong><?= e($filterTask['task_number']) ?></strong></a> · <?= e($filterTask['title']) ?>
        <a href="<?= e($tabUrl.$query(array_diff_key($filters, ['task' => 1]))) ?>">Show all</a></p>
<?php endif; ?>

<?php if (!$rows): ?>
    <section class="workspace-panel empty-state register-empty">
        <?php icon('Inbox'); ?>
        <?php if ($filtered): ?>
            <strong>No documents match these filters</strong>
            <span>Try a wider date range or clear the filters.</span>
        <?php else: ?>
            <strong>The register is empty</strong>
            <span>Record documents received from clients or sent out, and track originals until they go back.</span>
            <a class="action-link" href="<?= e($http->url('/registers/documents/new')) ?>" data-open-dialog="register-dialog" data-dialog-title="Record document"><?php icon('Plus'); ?> Record document</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <div class="workspace-panel register-table table-scroll">
        <table>
            <thead><tr>
                <th scope="col">Date</th><th scope="col">Direction / mode</th><th scope="col">Client / task</th><th scope="col">Document</th>
                <th scope="col" class="num">Qty</th><th scope="col">Staff</th><th scope="col">Return</th>
                <th scope="col" class="register-actions-head"><span class="visually-hidden">Actions</span></th>
            </tr></thead>
            <tbody>
            <?php foreach ($rows as $doc):
                $url = $http->url('/registers/documents/'.$doc['id']);
                $inward = $doc['direction'] === 'inward';
                $pending = $doc['is_returnable'] && !$doc['returned_on'];
                $overdue = $pending && $doc['expected_return_date'] && $doc['expected_return_date'] < $day; ?>
                <tr>
                    <td class="register-date" data-label="Date"><?= e(firmDate($doc['doc_date'], $firm)) ?></td>
                    <td class="register-direction" data-label="Direction"><span class="chip <?= $inward ? 'chip-blue' : 'chip-indigo' ?>"><?php icon($inward ? 'ArrowDownToLine' : 'ArrowUpFromLine'); ?> <?= e(DocumentRegister::DIRECTIONS[$doc['direction']]) ?></span>
                        <small><?= e($mode[$doc['mode']] ?? $doc['mode']) ?></small><?php if ($doc['reference']): ?><small class="register-mono" title="Courier / reference number"><?= e($doc['reference']) ?></small><?php endif; ?></td>
                    <td class="register-primary" data-label="Client">
                        <a href="<?= e($tabUrl.$query(['client' => $doc['client_id']])) ?>" title="Entries for <?= e($doc['client_name']) ?>"><?= e($doc['client_name']) ?></a>
                        <?php if ($doc['task_number']): ?><small><a class="register-task-link" href="<?= e($http->url('/tasks/'.$doc['task_id'])) ?>"><?= e($doc['task_number']) ?></a></small><?php endif; ?>
                    </td>
                    <td class="register-doc" data-label="Document">
                        <span><?= e($doc['description']) ?></span>
                        <small><span class="chip <?= e($typeChip[$doc['doc_type']] ?? 'chip-outline') ?>"><?= e(DocumentRegister::TYPES[$doc['doc_type']] ?? $doc['doc_type']) ?></span>
                            <?php if ($doc['notes']): ?><span class="register-note" title="<?= e($doc['notes']) ?>"><?= e(mb_strimwidth($doc['notes'], 0, 60, '…')) ?></span><?php endif; ?></small>
                    </td>
                    <td class="num" data-label="Qty"><?= e($doc['quantity']) ?></td>
                    <td class="register-staff" data-label="Staff"><?= e($doc['staff_name'] ?: '—') ?></td>
                    <td class="register-return" data-label="Return">
                        <?php if ($doc['returned_on']): ?>
                            <span class="chip chip-emerald"><?php icon('CheckCircle2'); ?> Returned</span>
                            <small><?= e(firmDate($doc['returned_on'], $firm)) ?><?= $doc['returned_via'] ? ' · '.e($mode[$doc['returned_via']] ?? $doc['returned_via']) : '' ?></small>
                        <?php elseif ($overdue): ?>
                            <span class="chip chip-red"><?php icon('AlertTriangle'); ?> Overdue</span>
                            <small>Due <?= e(firmDate($doc['expected_return_date'], $firm)) ?></small>
                            <a class="btn btn-sm register-return-button" href="<?= e($url.'/return') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Mark returned"><?php icon('Undo2'); ?> Mark returned</a>
                        <?php elseif ($pending): ?>
                            <span class="chip chip-amber"><?php icon('Undo2'); ?> Pending</span>
                            <small><?= $doc['expected_return_date'] ? 'Due '.e(firmDate($doc['expected_return_date'], $firm)) : 'No date set' ?></small>
                            <a class="btn btn-sm register-return-button" href="<?= e($url.'/return') ?>" data-open-dialog="register-dialog-sm" data-dialog-title="Mark returned"><?php icon('Undo2'); ?> Mark returned</a>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="register-row-actions" data-label="">
                        <a class="btn btn-icon" href="<?= e($url.'/edit') ?>" data-open-dialog="register-dialog" data-dialog-title="Edit document entry" title="Edit" aria-label="Edit entry: <?= e($doc['description']) ?>"><?php icon('Pencil'); ?></a>
                        <?php if ($isAdmin): ?>
                            <form class="register-inline-form" method="post" action="<?= e($http->url('/api/v1/registers/documents/'.$doc['id'])) ?>" data-api-form data-method="DELETE" data-reload
                                data-confirm="Delete this register entry (<?= e($doc['description']) ?>)? This cannot be undone.">
                                <button type="submit" class="btn-icon is-danger" title="Delete" aria-label="Delete entry: <?= e($doc['description']) ?>"><?php icon('Trash2'); ?></button>
                                <span role="status" class="register-inline-status" data-form-status></span>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="directory-footer">
            <span>Showing <?= e($offset + 1) ?>–<?= e($offset + count($rows)) ?> of <?= e($total) ?>, newest first</span>
            <span>Export includes every entry matching the filters</span>
        </div>
    </div>
<?php endif; ?>
