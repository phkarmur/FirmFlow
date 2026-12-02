<?php use FirmFlow\OperationsSchedules; ?>
<div class="page-heading">
    <div><h1>Administration</h1><p>Manage instance-wide schedules and operator groups.</p></div>
    <?php if ($firm && \FirmFlow\Auth::isAdmin($actor)): ?><a href="<?= e($http->url('/settings')) ?>">Firm settings</a><?php endif; ?>
</div>
<section class="workspace-panel">
    <h2>Periodic tasks</h2>
    <div class="workspace-panel table-scroll">
        <table><thead><tr><th>Task</th><th>Schedule</th><th>Time zone</th><th>Status</th><?php if ($canEdit): ?><th>Actions</th><?php endif; ?></tr></thead>
            <tbody>
                <?php foreach ($rules as $job => $rule):
                    $settings = $rule['settings'];
                    $description = match ($rule['type']) {
                        'cron' => $settings['expression'],
                        'interval' => 'Every '.$settings['minutes'].' minutes',
                        'clocked' => (new DateTimeImmutable($settings['at']))->setTimezone(new DateTimeZone($rule['timezone']))->format('d M Y H:i'),
                        'solar' => OperationsSchedules::SOLAR_EVENTS[$settings['event']],
                    };
                ?>
                    <tr>
                        <td><strong><?= e(OperationsSchedules::JOBS[$job][0]) ?></strong><small class="operations-command">php bin/schedule.php <?= e($job) ?></small></td>
                        <td><?= e($description) ?></td><td><?= e($rule['timezone']) ?></td>
                        <td><span class="badge<?= $rule['is_enabled'] ? ' badge-positive' : '' ?>"><?= $rule['is_enabled'] ? 'Enabled' : 'Disabled' ?></span></td>
                        <?php if ($canEdit): ?><td><a href="<?= e($http->url('/admin/schedules/'.$job)) ?>">Edit schedule</a></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php if ($groups !== null): ?>
    <section class="workspace-panel">
        <h2>Groups</h2>
        <p><a href="<?= e($http->url('/admin/groups/new')) ?>">Add group</a></p>
        <div class="workspace-panel table-scroll">
            <table><thead><tr><th>Group</th><th>Permissions</th><th>Members</th></tr></thead>
                <tbody>
                    <?php foreach ($groups as $group): ?>
                        <tr><td><a href="<?= e($http->url('/admin/groups/'.$group['id'])) ?>"><?= e($group['name']) ?></a></td>
                            <td><?= e(implode(', ', array_map(static fn ($key) => \FirmFlow\OperationsAdmin::PERMISSIONS[$key] ?? $key, $group['permissions'])) ?: 'None') ?></td>
                            <td><?= e($group['members_count']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$groups): ?><tr><td colspan="3">No operator groups.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
