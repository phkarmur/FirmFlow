<div class="team-form-fields">
    <?php
    inputField('Name','name',$batch['name'] ?? null,['maxlength'=>150,'required'=>true]);
    $choices=[''=>'Select task type'];
    foreach ($types as $type) $choices[$type['id']]=$type['service'].' — '.$type['name'];
    selectField('Task type','task_type',$choices,$batch['task_type'] ?? null,['required'=>true]);
    ?>
</div>
<?php
$selection=$batch['client_selection'] ?? 'all';
$groupId=str_starts_with($selection,'group:') ? substr($selection,6) : '';
$mode=$groupId!=='' ? 'group' : (str_starts_with($selection,'list:') ? 'list' : 'all');
$schedule=$batch['schedule'] ?? null;
?>
<div class="batch-client-picker" data-client-selection data-client-url="<?= e($http->url('/api/v1/clients')) ?>">
    <input type="hidden" name="client_selection" value="<?= e($selection) ?>">
    <label>Client selection<select data-selection-mode>
        <?php foreach (['all'=>'All active clients','group'=>'Client group','list'=>'Selected clients'] as $value=>$caption): ?>
            <option value="<?= e($value) ?>"<?= $mode===$value ? ' selected' : '' ?>><?= e($caption) ?></option>
        <?php endforeach; ?>
    </select></label>
    <label data-selection-group hidden>Client group<select><option value="">Choose a group</option>
        <?php foreach ($groups as $id=>$name): ?><option value="<?= e($id) ?>"<?= $groupId===$id ? ' selected' : '' ?>><?= e($name) ?><?php if (isset($groupCounts[$id])): ?> (<?= e($groupCounts[$id]) ?> <?= $groupCounts[$id] === 1 ? 'client' : 'clients' ?>)<?php endif; ?></option><?php endforeach; ?>
    </select></label>
    <section data-selection-list hidden aria-label="Selected clients">
        <div data-chosen-clients></div><label>Search clients <input type="search" autocomplete="off" data-client-search></label>
        <p role="status" data-client-status></p><div data-client-results></div>
    </section>
</div>
<div class="batch-assignees">
    <?php foreach (['default_assigned_user'=>'Assign to','default_leader_user'=>'Leader','default_manager_user'=>'Manager'] as $name=>$caption) {
        selectField($caption,$name,[''=>'Unassigned']+$staff,$batch[$name] ?? null,['data-nullable'=>true]);
    } ?>
</div>
<fieldset class="batch-schedule">
    <legend>Schedule (optional)</legend>
    <div class="team-form-fields">
        <?php
        inputField('Run on day of month','day_of_month',$schedule->day_of_month ?? '',['type'=>'number','min'=>1,'max'=>28,'data-schedule'=>true,'data-nullable'=>true]);
        selectField('Create tasks for','period_offset',[-1=>'Previous period (e.g. October, on 1 November)',0=>'Current period'],
            (string)($schedule->period_offset ?? -1),['data-schedule'=>true]);
        ?>
    </div>
    <div class="batch-months" role="group" aria-label="Schedule months">
        <?php for ($month=1;$month<=12;$month++): ?>
            <label><input type="checkbox" name="months" value="<?= e($month) ?>" data-array data-schedule<?= in_array($month,$schedule->months ?? [],true) ? ' checked' : '' ?>>
                <span><?= e(gmdate('M',gmmktime(0,0,0,$month,1,2000))) ?></span>
            </label>
        <?php endfor; ?>
    </div>
    <p>Days 1–28. Leave the day empty for manual runs. No month selected means every month.</p>
</fieldset>
<?php if ($batch) checkboxField('Active','is_active',$batch['is_active']); ?>
