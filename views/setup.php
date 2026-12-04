<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__.'/head.php'; ?>
    <style>
        .setup-checks { list-style: none; margin: 0 0 1.25rem; padding: 0; display: grid; gap: .5rem; font-size: .875rem; text-align: left; }
        .setup-checks li { display: grid; grid-template-columns: 1.25rem 1fr; gap: .5rem; }
        .setup-checks small { display: block; opacity: .7; overflow-wrap: anywhere; }
        .setup-checks .is-fail { color: #b91c1c; }
        .setup-checks .is-ok > span { color: #059669; }
    </style>
</head>
<body class="guest" data-theme-mode="light">
    <main class="auth-card">
        <header class="auth-header">
            <span class="auth-mark" aria-hidden="true">FF</span>
            <h1>FirmFlow setup</h1>
            <p>Server check and first owner account</p>
        </header>
        <?php require __DIR__.'/alerts.php'; ?>
        <ul class="setup-checks">
            <?php foreach ($checks as $check): ?>
                <li class="<?= $check['ok'] ? 'is-ok' : 'is-fail' ?>">
                    <span aria-hidden="true"><?= $check['ok'] ? '✓' : '✗' ?></span>
                    <div><?= e($check['label']) ?><?= $check['ok'] ? '' : ' — needs attention' ?>
                        <?php if ($check['detail'] !== '' && (!$check['ok'] || str_starts_with($check['label'], 'Database connection'))): ?>
                            <small><?= e($check['detail']) ?></small>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($ready): ?>
            <form class="auth-form" method="post" action="<?= e($http->url('/setup')) ?>">
                <?php csrf($http); ?>
                <label for="su-firm">Firm name
                    <input id="su-firm" name="firm" value="<?= e($input['firm']) ?>" maxlength="255" required autofocus>
                </label>
                <label for="su-owner">Owner name
                    <input id="su-owner" name="owner" value="<?= e($input['owner']) ?>" maxlength="150" required>
                </label>
                <label for="su-email">Owner email
                    <input id="su-email" type="email" name="email" value="<?= e($input['email']) ?>" autocomplete="username" required>
                </label>
                <label for="su-pass">Owner password
                    <input id="su-pass" type="password" name="password" autocomplete="new-password" minlength="10" required>
                </label>
                <label for="su-pass2">Repeat owner password
                    <input id="su-pass2" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required>
                </label>
                <p class="auth-hint">At least 10 characters. Not only numbers, and not a common password.</p>
                <label for="su-db">Database password from config.php
                    <input id="su-db" type="password" name="database_password" autocomplete="off" required>
                </label>
                <p class="auth-hint">This proves you own the site. Setup closes for good once it finishes.</p>
                <button type="submit">Create practice</button>
            </form>
        <?php else: ?>
            <p class="auth-intro">Fix the items marked ✗, then reload this page.</p>
        <?php endif; ?>
    </main>
</body>
</html>
