<div data-directory-total="<?= e($total) ?>">
    <?php if (!$rows): ?>
        <section class="directory-empty workspace-panel empty-state">
            <?php icon('Building2'); ?>
            <strong>No matching clients found</strong>
            <span>Try adjusting your search query or entity filter.</span>
        </section>
    <?php else: ?>
        <div class="directory-table workspace-panel table-scroll">
            <table>
                <thead><tr>
                    <th scope="col">Client Legal Name</th><th scope="col">Entity Type</th><th scope="col">PAN (Masked)</th>
                    <th scope="col">GSTIN</th><th scope="col">Contact</th><th scope="col">State</th>
                    <?php if ($canManage): ?><th scope="col" class="directory-actions-head">Actions</th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $client): $url = $http->url('/clients/'.$client['id']); ?>
                    <tr>
                        <td class="client-name-cell">
                            <a href="<?= e($url) ?>" data-open-dialog="client-details" data-dialog-title="<?= e($client['name']) ?>"><?= e($client['name']) ?></a>
                            <?php if (!$client['is_active']): ?><span class="client-flag">Inactive</span><?php endif; ?>
                            <?php if ($client['is_blocked_for_new_tasks']): ?><span class="client-flag client-flag-amber">Blocked</span><?php endif; ?>
                        </td>
                        <td><span class="client-type-tag"><?= e(ucfirst($client['client_type'])) ?></span></td>
                        <td><?php if ($client['pan_masked']): ?><span class="client-pan"><?= e($client['pan_masked']) ?></span><?php else: ?><i class="muted">Not provided</i><?php endif; ?></td>
                        <td><?php if ($client['gstin']): ?><span class="client-gstin"><?= e($client['gstin']) ?></span><?php else: ?>-<?php endif; ?></td>
                        <td class="client-contact-cell"><span><?= e($client['email'] ?: '-') ?></span><small><?= e($client['phone']) ?></small></td>
                        <td class="client-state-cell"><?= e($client['state_code'] ?: '-') ?></td>
                        <?php if ($canManage): ?>
                            <td class="directory-row-actions">
                                <?php if ($client['pan_masked']): ?><a class="client-reveal-pill" href="<?= e($url.'/reveal') ?>" data-open-dialog="client-reveal" title="Reveal full PAN with audit logging"><?php icon('Eye'); ?> Reveal PAN</a><?php endif; ?>
                                <a class="btn btn-icon is-danger" href="<?= e($url.'/delete') ?>" data-open-dialog="client-delete" title="Delete client" aria-label="Delete <?= e($client['name']) ?>"><?php icon('Trash2'); ?></a>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <div class="directory-footer">
                <span>Showing <?= e($offset + 1) ?>–<?= e($offset + count($rows)) ?> of <?= e($total) ?> clients</span>
                <span data-directory-pagination>
                    <?php if ($lastPage > 1): ?>
                        <?php $pageUrl = static fn (int $number) => $http->url('/clients?'.http_build_query(array_replace($params, ['page' => $number]))); ?>
                        <nav class="pagination" aria-label="Client pages">
                            <?php if ($page > 1): ?><a href="<?= e($pageUrl($page - 1)) ?>">Previous</a><?php endif; ?>
                            <span>Page <?= e($page) ?> of <?= e($lastPage) ?></span>
                            <?php if ($page < $lastPage): ?><a href="<?= e($pageUrl($page + 1)) ?>">Next</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </span>
                <span>All PANs are AES-256 encrypted at rest</span>
            </div>
        </div>
    <?php endif; ?>
</div>
