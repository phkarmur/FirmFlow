<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__.'/head.php'; ?>
</head>
<body class="workspace" data-theme-mode="light">
    <a class="skip-link" href="#workspace-main">Skip to content</a>
    <header class="workspace-header">
        <div class="workspace-brand">
            <button type="button" class="menu-toggle" aria-label="Open menu" aria-expanded="false" aria-controls="workspace-menu" data-menu-toggle><?php icon('Menu'); ?></button>
            <a class="workspace-brand" href="<?= e($http->url('/')) ?>">
                <?php if (!empty($firm['logo'])): ?>
                    <img src="<?= e($http->url('/media/'.$firm['logo'])) ?>" width="36" height="36" alt="">
                <?php else: ?>
                    <span class="brand-mark" aria-hidden="true">FF</span>
                <?php endif; ?>
                <span class="brand-description">
                    <strong>FirmFlow <span class="practice-badge">CA Practice</span></strong>
                    <?php if ($firm): ?><small><?= e($firm['name']) ?></small><?php endif; ?>
                </span>
            </a>
        </div>
        <form class="global-search" action="<?= e($http->url('/tasks')) ?>" method="get" role="search">
            <?php icon('Search', 'global-search-icon'); ?>
            <input type="search" name="search" autocomplete="off" aria-label="Search tasks" placeholder="Search tasks, clients, GSTIN or full PAN — press Enter" data-global-search>
            <kbd aria-hidden="true">/</kbd>
        </form>
        <div class="workspace-account">
            <details class="notification-popover" data-notifications data-index="<?= e($http->url('/api/v1/notifications')) ?>"
                data-unread="<?= e($http->url('/api/v1/notifications/unread_count')) ?>" data-read-all="<?= e($http->url('/api/v1/notifications/mark_all_read')) ?>"
                data-base-path="<?= e($http->config['base_path']) ?>">
                <summary aria-label="Notifications" title="Notifications"><?php icon('Bell'); ?><span class="notification-badge" data-notification-count hidden></span></summary>
                <section class="notification-panel" aria-label="Recent notifications">
                    <div class="notification-head">
                        <div><strong>Notifications</strong> <span class="notification-new" data-notification-new hidden></span></div>
                        <button type="button" class="notification-read-all" data-notification-read-all hidden><?php icon('CheckCheck'); ?> Mark all read</button>
                    </div>
                    <div class="notification-list" data-notification-results aria-live="polite"></div>
                    <p class="notification-foot">Mentions and task alerts refresh automatically</p>
                </section>
                <template data-notification-icons>
                    <?php foreach (['mention' => 'AtSign', 'assigned' => 'UserCheck', 'pickup' => 'Layers', 'alert' => 'AlertTriangle',
                        'message' => 'MessageSquare', 'external' => 'ExternalLink', 'caught-up' => 'CheckCheck'] as $kind => $glyph): ?>
                        <span data-icon="<?= e($kind) ?>"><?php icon($glyph); ?></span>
                    <?php endforeach; ?>
                </template>
            </details>
            <a class="profile-link" href="<?= e($http->url('/profile')) ?>" aria-label="My profile"><?= e($actor['full_name']) ?><small>
                <?php if ($actor['system_role'] === 'superadmin') icon('Shield'); ?> <?= e(ucfirst($actor['system_role'])) ?>
            </small></a>
            <form method="post" action="<?= e($http->url('/logout')) ?>">
                <?php csrf($http); ?>
                <button type="submit" class="signout-button" aria-label="Sign out" title="Sign out"><?php icon('LogOut'); ?></button>
            </form>
        </div>
    </header>
    <div class="workspace-layout">
        <button type="button" aria-hidden="true" tabindex="-1" class="drawer-backdrop" data-menu-close></button>
        <aside class="workspace-sidebar" id="workspace-menu">
            <div class="drawer-header">
                <span>Practice Operations</span>
                <button type="button" data-menu-close aria-label="Close menu"><?php icon('X'); ?></button>
            </div>
            <nav aria-label="Main navigation">
                <?php foreach ([
                    ['/', 'Dashboard', 'LayoutDashboard', false], ['/tasks', 'Tasks', 'CheckSquare', false],
                    ['/clients', 'Clients', 'Users', false], ['/services', 'Service Catalog', 'FolderTree', false],
                    ['/batches', 'Bulk & Recurring', 'Repeat', true], ['/registers', 'DSC & Documents', 'Fingerprint', false], ['/billing', 'Billing', 'Receipt', true],
                    ['/reports', 'Reports & Analytics', 'BarChart3', false],
                    ['/team', 'Team Members', 'UserCheck', true], ['/settings', 'Settings', 'Settings', true],
                    ['/profile', 'My settings', 'UserCheck', false],
                ] as [$link, $label, $glyph, $adminOnly]): ?>
                    <?php if (!$adminOnly || ($firm && \FirmFlow\Auth::isAdmin($actor))): ?>
                        <a href="<?= e($http->url($link)) ?>" <?= ($path === $link || ($link !== '/' && str_starts_with($path, $link.'/'))) ? 'aria-current="page"' : '' ?>><?php icon($glyph); ?><span><?= e($label) ?></span></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
            <div class="workspace-sidebar-footer">
                <strong>Phase 1 Active</strong>
                <span>FirmFlow v1.0 · Ready for CA/CS practice</span>
            </div>
        </aside>
        <main class="workspace-main" id="workspace-main" tabindex="-1">
            <?php if (!empty($breadcrumbs)): ?>
                <nav class="breadcrumbs" aria-label="Breadcrumb"><ol>
                    <?php foreach ($breadcrumbs as $name => $breadcrumb): ?>
                        <li<?= $breadcrumb === null ? ' aria-current="page"' : '' ?>>
                            <?php if ($breadcrumb): ?><a href="<?= e($breadcrumb) ?>"><?= e($name) ?></a><?php else: ?><?= e($name) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol></nav>
            <?php endif; ?>
            <?php require __DIR__.'/alerts.php'; ?>
            <?php require __DIR__.'/'.$view.'.php'; ?>
        </main>
    </div>
    <dialog id="account-confirmation" aria-labelledby="account-confirmation-title">
        <form method="dialog" class="settings-form">
            <h2 id="account-confirmation-title">Confirm change</h2>
            <p data-confirmation-text></p>
            <div class="dialog-actions">
                <button type="submit" value="cancel" autofocus>Cancel</button>
                <button type="submit" value="confirm">Continue</button>
            </div>
        </form>
    </dialog>
</body>
</html>
