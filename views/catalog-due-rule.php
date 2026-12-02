<?php
$rule = isset($record['default_due_rule']) ? json_decode(json_encode($record['default_due_rule'], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR)
    : ($record ? [] : ['kind' => 'fixed_day_after_period_end', 'day' => 20, 'months_after' => 1]);
$ruleKind = ($rule['kind'] ?? null) === 'none' ? 'days_after_creation' : ($rule['kind'] ?? 'days_after_creation');
?>
<fieldset data-due-rule>
    <legend>Due date rule</legend>
    <input type="hidden" name="default_due_rule" data-json value="<?= e(json_encode((object) $rule)) ?>">
    <label>Due rule type
        <select data-rule-kind>
            <?php foreach (['fixed_day_after_period_end' => 'Day N of the month after the period ends', 'fixed_date' => 'Fixed date after the financial year ends', 'per_period_sequence' => 'Different date for each period', 'days_after_creation' => 'N days after the task is created'] as $value => $caption): ?>
                <option value="<?= e($value) ?>" <?= ($ruleKind === $value) ? 'selected' : '' ?>><?= e($caption) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <div class="workbench-fields" data-rule-section="fixed_day_after_period_end" hidden>
        <label>Day of month <input type="number" min="1" max="31" value="<?= e($ruleKind === 'fixed_day_after_period_end' ? ($rule['day'] ?? 20) : 20) ?>" data-rule-key="day"></label>
        <label>Months after period end <input type="number" min="0" max="12" value="<?= e($rule['months_after'] ?? 1) ?>" data-rule-key="months_after"></label>
    </div>
    <div class="workbench-fields" data-rule-section="fixed_date" hidden>
        <label>Day <input type="number" min="1" max="31" value="<?= e($ruleKind === 'fixed_date' ? ($rule['day'] ?? 31) : 31) ?>" data-rule-key="day"></label>
        <label>Month <select data-rule-key="month">
            <?php foreach (range(1, 12) as $month): ?>
                <option value="<?= e($month) ?>" <?= (($rule['month'] ?? 7) === $month) ? 'selected' : '' ?>><?= e(gmdate('M', gmmktime(0,0,0,$month,1,2000))) ?></option>
            <?php endforeach; ?>
        </select></label>
    </div>
    <div data-rule-section="per_period_sequence" hidden>
        <div class="workbench-fields">
            <?php foreach (range(1, 12) as $sequence): ?>
                <label data-rule-sequence="<?= e($sequence) ?>">Period <?= e($sequence) ?> due (MM-DD)
                    <input pattern="[0-9]{2}-[0-9]{2}" placeholder="07-31" value="<?= e($rule['dates'][$sequence] ?? '') ?>">
                </label>
            <?php endforeach; ?>
        </div>
        <p class="muted">The rule uses the first matching date on or after the period starts.</p>
    </div>
    <div data-rule-section="days_after_creation" hidden>
        <label>Days <input type="number" min="0" max="3650" value="<?= e($rule['days'] ?? 15) ?>" data-rule-key="days"></label>
    </div>
    <p class="workbench-rule-description" data-rule-preview></p>
</fieldset>
