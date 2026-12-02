<div class="workbench-fields">
    <label for="<?= e($fieldPrefix.'name') ?>"><span>Name <span class="required-mark" aria-hidden="true">*</span></span>
        <input id="<?= e($fieldPrefix.'name') ?>" name="name" value="<?= e($contact['name'] ?? '') ?>" required maxlength="150">
    </label>
    <label for="<?= e($fieldPrefix.'role') ?>">Role
        <select id="<?= e($fieldPrefix.'role') ?>" name="role">
            <?php foreach ($contactRoles as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= ($contact['role'] ?? 'owner') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label for="<?= e($fieldPrefix.'email') ?>">Email <input id="<?= e($fieldPrefix.'email') ?>" type="email" name="email" value="<?= e($contact['email'] ?? '') ?>" maxlength="254"></label>
    <label for="<?= e($fieldPrefix.'phone') ?>">Phone <input id="<?= e($fieldPrefix.'phone') ?>" type="tel" name="phone" value="<?= e($contact['phone'] ?? '') ?>" maxlength="25"></label>
</div>
<div class="client-check-row">
    <label class="check-row">
        <input type="checkbox" name="is_primary" data-boolean <?= ($contact['is_primary'] ?? $primaryDefault) ? 'checked' : '' ?>>
        Primary
    </label>
    <label class="check-row">
        <input type="checkbox" name="receives_task_emails" data-boolean <?= ($contact['receives_task_emails'] ?? true) ? 'checked' : '' ?>>
        Receives task e-mails
    </label>
</div>
