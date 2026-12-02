<div class="page-heading catalog-type-head">
    <div>
        <p class="muted catalog-type-path"><?= e($type['category_name'].' → '.$type['service_name']) ?></p>
        <h2><?= e($type['name']) ?></h2>
    </div>
    <?php if ($canManage): ?>
        <span class="catalog-row-icons">
            <a class="btn btn-sm" href="<?= e($http->url('/services/task-types/'.$type['id'].'/edit')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Edit task type"><?php icon('Pencil'); ?> Edit task type</a>
            <form class="catalog-row-delete" action="<?= e($http->url('/api/v1/services/task-types/'.$type['id'].'?include_inactive=true')) ?>" method="post"
                data-api-form data-method="DELETE" data-redirect="<?= e($http->url('/services')) ?>" data-confirm="Delete task type &quot;<?= e($type['name']) ?>&quot;?">
                <button type="submit" class="btn-sm btn-danger-text" aria-label="Delete task type <?= e($type['name']) ?>" title="Delete task type"><?php icon('Trash2'); ?></button>
                <span role="status" class="catalog-row-status" data-form-status></span>
            </form>
        </span>
    <?php endif; ?>
</div>
<dl class="detail-list catalog-type-facts">
    <div><dt>Code</dt><dd><?= $type['code'] ? '<span class="chip chip-mono">'.e($type['code']).'</span>' : '—' ?></dd></div>
    <div><dt>Recurrence</dt><dd><?= e(str_replace('_', ' ', ucfirst($type['recurrence']))) ?></dd></div>
    <div><dt>Period</dt><dd><?= e(ucfirst($type['period_kind'])) ?></dd></div>
</dl>
<?php if ($canManage): ?>
    <section class="catalog-type-rules">
        <?php $section = \FirmFlow\CatalogSection::TaskTypes; $record = $type; $inline = true; require __DIR__.'/catalog-form.php'; ?>
    </section>
<?php endif; ?>
<?php foreach ([
    'milestones' => ['Milestones', '— the stages, in order', 'milestones', $type['milestones'], 'No milestones.'],
    'todos' => ['Checklist', '— copied into each new task', 'todo-templates', $type['todo_templates'], 'No checklist items.'],
] as $action => [$heading, $note, $childSection, $items, $none]): ?>
    <?php $reorder = $http->url('/api/v1/services/task-types/'.$type['id'].'/reorder_'.$action); ?>
    <section class="catalog-steps">
        <div class="catalog-steps-head">
            <h3><?= e($heading) ?> <span class="muted"><?= e($note) ?></span></h3>
            <?php if ($canManage): ?>
                <a class="btn btn-sm" href="<?= e($http->url('/services/'.$childSection.'/new?parent='.$type['id'])) ?>" data-open-dialog="catalog-editor"
                    data-dialog-title="Add <?= $action === 'milestones' ? 'milestone' : 'checklist item' ?>"><?php icon('Plus'); ?> Add</a>
            <?php endif; ?>
        </div>
        <ol class="catalog-step-list">
            <?php if (!$items): ?><li class="catalog-step-empty muted"><?= e($none) ?></li><?php endif; ?>
            <?php foreach ($items as $position => $item): ?>
                <?php $caption = $item['name'] ?? $item['text']; ?>
                <li class="catalog-step">
                    <span class="catalog-step-text">
                        <?php if ($action === 'milestones'): ?><span class="catalog-step-number"><?= e($position + 1) ?>.</span><?php endif; ?>
                        <?= e($caption) ?>
                        <?php if (!empty($item['is_terminal'])): ?><span class="chip chip-emerald">Completes task</span><?php endif; ?>
                        <?php if (!empty($item['is_mandatory'])): ?><span class="chip chip-rose">Mandatory</span><?php endif; ?>
                        <?php if (!empty($item['can_be_completed_by'])): ?><span class="catalog-step-note">by <?= e(implode(', ', $item['can_be_completed_by'])) ?></span><?php endif; ?>
                        <?php if (!empty($item['auto_resolve_issue_labels'])): ?><span class="catalog-step-note">resolves: <?= e(implode(', ', $item['auto_resolve_issue_labels'])) ?></span><?php endif; ?>
                    </span>
                    <?php if ($canManage): ?>
                        <span class="catalog-row-icons">
                            <?php foreach ([-1 => ['Move up', 'ArrowUp'], 1 => ['Move down', 'ArrowDown']] as $direction => [$move, $arrow]): ?>
                                <?php
                                $destination = $position + $direction;
                                if (!isset($items[$destination])) {
                                    echo '<button type="button" class="btn-icon" disabled aria-hidden="true" tabindex="-1">';
                                    icon($arrow);
                                    echo '</button>';
                                    continue;
                                }
                                $order = array_column($items, 'id');
                                [$order[$position], $order[$destination]] = [$order[$destination], $order[$position]];
                                ?>
                                <form class="catalog-row-action" action="<?= e($reorder) ?>" method="post" data-api-form data-reload>
                                    <?php foreach ($order as $id): ?><input type="hidden" name="ids" value="<?= e($id) ?>" data-array><?php endforeach; ?>
                                    <button type="submit" class="btn-icon" aria-label="<?= e($move.' '.$caption) ?>" title="<?= e($move) ?>"><?php icon($arrow); ?></button>
                                    <span role="status" class="catalog-row-status" data-form-status></span>
                                </form>
                            <?php endforeach; ?>
                            <a class="btn btn-icon" href="<?= e($http->url('/services/'.$childSection.'/'.$item['id'].'/edit')) ?>" data-open-dialog="catalog-editor"
                                aria-label="Edit <?= e($caption) ?>" title="Edit"><?php icon('Pencil'); ?></a>
                            <form class="catalog-row-delete" action="<?= e($http->url('/api/v1/services/'.$childSection.'/'.$item['id'])) ?>" method="post"
                                data-api-form data-method="DELETE" data-reload data-confirm="Delete <?= e($action === 'milestones' ? 'milestone "'.$caption.'"' : 'this checklist item') ?>?">
                                <button type="submit" class="btn-icon is-danger" aria-label="Delete <?= e($caption) ?>" title="Delete"><?php icon('Trash2'); ?></button>
                                <span role="status" class="catalog-row-status" data-form-status></span>
                            </form>
                        </span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if ($canManage && count($items) > 1): ?>
            <details class="catalog-order"><summary>Change order</summary>
                <form class="settings-form" action="<?= e($reorder) ?>" method="post" data-api-form data-reload>
                    <?php foreach ($items as $index => $item): ?>
                        <label><?= e($item['name'] ?? $item['text']) ?>
                            <input type="number" data-order-id="<?= e($item['id']) ?>" value="<?= e($index+1) ?>" min="1" max="<?= e(count($items)) ?>" required>
                        </label>
                    <?php endforeach; ?>
                    <?php actionEnd('Save order'); ?>
            </details>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
