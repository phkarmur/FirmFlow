<?php
$kind = $section->value;
$label = strtolower($section->label());
$url = $http->url('/api/v1/services/'.$kind.($record ? '/'.$record['id'] : '').'?include_inactive=true');
$back = $http->url($kind === 'compliance-calendar' ? '/services/calendar' : '/services');
$parent = $section->parentField();
$attributes = $inline ? ' data-reload' : ' data-workbench-close data-redirect="'.e($back).'"';
?>
<form class="settings-form" method="post" action="<?= e($url) ?>" data-api-form data-method="<?= $record ? 'PATCH' : 'POST' ?>"<?= $attributes ?>>
    <?php
    if ($parent && !$inline) {
        $name = ucwords(str_replace('_', ' ', $parent));
        $selected = $record[$parent] ?? $_GET['parent'] ?? null;
        $parents = array_column($catalog->rows($section->parent()), 'name', 'id');
        asort($parents);
        selectField($name, $parent, ['' => 'Choose '.strtolower($name)] + $parents,
            is_string($selected) ? $selected : null, ['required' => true]);
    }
    if ($kind === 'compliance-calendar') {
        inputField('Title', 'title', $record['title'] ?? null, ['maxlength' => 150, 'required' => true]);
        inputField('Code', 'code', $record['code'] ?? null, ['maxlength' => 30, 'required' => true]);
        inputField('Scope', 'scope', $record['scope'] ?? null, ['maxlength' => 150]);
        textField('Description', 'description', $record['description'] ?? null, ['maxlength' => 255]);
        inputField('Due day', 'due_day', $record['due_day'] ?? 1, ['type' => 'number', 'min' => 1, 'max' => 31, 'required' => true]);
        inputField('Warning days', 'warn_days', $record['warn_days'] ?? 2, ['type' => 'number', 'min' => 0, 'max' => 15, 'required' => true]);
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = gmdate('F', gmmktime(0,0,0,$month,1,2000));
        }
        selectField('Months (leave empty for every month)', 'due_months', $months, $record['due_months'] ?? [], ['multiple' => true, 'data-array' => true]);
    } elseif ($kind === 'todo-templates') {
        inputField('Checklist text', 'text', $record['text'] ?? null, ['maxlength' => 255, 'required' => true]);
        checkboxField('Mandatory', 'is_mandatory', $record['is_mandatory'] ?? false);
    } else {
        inputField('Name', 'name', $record['name'] ?? null, ['maxlength' => $kind === 'issue-labels' ? 100 : 150, 'required' => true]);
    }

    if ($kind === 'task-types') {
        inputField('Code', 'code', $record['code'] ?? null, ['maxlength' => 50]);
        $recurrences = \FirmFlow\ServiceCatalog::RECURRENCES;
        $periods = \FirmFlow\ServiceCatalog::PERIODS;
        selectField('Recurrence', 'recurrence', array_combine($recurrences, array_map(static fn ($value) => ucfirst(str_replace('_', ' ', $value)), $recurrences)), $record['recurrence'] ?? 'monthly');
        selectField('Period', 'period_kind', array_combine($periods, array_map('ucfirst', $periods)), $record['period_kind'] ?? 'month');
        selectField('Default priority', 'default_priority', ['normal' => 'Normal', 'high' => 'High'], $record['default_priority'] ?? 'normal');
        require __DIR__.'/catalog-due-rule.php';
        foreach ([
            'requires_fy' => ['Requires a financial year', true], 'requires_period' => ['Requires a period', true],
            'is_billable_default' => ['Billable by default', true], 'uses_assessment_year' => ['Uses assessment year', false],
            'allow_out_of_order_milestones' => ['Allow out-of-order milestones', false],
        ] as $field => [$caption, $default]) {
            checkboxField($caption, $field, $record[$field] ?? $default);
        }
    } elseif ($kind === 'milestones') {
        checkboxField('Completes the task', 'is_terminal', $record['is_terminal'] ?? false);
        $roles = \FirmFlow\ServiceCatalog::ROLES;
        $names = array_column($labels, 'name');
        selectField('Roles allowed to complete this milestone', 'can_be_completed_by', array_combine($roles, array_map('ucfirst', $roles)),
            $record['can_be_completed_by'] ?? [], ['multiple' => true, 'data-array' => true]);
        selectField('Issue labels to resolve on completion', 'auto_resolve_issue_labels', array_combine($names, $names),
            $record['auto_resolve_issue_labels'] ?? [], ['multiple' => true, 'data-array' => true]);
    } elseif ($kind === 'issue-labels') {
        checkboxField('Waiting on client', 'is_client_side', $record['is_client_side'] ?? false);
        checkboxField('Blocks completion', 'blocks_completion', $record['blocks_completion'] ?? true);
    }
    if (!in_array($kind, ['task-types','issue-labels'], true)) {
        inputField('Sort order', 'sort_order', $record['sort_order'] ?? (is_scalar($_GET['position'] ?? null) ? (int) $_GET['position'] : 0),
            ['type' => 'number', 'min' => 0, 'required' => true]);
    }
    if (!in_array($kind, ['milestones','todo-templates'], true)) {
        checkboxField('Active', 'is_active', $record['is_active'] ?? true);
    }
    actionEnd('Save '.$label);
    ?>
<?php if ($record && !$inline): ?>
    <form class="settings-form" method="post" action="<?= e($url) ?>" data-api-form data-method="DELETE" data-workbench-close data-redirect="<?= e($back) ?>" data-confirm="Delete this record?">
        <?php actionEnd('Delete '.$label, ['class' => 'secondary-link']); ?>
<?php endif; ?>
