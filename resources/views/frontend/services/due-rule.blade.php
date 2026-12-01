@php
    $rule = $record?->default_due_rule ?? ($record ? [] : ['kind' => 'fixed_day_after_period_end', 'day' => 20, 'months_after' => 1]);
    $kind = ($rule['kind'] ?? null) === 'none' ? 'days_after_creation' : ($rule['kind'] ?? 'days_after_creation');
@endphp
<fieldset data-due-rule>
    <legend>Due date rule</legend>
    <input type="hidden" name="default_due_rule" data-json value="{{ json_encode((object) $rule) }}">
    <label>Due rule type
        <select data-rule-kind>
            @foreach (['fixed_day_after_period_end' => 'Day N of the month after the period ends', 'fixed_date' => 'Fixed date after the financial year ends', 'per_period_sequence' => 'Different date for each period', 'days_after_creation' => 'N days after the task is created'] as $value => $caption)
                <option value="{{ $value }}" @selected($kind === $value)>{{ $caption }}</option>
            @endforeach
        </select>
    </label>
    <div class="workbench-fields" data-rule-section="fixed_day_after_period_end" hidden>
        <label>Day of month <input type="number" min="1" max="31" value="{{ $kind === 'fixed_day_after_period_end' ? ($rule['day'] ?? 20) : 20 }}" data-rule-key="day"></label>
        <label>Months after period end <input type="number" min="0" max="12" value="{{ $rule['months_after'] ?? 1 }}" data-rule-key="months_after"></label>
    </div>
    <div class="workbench-fields" data-rule-section="fixed_date" hidden>
        <label>Day <input type="number" min="1" max="31" value="{{ $kind === 'fixed_date' ? ($rule['day'] ?? 31) : 31 }}" data-rule-key="day"></label>
        <label>Month <select data-rule-key="month">
            @foreach (range(1, 12) as $month)
                <option value="{{ $month }}" @selected(($rule['month'] ?? 7) === $month)>{{ \Carbon\CarbonImmutable::create(2000, $month, 1)->format('M') }}</option>
            @endforeach
        </select></label>
    </div>
    <div data-rule-section="per_period_sequence" hidden>
        <div class="workbench-fields">
            @foreach (range(1, 12) as $sequence)
                <label data-rule-sequence="{{ $sequence }}">Period {{ $sequence }} due (MM-DD)
                    <input pattern="[0-9]{2}-[0-9]{2}" placeholder="07-31" value="{{ $rule['dates'][$sequence] ?? '' }}">
                </label>
            @endforeach
        </div>
        <p class="muted">The rule uses the first matching date on or after the period starts.</p>
    </div>
    <div data-rule-section="days_after_creation" hidden>
        <label>Days <input type="number" min="0" max="3650" value="{{ $rule['days'] ?? 15 }}" data-rule-key="days"></label>
    </div>
    <p class="workbench-rule-description" data-rule-preview></p>
</fieldset>
