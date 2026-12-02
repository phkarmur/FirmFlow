<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__.'/head.php'; ?>
</head>
<body class="guest" data-theme-mode="light">
    <main class="auth-card">
        <?php $keyHeader = in_array($page, ['reset-password', 'change-password'], true);
            $temporary = $page === 'change-password' && !empty($actor['must_change_password']); ?>
        <header class="auth-header<?= $keyHeader ? ' is-compact' : '' ?>">
            <?php if ($keyHeader): ?>
                <span class="auth-mark" aria-hidden="true"><?php icon('KeyRound') ?></span>
                <h1><?= $page === 'reset-password' ? 'Set a new password' : ($temporary ? 'Choose your own password' : 'Change password') ?></h1>
            <?php else: ?>
                <span class="auth-mark" aria-hidden="true">FF</span>
                <h1>FirmFlow</h1>
                <p>Chartered Accountant &amp; Tax Practice Management System</p>
            <?php endif; ?>
        </header>
        <?php require __DIR__.'/alerts.php'; ?>
        <?php if ($page === 'login'): ?>
            <form class="auth-form" method="post" action="<?= e($http->url('/login')) ?>">
                <?php csrf($http); ?>
                <div class="auth-field">
                    <label for="email">Email Address</label>
                    <span class="auth-input"><?php icon('Mail'); ?>
                        <input id="email" name="email" type="email" value="<?= e($email ?? '') ?>" autocomplete="username" placeholder="ca.partner@firm.com" required autofocus>
                    </span>
                </div>
                <div class="auth-field">
                    <div class="auth-label-row">
                        <label for="password">Password</label>
                        <a href="<?= e($http->url('/forgot-password')) ?>">Forgot password?</a>
                    </div>
                    <span class="auth-input"><?php icon('Lock'); ?>
                        <input id="password" name="password" type="password" autocomplete="current-password" placeholder="••••••••••" required>
                    </span>
                </div>
                <button type="submit"><span>Sign In to FirmFlow</span><?php icon('ArrowRight'); ?></button>
            </form>
        <?php elseif ($page === 'forgot-password'): ?>
            <form class="auth-form" method="post" action="<?= e($http->url('/forgot-password')) ?>">
                <?php csrf($http); ?>
                <p class="auth-intro">Enter your e-mail address. We send a link to set a new password. If e-mail does not arrive, ask your firm admin for a temporary password.</p>
                <div class="auth-field">
                    <label for="fp-email">Email Address</label>
                    <span class="auth-input"><?php icon('Mail'); ?>
                        <input id="fp-email" type="email" name="email" autocomplete="email" required autofocus>
                    </span>
                </div>
                <button type="submit">Send reset link</button>
                <a href="<?= e($http->url('/login')) ?>">Back to sign in</a>
            </form>
        <?php elseif ($page === 'reset-password'): ?>
            <form class="auth-form" method="post" action="<?= e($http->url('/reset-password')) ?>">
                <?php csrf($http); ?>
                <input type="hidden" name="uid" value="<?= e($uid ?? '') ?>">
                <input type="hidden" name="token" value="<?= e($resetToken ?? '') ?>">
                <label for="np-a">New password
                    <input id="np-a" type="password" name="new_password" autocomplete="new-password" minlength="10" required autofocus>
                </label>
                <label for="np-b">Repeat new password
                    <input id="np-b" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required>
                </label>
                <p class="auth-hint">At least 10 characters. Not only numbers, and not a common password.</p>
                <button type="submit">Set password</button>
                <a href="<?= e($http->url('/login')) ?>">Back to sign in</a>
            </form>
        <?php elseif ($page === 'change-password'): ?>
            <?php if ($temporary): ?><p class="auth-intro">Hello <?= e($actor['full_name'] ?? '') ?>. You signed in with a temporary password from your admin. Set your own password to continue.</p><?php endif; ?>
            <form class="auth-form" method="post" action="<?= e($http->url('/change-password')) ?>">
                <?php csrf($http); ?>
                <label for="tp-cur"><?= $temporary ? 'Temporary password' : 'Current password' ?>
                    <input id="tp-cur" type="password" name="current_password" autocomplete="current-password" required autofocus>
                </label>
                <label for="np-a">New password
                    <input id="np-a" type="password" name="new_password" autocomplete="new-password" minlength="10" required>
                </label>
                <label for="np-b">Repeat new password
                    <input id="np-b" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required>
                </label>
                <p class="auth-hint">At least 10 characters. Not only numbers, and not a common password.</p>
                <button type="submit">Save and continue</button>
            </form>
            <form class="auth-form auth-secondary" method="post" action="<?= e($http->url('/logout')) ?>">
                <?php csrf($http); ?>
                <button type="submit">Sign out</button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>
