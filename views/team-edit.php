<h1><?= e($target['full_name']) ?></h1>
<?php if ($action !== 'edit'): ?>
    <section class="workspace-panel"><?php require __DIR__.'/team-action.php'; ?></section>
<?php else: ?>
    <?php $update = $http->url('/api/v1/accounts/users/'.$target['id']); ?>
    <form class="workspace-panel settings-form" method="post" action="<?= e($update) ?>" data-api-form data-method="PATCH">
        <?php
        inputField('Name','full_name',$target['full_name'],['required'=>true,'maxlength'=>150]);
        inputField('Email','email',$target['email'],['type'=>'email','required'=>true,'maxlength'=>254]);
        inputField('Designation','designation',$target['designation'],['maxlength'=>100]);
        inputField('Phone','phone',$target['phone'],['type'=>'tel','maxlength'=>20]);
        selectField('Role','system_role',array_combine(array_keys($roles),array_map('ucfirst',array_keys($roles))),$target['system_role'],
            ['disabled'=>$self && !\FirmFlow\Auth::isSuperadmin($actor)]);
        selectField('Status','is_active',['1'=>'Active','0'=>'Inactive'],(string) $target['is_active'],['disabled'=>$self]);
        selectField('Can create tasks','can_create_tasks',[''=>'Use firm setting','1'=>'Allow','0'=>'Block'],(string) $target['can_create_tasks'],['data-nullable'=>true]);
        actionEnd('Save changes');
        ?>
    <?php if (!$self && $target['is_active']): ?>
        <form class="workspace-panel settings-form" method="post" action="<?= e($update.'/set_temporary_password') ?>" data-api-form data-confirm="Issue a temporary password and end this person's current sessions?">
            <?php actionEnd('Set temporary password'); ?>
    <?php endif; ?>
    <?php if ($handover): ?>
        <section class="workspace-panel"><h2>Move open tasks</h2>
            <form class="settings-form" action="<?= e($update.'/move_tasks') ?>" method="post" data-api-form data-move-preview>
                <input type="hidden" name="preview" value="1"><?php actionEnd('Preview open tasks'); ?>
            <form class="settings-form" action="<?= e($update.'/move_tasks') ?>" method="post" data-api-form data-move-results data-confirm="Move the selected roles to this user?">
                <?php
                selectField('New staff member','to_user_id',array_column($handover,'full_name','id'),attributes:['required'=>true]);
                $moveRoles = ['assigned'=>'Assigned','leader'=>'Leader','manager'=>'Manager','member'=>'Member'];
                selectField('Roles to move','roles',$moveRoles,array_keys($moveRoles),['multiple'=>true,'data-array'=>true]);
                inputField('Reason','reason',attributes:['minlength'=>3,'required'=>true]);
                actionEnd('Move tasks');
                ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
