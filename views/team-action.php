<?php $update = $http->url('/api/v1/accounts/users/'.$target['id']); $back = $http->url('/team'); ?>
<?php if ($action === 'edit'): ?>
    <form class="team-form" method="post" action="<?= e($update) ?>" data-api-form data-method="PATCH" data-workbench-close data-redirect="<?= e($back) ?>">
        <?php inputField('Full name', 'full_name', $target['full_name'], ['required'=>true,'maxlength'=>150]); ?>
        <div class="team-form-fields">
            <?php
            inputField('Email (login)','email',$target['email'],['type'=>'email','required'=>true,'maxlength'=>254]);
            inputField('Phone','phone',$target['phone'],['type'=>'tel','maxlength'=>20]);
            inputField('Designation','designation',$target['designation'],['maxlength'=>100]);
            selectField('System role','system_role',array_reverse($roles,true),$target['system_role'],['disabled'=>$self && !\FirmFlow\Auth::isSuperadmin($actor)]);
            ?>
        </div>
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><button type="button" data-close-dialog data-return-url="<?= e($back) ?>">Cancel</button><button type="submit">Save</button></div>
    </form>
<?php elseif ($action === 'password'): ?>
    <form class="team-form" method="post" action="<?= e($update.'/set_temporary_password') ?>" data-api-form data-team-password>
        <div data-team-password-confirm>
            <ul>
                <li>A new random password is made for <?= e($target['email']) ?>.</li>
                <li>The old password stops working and the person is signed out on all devices.</li>
                <li>At the next sign-in, they must choose a new password.</li>
            </ul>
            <div class="team-dialog-actions"><button type="button" data-close-dialog data-return-url="<?= e($back) ?>">Cancel</button><button type="submit">Make temporary password</button></div>
        </div>
        <p role="status" data-form-status></p>
        <div data-team-password-result hidden>
            <div class="team-password-value"><code></code><button type="button" data-team-copy>Copy</button></div>
            <p>Share this one-time display privately with the team member.</p>
            <div class="team-dialog-actions"><button type="button" data-close-dialog data-return-url="<?= e($back) ?>">Done</button></div>
        </div>
    </form>
<?php elseif ($action === 'reactivate'): ?>
    <form class="team-form" method="post" action="<?= e($update) ?>" data-api-form data-method="PATCH" data-workbench-close data-redirect="<?= e($back) ?>">
        <input type="hidden" name="is_active" value="1">
        <p>Reactivate <strong><?= e($target['full_name']) ?></strong> (<?= e($target['email']) ?>)?</p>
        <p role="status" data-form-status></p>
        <div class="team-dialog-actions"><button type="button" data-close-dialog data-return-url="<?= e($back) ?>">Cancel</button><button type="submit">Confirm Reactivation</button></div>
    </form>
<?php else: ?>
    <?php $deactivate = $action === 'deactivate'; ?>
    <form class="team-form" method="post" action="<?= e($update.'/move_tasks') ?>" data-team-handover data-return-url="<?= e($back) ?>"<?= htmlAttributes(['data-deactivate-url' => $deactivate ? $update : null]) ?>>
        <p role="status" data-form-status>Counting open tasks…</p>
        <div class="team-form" data-team-handover-fields hidden>
            <p data-team-no-tasks hidden><?= e($target['full_name']) ?> has no open tasks.<?= $deactivate ? ' The account can be deactivated now. History is kept.' : '' ?></p>
            <div class="team-form" data-team-has-tasks hidden>
                <p><?= e($target['full_name']) ?> has open tasks. Choose who gets them.<?= $deactivate ? ' The account is deactivated after the move. History is kept.' : '' ?></p>
                <fieldset class="team-role-fields">
                    <legend class="visually-hidden">Roles to move</legend>
                    <?php foreach (['assigned'=>'Assigned to','leader'=>'Leader','manager'=>'Manager','member'=>'Member'] as $key=>$label): ?>
                        <label><input type="checkbox" name="roles" value="<?= e($key) ?>" checked<?= $deactivate && $key === 'assigned' ? ' disabled' : '' ?>>
                            <?= e($label) ?> <strong data-team-role="<?= e($key) ?>"></strong>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?php if ($deactivate): ?><p>Assigned tasks must move before deactivation.</p><?php endif; ?>
                <?php selectField('Give the tasks to','to_user_id',[''=>'Choose a person…'] + array_column($handover,'label','id'));
                    inputField('Reason','reason',$deactivate ? 'Leaving the firm' : '',['minlength'=>3]); ?>
                <details data-team-task-sample hidden><summary>Show tasks</summary><ul></ul></details>
                <p>Each person gets a notification. Every change is in the task history.</p>
            </div>
        </div>
        <div class="team-dialog-actions"><button type="button" data-close-dialog data-return-url="<?= e($back) ?>">Cancel</button>
            <button type="submit" data-team-handover-submit disabled><?= $deactivate ? 'Deactivate' : 'Move tasks' ?></button></div>
    </form>
<?php endif; ?>
