<div class="profile-workspace">
    <header>
        <h1>My profile</h1>
        <p class="page-subtitle"><?= e($profile['email']) ?> · <?= e($profile['designation'] ?: $profile['system_role']) ?></p>
    </header>
    <form class="workspace-panel profile-panel" method="post" action="<?= e($http->url('/profile')) ?>">
        <?php csrf($http); ?>
        <input type="hidden" name="_method" value="PATCH">
        <div class="team-form-fields">
            <label for="full_name">Full name
                <input id="full_name" name="full_name" value="<?= e($profile['full_name']) ?>" maxlength="150" required>
            </label>
            <label for="phone">Phone
                <input id="phone" name="phone" type="tel" value="<?= e($profile['phone']) ?>" maxlength="20">
            </label>
        </div>
        <fieldset>
            <legend><?php icon('Bell'); ?> Notifications</legend>
            <p>You always see notifications in the bell. These settings control email only.</p>
            <input type="hidden" name="notifications[email_enabled]" value="0">
            <label class="check-row">
                <input type="checkbox" name="notifications[email_enabled]" value="1" <?= $profile['notifications']['email_enabled'] ? 'checked' : '' ?>>
                Email me about my tasks (assignments, comments, issues, and due dates)
            </label>
            <?php if (\FirmFlow\Auth::isAdmin($actor)): ?>
                <input type="hidden" name="notifications[digest_enabled]" value="0">
                <label class="check-row">
                    <input type="checkbox" name="notifications[digest_enabled]" value="1" <?= $profile['notifications']['digest_enabled'] ? 'checked' : '' ?>>
                    Daily digest email at 07:00 (admins only)
                </label>
            <?php endif; ?>
        </fieldset>
        <div class="profile-actions"><button type="submit"><?php icon('Save') ?> Save</button></div>
    </form>
    <form class="workspace-panel profile-panel" method="post" action="<?= e($http->url('/profile/password')) ?>" id="profile-password">
        <?php csrf($http); ?>
        <h2><?php icon('KeyRound') ?> Change password</h2>
        <label for="current_password">Current password
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </label>
        <div class="team-form-fields">
            <label for="new_password">New password
                <input id="new_password" name="new_password" type="password" autocomplete="new-password" required minlength="10">
            </label>
            <label for="password_confirmation">Repeat new password
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="10">
            </label>
        </div>
        <p class="field-hint">At least 10 characters. Not only numbers, and not a common password.</p>
        <div class="profile-actions"><button type="submit" class="btn-secondary">Change password</button></div>
    </form>
    <section class="workspace-panel profile-panel">
        <h2><?php icon('MonitorSmartphone'); ?> Signed-in devices</h2>
        <p>Use this if you signed in on a shared or lost computer or phone. This device stays signed in.</p>
        <form method="post" action="<?= e($http->url('/api/v1/auth/logout_others')) ?>" data-api-form data-confirm="Sign out on all other devices?">
            <p role="status" data-form-status></p>
            <div class="profile-actions"><button type="submit" class="btn-secondary">Sign out all other devices</button></div>
        </form>
    </section>
</div>
