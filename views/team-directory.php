<div class="team-directory">
    <div class="workspace-panel table-scroll">
        <table>
            <thead><tr><?php foreach (['Member Name','System Role','Designation','Primary Branch','Status','Can create tasks','Actions'] as $heading): ?>
                <th scope="col"<?= $heading === 'Actions' ? ' class="team-actions-head"' : '' ?>><?= e($heading) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
                <?php if (!$directory['results']): ?><tr><td colspan="7"><div class="empty-state"><?php icon('Users'); ?><strong>No team members match your search.</strong></div></td></tr><?php endif; ?>
                <?php foreach ($directory['results'] as $member): ?>
                    <?php
                    $mine = $actor['id'] === $member['id'];
                    $edit = $http->url('/team/'.$member['id'].'/edit');
                    $parts = array_slice(preg_split('/\s+/', trim($member['full_name']), -1, PREG_SPLIT_NO_EMPTY),0,2);
                    $initials = implode('',array_map(static fn ($part) => mb_strtoupper(mb_substr($part,0,1)), $parts));
                    $primary = array_find($member['branches'], static fn ($item)=>$item['is_default']) ?? $member['branches'][0] ?? null;
                    ?>
                    <tr>
                        <td><div class="team-person"><span aria-hidden="true"><?= e($initials ?: 'U') ?></span>
                            <div><strong><?= e($member['full_name']) ?></strong> <?php if ($mine): ?><span class="team-you">You</span><?php endif; ?><small><?= e($member['email']) ?></small></div>
                        </div></td>
                        <td><?php $roleChip = match ($member['system_role']) { 'superadmin' => 'chip chip-purple', 'admin' => 'chip chip-blue', default => 'chip' }; ?>
                            <span class="<?= $roleChip ?> team-role-chip"><?php if (\FirmFlow\Auth::isSuperadmin($member)) icon('Shield'); ?><?= e(\FirmFlow\Team::LABELS[$member['system_role']]) ?></span></td>
                        <td class="team-designation"><?= $member['designation'] ? e($member['designation']) : '<i class="muted">Not set</i>' ?></td><td class="team-branch"><?= e($primary['name'] ?? 'Head Office') ?></td>
                        <td><span class="team-status<?= $member['is_active'] ? '' : ' is-off' ?>"><span aria-hidden="true"></span><?= $member['is_active'] ? 'Active' : 'Deactivated' ?></span></td>
                        <td>
                            <?php if (\FirmFlow\Auth::isAdmin($member)): ?><span class="muted">Always (admin)</span>
                            <?php else: ?>
                                <form class="team-permission" method="post" action="<?= e($http->url('/api/v1/accounts/users/'.$member['id'])) ?>" data-team-permission>
                                    <select name="can_create_tasks" data-nullable aria-label="Can <?= e($member['full_name']) ?> create tasks">
                                        <option value="" <?= $member['can_create_tasks'] === null ? 'selected' : '' ?>>Firm default (<?= $firm['staff_can_create_task'] ? 'allowed' : 'blocked' ?>)</option>
                                        <option value="1" <?= $member['can_create_tasks'] === true ? 'selected' : '' ?>>Allow</option>
                                        <option value="0" <?= $member['can_create_tasks'] === false ? 'selected' : '' ?>>Block</option>
                                    </select>
                                    <small data-team-effective>Now: <?= $member['effective_can_create_tasks'] ? 'can create' : 'cannot create' ?></small>
                                    <p role="status" data-form-status></p>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td class="team-actions-cell"><div class="team-actions">
                            <?php if (\FirmFlow\Team::manage($actor,$member)): ?>
                                <a class="btn btn-sm" href="<?= e($edit) ?>" data-open-dialog="team-action" data-dialog-title="Edit <?= e($member['full_name']) ?>">Edit</a>
                                <?php if ($member['is_active']): ?>
                                    <a class="btn btn-sm" href="<?= e($edit.'?action=move') ?>" data-open-dialog="team-action" data-dialog-title="Move open tasks of <?= e($member['full_name']) ?>">Move tasks</a>
                                    <?php if (!$mine): ?><a class="btn btn-sm" href="<?= e($edit.'?action=password') ?>" data-open-dialog="team-action" data-dialog-title="Reset password: <?= e($member['full_name']) ?>" title="Make a temporary password for this person">Reset password</a><?php endif; ?>
                                <?php endif; ?>
                                <?php if (!$mine): $state=$member['is_active'] ? 'Deactivate' : 'Reactivate'; ?>
                                    <a class="btn btn-sm <?= $member['is_active'] ? 'btn-danger-text' : 'team-reactivate' ?>" href="<?= e($edit.'?action='.strtolower($state)) ?>" data-open-dialog="team-action"
                                        data-dialog-title="<?= e($state.' '.$member['full_name']) ?>"><?= e($state) ?></a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="team-footer">Showing <?= e(count($directory['results'])) ?> of <?= e($counts['total']) ?> team members</p>
        <?php if ($directory['total_pages'] > 1): ?>
            <nav class="pagination" aria-label="Team pages">
                <?php $make = fn (int $page) => $http->url('/team?'.http_build_query(array_replace($params,['page'=>$page]))); ?>
                <?php if ($directory['previous']): ?><a href="<?= e($make($directory['current_page']-1)) ?>">Previous</a><?php endif; ?>
                <span>Page <?= e($directory['current_page']) ?> of <?= e($directory['total_pages']) ?></span>
                <?php if ($directory['next']): ?><a href="<?= e($make($directory['current_page']+1)) ?>">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
</div>
