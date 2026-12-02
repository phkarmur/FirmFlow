<div class="firm-settings-workspace">
    <?php $endpoint = $http->url('/api/v1/accounts/firm'); ?>
    <form method="post" action="<?= e($endpoint) ?>" data-api-form data-method="PATCH" data-dirty-form data-firm-settings>
        <div class="page-heading workbench-heading">
            <div><h1><?php icon('Settings'); ?> Firm settings</h1><p class="muted">Rules for the whole firm. The audit log records every change.</p></div>
            <?php if ($canEdit): ?><button type="submit" data-dirty-submit disabled><?php icon('Save') ?> Save changes</button><?php endif; ?>
        </div>
        <?php if (!$canEdit): ?><p class="workbench-warning"><?php icon('Lock'); ?> You can view these settings. Only the Superadmin can change firm settings.</p><?php endif; ?>
        <p role="status" data-form-status></p>
        <section class="workspace-panel">
            <h2>Firm</h2>
            <fieldset class="firm-settings-fields workbench-fields"<?= !$canEdit ? ' disabled' : '' ?>>
                <?php inputField('Display name','name',$firm['name'],['maxlength'=>255,'required'=>true]);
                    inputField('Legal name','legal_name',$firm['legal_name'],['maxlength'=>255]); ?>
            </fieldset>
            <div class="firm-settings-logo">
                <strong>Logo</strong>
                <div class="workbench-actions">
                    <div class="firm-logo-preview">
                        <?php if ($firm['logo']): ?><img src="<?= e($http->url('/media/'.$firm['logo'])) ?>" alt="Firm logo"><?php else: ?><span>No logo</span><?php endif; ?>
                    </div>
                    <?php if ($canEdit): ?>
                        <div>
                            <div class="logo-buttons">
                            <label class="btn btn-sm"><?php icon('ImagePlus'); ?> <?= $firm['logo'] ? 'Replace' : 'Upload' ?>
                                <input type="file" name="logo" form="firm-logo-upload" accept="image/png,image/jpeg,image/webp" class="visually-hidden" required data-upload-logo>
                            </label>
                            <?php if ($firm['logo']): ?><button class="btn-sm logo-remove" type="submit" form="firm-logo-remove"><?php icon('Trash2'); ?> Remove</button><?php endif; ?>
                            </div>
                            <p class="muted">PNG, JPEG or WebP, up to 1 MB. Shown in the top bar.</p>
                        </div>
                    <?php else: ?><p class="muted">Only the Superadmin can change the logo.</p><?php endif; ?>
                </div>
            </div>
        </section>
        <section class="workspace-panel">
            <h2>Staff permissions</h2>
            <fieldset class="firm-settings-fields"<?= !$canEdit ? ' disabled' : '' ?>>
                <?php foreach ([
                    'staff_can_create_task'=>['Staff can create tasks','Default for all staff. Set exceptions on the Team page.'],
                    'staff_can_complete'=>['Staff can mark tasks completed','When enabled, an assigned user or task leader can complete a task.'],
                    'allow_pickup'=>['Staff can pick up unassigned tasks','Staff can see the unassigned pool and assign a task to themselves.'],
                ] as $name=>[$label,$description]): ?>
                    <label class="firm-setting-toggle">
                        <span><strong><?= e($label) ?></strong><small><?= e($description) ?></small></span>
                        <input type="checkbox" role="switch" name="<?= e($name) ?>" data-boolean<?= $firm[$name] ? ' checked' : '' ?>>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="settings-team-note"><?php icon('Info'); ?><span>Per-person exceptions for task creation: <a href="<?= e($http->url('/team')) ?>">Team page</a>.</span></p>
        </section>
        <section class="workspace-panel">
            <h2>Rules and region</h2>
            <fieldset class="firm-settings-fields workbench-fields"<?= !$canEdit ? ' disabled' : '' ?>>
                <?php
                inputField('Long-due after (days)','long_due_days',$firm['long_due_days'],['type'=>'number','min'=>1,'max'=>365,'required'=>true]);
                inputField('Largest file upload (MB)','max_upload_mb',$firm['max_upload_mb'],['type'=>'number','min'=>1,'max'=>50,'required'=>true]);
                $timezones = array_unique([$firm['timezone'],'Asia/Kolkata','Asia/Kathmandu','Asia/Dubai','Asia/Singapore','Europe/London','America/New_York','UTC']);
                selectField('Timezone','timezone',array_combine($timezones,$timezones),$firm['timezone']);
                $months = [];
                for ($month=1; $month<=12; $month++) $months[$month] = gmdate('F',gmmktime(0,0,0,$month,1,2000));
                selectField('Financial year starts in','fy_start_month',$months,(string) $firm['fy_start_month'],['disabled'=>$hasTasks]);
                ?>
                <div>
                    <?php $formats = ['DD-MM-YYYY','DD/MM/YYYY','YYYY-MM-DD'];
                        selectField('Date format','date_format',array_combine($formats,$formats),$firm['date_format']); ?>
                    <small class="muted">Example <output data-date-example><?= e(firmDate('2026-11-20',$firm)) ?></output></small>
                </div>
                <?php if ($hasTasks): ?><p class="muted">The start month is locked because the firm has tasks.</p><?php endif; ?>
            </fieldset>
        </section>
    </form>
    <?php if ($canEdit): ?>
        <form id="firm-logo-upload" method="post" action="<?= e($endpoint.'/logo') ?>" enctype="multipart/form-data" data-api-form data-reload>
            <noscript><button type="submit">Upload logo</button></noscript><p role="status" data-form-status></p>
        </form>
        <?php if ($firm['logo']): ?>
            <form id="firm-logo-remove" method="post" action="<?= e($endpoint.'/logo') ?>" data-api-form data-method="DELETE" data-reload data-confirm="Remove the firm logo?">
                <p role="status" data-form-status></p>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <section aria-labelledby="settings-calendar-heading">
        <div class="page-heading"><h2 id="settings-calendar-heading">Statutory Compliance Calendar</h2>
            <a class="secondary-link" href="<?= e($http->url('/services/compliance-calendar/new')) ?>" data-open-dialog="catalog-editor" data-dialog-title="Add calendar event">+ Add event</a>
        </div>
        <?php require __DIR__.'/catalog-calendar-table.php'; ?>
    </section>
    <?php workbenchDialog('catalog-editor', 'Calendar event'); ?>
</div>
