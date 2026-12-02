<div class="page-heading batch-heading">
    <div><h1>Bulk &amp; recurring tasks</h1><p>Create the same task for many clients at once, by hand or on a schedule. Always preview before tasks are created.</p></div>
    <a class="batch-run-button" href="<?= e($http->url('/batches/new')) ?>" data-open-dialog="batch-editor" data-dialog-title="New batch"><?php icon('Plus'); ?> New batch</a>
</div>
<p class="batch-notice" role="status" data-batch-notice hidden></p>
<div class="batch-stack">
    <?php if (!$listing['results']): ?><div class="workspace-panel batch-empty">No batches yet. Example: “GSTR-3B for all GST clients, day 1 of every month, previous month”.</div><?php endif; ?>
    <?php foreach ($listing['results'] as $batch): ?>
        <?php
        $next=$batch['next_run_date'];
        $months=$batch['schedule']->months ?? [];
        $selection=$batch['client_selection'];
        $clients=$selection==='all' ? 'all active' : (str_starts_with($selection,'group:') ? 'group '.($groups[substr($selection,6)] ?? '') : 'selected list');
        $link=$http->url('/batches/'.$batch['id']);
        ?>
        <article class="workspace-panel batch-card" data-batch-card<?= !$batch['is_active'] ? ' data-batch-inactive' : '' ?>>
            <div class="page-heading">
                <div>
                    <h2><?php icon('Repeat'); ?> <?= e($batch['name']) ?></h2><p><?= e($batch['task_type_name'].' · clients: '.$clients) ?></p>
                    <p>Schedule:
                        <?php if (isset($batch['schedule']->day_of_month)): ?>
                            Day <?= e($batch['schedule']->day_of_month) ?>,
                            <?= e($months ? implode(', ',array_map(static fn ($month)=>gmdate('M',gmmktime(0,0,0,$month,1,2000)),$months)) : 'every month') ?>
                            · <?= ($batch['schedule']->period_offset ?? -1)===-1 ? 'previous' : 'current' ?> period
                        <?php else: ?>Manual only<?php endif; ?>
                        <?php if ($next): ?> · next run <?= e(firmDate($next,$firm)) ?><?php endif; ?>
                    </p>
                </div>
                <div class="batch-card-actions">
                    <a class="batch-secondary" href="<?= e($link.'?action=edit') ?>" data-open-dialog="batch-editor" data-dialog-title="Edit batch"><?php icon('Pencil'); ?> Edit</a>
                    <?php if ($batch['is_active']): ?><a class="batch-run-button" href="<?= e($link.'?action=run') ?>" data-open-dialog="batch-run" data-dialog-title="Run: <?= e($batch['name']) ?>"><?php icon('Play'); ?> Run</a>
                    <?php else: ?><button type="button" disabled>Run</button><?php endif; ?>
                </div>
            </div>
            <?php if ($batch['last_runs']): ?><div class="batch-history">
                <?php foreach ($batch['last_runs'] as $run): ?>
                    <a class="batch-secondary" href="<?= e($link.'/runs/'.$run['id']) ?>" data-open-dialog="batch-history" data-dialog-title="<?= e($batch['name'].' · '.$run['period_label']) ?>">
                        <?= e($run['period_label']) ?>: <strong><?= e($run['created_count']) ?></strong> created, <?= e($run['skipped_count']) ?> skipped
                        <?php if ($run['error_count']): ?>, <?= e($run['error_count']) ?> errors<?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
<?php if ($listing['total_pages']>1): ?>
<nav class="pagination" aria-label="Pages">
    <?php if ($listing['previous']): ?><a href="<?= e($listing['previous']) ?>">Previous</a><?php endif; ?>
    <span>Page <?= e($listing['current_page']) ?> of <?= e($listing['total_pages']) ?></span>
    <?php if ($listing['next']): ?><a href="<?= e($listing['next']) ?>">Next</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php workbenchDialog('batch-editor','New batch','workbench-wide'); workbenchDialog('batch-run','Run batch','workbench-wide'); workbenchDialog('batch-history','Run history','workbench-wide'); ?>
