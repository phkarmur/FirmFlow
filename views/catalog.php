<?php
// Icon-only delete for a catalogue row; the API refuses records that are still in use and the error shows inline.
$catalogDelete = static function (string $url, string $what): void { ?>
    <form class="catalog-row-delete" action="<?= e($url) ?>" method="post" data-api-form data-method="DELETE" data-reload data-confirm="Delete <?= e($what) ?>?">
        <button type="submit" class="btn-icon is-danger" aria-label="Delete <?= e($what) ?>" title="Delete"><?php icon('Trash2'); ?></button>
        <span role="status" class="catalog-row-status" data-form-status></span>
    </form>
<?php };
?>
<div class="page-heading workbench-heading">
    <div>
        <h1>Service catalogue</h1>
        <p class="muted">The kinds of work the firm does, with the rules each new task gets. Changes apply to new tasks only.</p>
    </div>
    <div class="workbench-actions">
        <a class="secondary-link" href="<?= e($http->url('/services/calendar')) ?>"><?php icon('Calendar'); ?> Compliance calendar</a>
        <?php if ($canManage): ?>
            <a class="action-link" href="<?= e($http->url('/services/categories/new?position='.$paging['count'])) ?>" data-open-dialog="catalog-editor" data-dialog-title="Add category"><?php icon('Plus'); ?> Category</a>
        <?php endif; ?>
    </div>
</div>
<div data-catalog-tabs data-tab-history>
    <nav class="task-tab-list" aria-label="Service catalogue">
        <a href="#catalog-panel-tree" data-catalog-tab="tree"><?php icon('FolderTree'); ?> Service tree</a>
        <a href="#catalog-panel-labels" data-catalog-tab="labels"><?php icon('Tag'); ?> Issue labels</a>
    </nav>
    <?php if (!$canManage): ?><p class="ff-alert ff-alert-warn">You can view the catalogue. Only admins can change it.</p><?php endif; ?>
    <div id="catalog-panel-tree" class="catalog-workspace" data-catalog-panel="tree">
        <nav class="workspace-panel catalog-tree" aria-label="Service tree">
            <?php if (!$categories): ?><p>No categories yet.</p><?php endif; ?>
            <?php foreach ($categories as $category): ?>
                <div class="catalog-category-heading">
                    <strong<?= htmlAttributes(['class' => $category['is_active'] ? null : 'catalog-inactive']) ?>><?= e($category['name']) ?></strong>
                    <?php if ($canManage): ?>
                        <span class="catalog-row-icons">
                            <a class="btn btn-icon" href="<?= e($http->url('/services/services/new?'.http_build_query(['parent' => $category['id'], 'position' => count($category['services'])]))) ?>" aria-label="Add service to <?= e($category['name']) ?>" title="Add service" data-open-dialog="catalog-editor" data-dialog-title="Add service"><?php icon('Plus'); ?></a>
                            <a class="btn btn-icon" href="<?= e($http->url('/services/categories/'.$category['id'].'/edit')) ?>" aria-label="Edit <?= e($category['name']) ?>" title="Edit category" data-open-dialog="catalog-editor" data-dialog-title="Edit category"><?php icon('Pencil'); ?></a>
                            <?php $catalogDelete($http->url('/api/v1/services/categories/'.$category['id'].'?include_inactive=true'), 'category "'.$category['name'].'"'); ?>
                        </span>
                    <?php endif; ?>
                </div>
                <?php foreach ($category['services'] as $service): ?>
                    <div class="catalog-service">
                        <div class="catalog-service-heading">
                            <strong<?= htmlAttributes(['class' => $service['is_active'] ? null : 'catalog-inactive']) ?>><?= e($service['name']) ?></strong>
                            <?php if ($canManage): ?>
                                <span class="catalog-row-icons">
                                    <a class="btn btn-icon" href="<?= e($http->url('/services/task-types/new?parent='.$service['id'])) ?>" aria-label="Add task type to <?= e($service['name']) ?>" title="Add task type" data-open-dialog="catalog-editor" data-dialog-title="Add task type"><?php icon('Plus'); ?></a>
                                    <a class="btn btn-icon" href="<?= e($http->url('/services/services/'.$service['id'].'/edit')) ?>" aria-label="Edit <?= e($service['name']) ?>" title="Edit service" data-open-dialog="catalog-editor" data-dialog-title="Edit service"><?php icon('Pencil'); ?></a>
                                    <?php $catalogDelete($http->url('/api/v1/services/services/'.$service['id'].'?include_inactive=true'), 'service "'.$service['name'].'"'); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <?php foreach ($service['task_types'] as $item): ?>
                            <a class="catalog-type<?= $item['is_active'] ? '' : ' catalog-inactive' ?>"
                                href="<?= e($http->url('/services?'.http_build_query(['task_type' => $item['id'], 'page' => $paging['current_page']]))) ?>"
                                <?= ($type['id'] ?? null) === $item['id'] ? 'aria-current="true"' : '' ?>>
                                <span><?= e($item['name']) ?></span><code><?= e($item['code']) ?></code>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <?php if ($paging['total_pages'] > 1): ?>
                <nav class="pagination" aria-label="Service pages">
                    <?php if ($paging['previous']): ?><a href="<?= e($paging['previous']) ?>">Previous</a><?php endif; ?>
                    <span>Page <?= e($paging['current_page']) ?> of <?= e($paging['total_pages']) ?></span>
                    <?php if ($paging['next']): ?><a href="<?= e($paging['next']) ?>">Next</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </nav>
        <section class="workspace-panel catalog-selection">
            <?php if ($type): require __DIR__.'/catalog-type-panel.php'; else: ?><p class="muted">Select a task type on the left to see or change its rules.</p><?php endif; ?>
        </section>
    </div>
    <section id="catalog-panel-labels" data-catalog-panel="labels">
        <div class="workspace-panel">
            <div class="page-heading catalog-labels-intro">
                <span>Reasons a task is stuck. “Waiting on client” labels feed the client-side counts.</span>
                <?php if ($canManage): ?><a class="action-link" href="<?= e($http->url('/services/issue-labels/new')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Add issue label"><?php icon('Plus'); ?> Label</a><?php endif; ?>
            </div>
            <div class="table-scroll"><table>
            <caption class="visually-hidden">Issue labels</caption>
            <thead><tr><th>Label</th><th>Waiting on client</th><th>Blocks completion</th><th>Active</th><?php if ($canManage): ?><th><span class="visually-hidden">Actions</span></th><?php endif; ?></tr></thead>
            <tbody>
                <?php foreach ($labels as $label): if (!$label['is_active'] && !$canManage) continue; ?>
                    <tr<?= $label['is_active'] ? '' : ' class="catalog-label-inactive"' ?>><td class="catalog-label-name"><?= e($label['name']) ?></td>
                        <td><?= $label['is_client_side'] ? 'Yes' : 'No' ?></td><td><?= $label['blocks_completion'] ? 'Yes' : 'No' ?></td><td><?= $label['is_active'] ? 'Yes' : 'No' ?></td>
                        <?php if ($canManage): ?><td class="catalog-label-actions"><a class="btn btn-sm" href="<?= e($http->url('/services/issue-labels/'.$label['id'].'/edit')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Edit issue label"><?php icon('Pencil'); ?> Edit</a></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        </div>
    </section>
</div>
<?php if ($canManage) workbenchDialog('catalog-editor', 'Edit catalogue', 'workbench-wide'); ?>
