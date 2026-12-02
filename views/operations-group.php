<?php
$form = $input + ($group ?? []);
$selected = (array) ($form['members'] ?? []);
$permissions = (array) ($form['permissions'] ?? []);
$url = $http->url('/admin/groups'.($id ? '/'.$id : ''));
?>
<div class="page-heading"><h1><?= e($title) ?></h1><a href="<?= e($http->url('/admin')) ?>">Administration</a></div>
<form method="post" action="<?= e($url) ?>" class="workspace-panel operations-form">
    <?php csrf($http); ?>
    <?php if ($group): ?><input type="hidden" name="_method" value="PUT"><?php endif; ?>
    <?php inputField('Name', 'name', is_string($form['name'] ?? null) ? $form['name'] : '', ['maxlength' => 150, 'required' => true]); ?>
    <fieldset>
        <legend>Permissions</legend>
        <?php foreach (\FirmFlow\OperationsAdmin::PERMISSIONS as $key => $value): ?>
            <label class="check-row"><input type="checkbox" name="permissions[]" value="<?= e($key) ?>"<?= in_array($key, $permissions, true) ? ' checked' : '' ?>> <?= e($value) ?></label>
        <?php endforeach; ?>
    </fieldset>
    <fieldset>
        <legend>Members</legend>
        <?php foreach ($operators as $operator): ?>
            <label class="check-row"><input type="checkbox" name="members[]" value="<?= e($operator['id']) ?>"<?= in_array($operator['id'], $selected, true) ? ' checked' : '' ?>>
                <?= e($operator['full_name']) ?> · <?= e($operator['email']) ?></label>
        <?php endforeach; ?>
        <?php if (!$operators): ?><p>No delegates configured for this instance.</p><?php endif; ?>
    </fieldset>
    <div><button type="submit">Save group</button></div>
</form>
<?php if ($group): ?>
    <form method="post" action="<?= e($url) ?>" class="workspace-panel operations-form">
        <?php csrf($http); ?>
        <input type="hidden" name="_method" value="DELETE">
        <?php checkboxField('Remove this group and revoke its permissions for its members', 'confirm_delete', false, ['required' => true]); ?>
        <div><button type="submit">Delete group</button></div>
    </form>
<?php endif; ?>
