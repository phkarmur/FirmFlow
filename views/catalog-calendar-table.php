<div class="workspace-panel table-scroll calendar-table">
    <table>
        <thead><tr>
            <?php foreach (['On','Code','Title','Due','Warn','Next due'] as $heading): ?><th scope="col"<?= $heading === 'Warn' ? ' class="num"' : '' ?>><?= e($heading) ?></th><?php endforeach; ?>
            <?php if ($canManage): ?><th scope="col">Actions</th><?php endif; ?>
        </tr></thead>
        <tbody>
            <?php if (!$events): ?><tr><td colspan="<?= $canManage ? 7 : 6 ?>">No calendar events available.</td></tr><?php endif; ?>
            <?php foreach ($events as $event): ?>
                <?php $endpoint = $http->url('/api/v1/services/compliance-calendar/'.$event['id']); ?>
                <tr class="calendar-event-row" data-calendar-active="<?= $event['is_active'] ? '1' : '0' ?>">
                    <td><input type="checkbox" role="switch"<?= htmlAttributes(['aria-label' => 'Show '.$event['title'].' on dashboard',
                        'checked' => $event['is_active'], 'disabled' => !$canManage, 'data-calendar-toggle' => $canManage ? $endpoint : null]) ?>></td>
                    <td class="calendar-code"><span class="chip chip-mono chip-emerald"><?= e($event['code']) ?></span></td>
                    <td><?= e($event['title']) ?> <?php if ($event['scope']): ?><small>· <?= e($event['scope']) ?></small><?php endif; ?><p role="status" data-calendar-status></p></td>
                    <td class="calendar-nowrap"><?= e($event['due_text']) ?></td><td class="num"><?= e($event['warn_days']) ?>d</td><td class="calendar-nowrap"><?= e(firmDate($event['next_due_date'], $firm)) ?></td>
                    <?php if ($canManage): ?>
                        <td><div class="workbench-actions">
                            <a class="btn btn-icon" href="<?= e($http->url('/services/compliance-calendar/'.$event['id'].'/edit')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Edit calendar event" aria-label="Edit <?= e($event['title']) ?>" title="Edit"><?php icon('Pencil') ?></a>
                            <?php actionStart($endpoint, 'DELETE', attributes: ['data-confirm' => 'Delete this calendar event?', 'class' => 'calendar-delete']); ?>
                            <button type="submit" class="btn-icon is-danger" aria-label="Delete <?= e($event['title']) ?>" title="Delete"><?php icon('Trash2') ?></button>
                            <?php actionEnd(); ?>
                        </div></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
