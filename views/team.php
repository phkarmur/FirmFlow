<div class="team-workspace">
    <div class="page-heading">
        <div><h1>Team &amp; Staff Directory</h1><p>Manage practice partners, senior associates, article assistants, and branch assignments.</p></div>
        <button type="button" data-open-dialog="team-add"><?php icon('Plus'); ?> Add Team Member</button>
    </div>
    <div class="team-summary">
        <?php foreach (['total'=>'Total Staff','active'=>'Active Members','admins'=>'Firm Admins','staff'=>'Staff / Articles'] as $key=>$label): ?>
            <div class="workspace-panel"><span><?= e($label) ?></span><strong><?= e($counts[$key]) ?></strong></div>
        <?php endforeach; ?>
    </div>
    <form class="workspace-panel team-filter" method="get" action="<?= e($http->url('/team')) ?>" data-team-filter>
        <label><span class="visually-hidden">Search team</span>
            <input name="search" type="search" value="<?= e(is_string($params['search'] ?? null) ? $params['search'] : '') ?>" maxlength="254" placeholder="Search team by name, email, designation…">
        </label>
        <?php selectField('Role', 'role', [''=>'All Roles','superadmin'=>'Superadmin','admin'=>'Admin / Partner','staff'=>'Staff / Article'],
            is_string($params['role'] ?? null) ? $params['role'] : null); ?>
        <button type="submit">Search</button>
    </form>
    <div data-team-directory><?php require __DIR__.'/team-directory.php'; ?></div>
</div>
<?php workbenchDialog('team-add', 'Add Team Member', 'team-dialog', function () use ($http, $branches): void { ?>
    <form class="team-form" method="post" action="<?= e($http->url('/api/v1/accounts/users')) ?>" data-api-form data-workbench-close data-reset-on-close>
        <?php
        inputField('Full name','full_name',attributes:['id'=>'team-add-full_name','maxlength'=>150,'placeholder'=>'e.g. Priya Sharma, CA','required'=>true]);
        inputField('Email address','email',attributes:['id'=>'team-add-email','maxlength'=>254,'type'=>'email','required'=>true]);
        inputField('Initial password','password',attributes:['id'=>'team-add-password','type'=>'password','autocomplete'=>'new-password','minlength'=>10,'required'=>true]);
        ?>
        <div class="team-form-fields">
            <?php
            selectField('System role','system_role',['staff'=>'Staff / Article Assistant','admin'=>'Admin / Partner'],attributes:['id'=>'team-add-system_role']);
            inputField('Designation','designation',attributes:['id'=>'team-add-designation','maxlength'=>100]);
            ?>
        </div>
        <label for="team-add-branch_ids">Branch<select name="branch_ids" id="team-add-branch_ids" data-array>
            <option value="" disabled selected>Head Office (Default)</option>
            <?php foreach ($branches as $branch): ?><option value="<?= e($branch['id']) ?>"><?= e($branch['name']) ?><?= empty($branch['city']) ? '' : ' ('.e($branch['city']).')' ?></option><?php endforeach; ?>
        </select></label>
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><button type="button" data-close-dialog>Cancel</button><button type="submit">Create Member</button></div>
    </form>
<?php }); workbenchDialog('team-action', 'Manage team member', 'team-dialog'); ?>
