import { wireTabs } from './task-tabs.js';
import { apiFormError } from './api-forms.js';

wireTabs(document, null, 'catalog');

function wireDueRules(root) {
    for (const editor of root.querySelectorAll('[data-due-rule]')) {
        const kind = editor.querySelector('[data-rule-kind]');
        const period = editor.closest('form').elements.period_kind;
        const ruleInput = editor.querySelector('[name=default_due_rule]');
        const preview = editor.querySelector('[data-rule-preview]');

        function sync(event) {
            const rule = { kind: kind.value };
            for (const section of editor.querySelectorAll('[data-rule-section]')) {
                section.hidden = section.dataset.ruleSection !== kind.value;
                for (const input of section.querySelectorAll('input, select')) input.disabled = section.hidden;
                if (section.hidden) continue;
                for (const field of section.querySelectorAll('[data-rule-key]')) {
                    rule[field.dataset.ruleKey] = Number(field.value);
                }
                if (kind.value === 'per_period_sequence') {
                    const counts = { month: 12, quarter: 4, half: 2, year: 1, none: 1 };
                    rule.dates = {};
                    for (const label of section.querySelectorAll('[data-rule-sequence]')) {
                        const input = label.querySelector('input');
                        label.hidden = Number(label.dataset.ruleSequence) > counts[period.value];
                        input.disabled = label.hidden;
                        if (!label.hidden && input.value) rule.dates[label.dataset.ruleSequence] = input.value;
                    }
                }
            }
            if (event) ruleInput.value = JSON.stringify(rule);
            preview.textContent = ({
                days_after_creation: () => rule.days + ' days after the task is created',
                fixed_date: () => 'Day ' + rule.day + ' of month ' + rule.month + ' after the financial year ends',
                fixed_day_after_period_end: () => 'Day ' + rule.day + ', ' + rule.months_after + ' month(s) after the period ends',
                per_period_sequence: () => 'Different due dates by period',
            })[kind.value]();
        }

        editor.addEventListener('input', sync);
        period.addEventListener('change', sync);
        sync();
    }
}

wireDueRules(document);
document.addEventListener('workbench:ready', event => wireDueRules(event.target));

document.addEventListener('change', async event => {
    const toggle = event.target.closest('[data-calendar-toggle]');
    if (!toggle) return;
    const row = toggle.closest('.calendar-event-row');
    const status = row.querySelector('[data-calendar-status]');
    toggle.disabled = true;
    status.classList.remove('auth-alert-error');
    status.textContent = 'Saving…';
    try {
        const response = await fetch(toggle.dataset.calendarToggle, {
            method: 'PATCH',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ is_active: toggle.checked }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(apiFormError(data));
        toggle.checked = data.is_active;
        row.dataset.calendarActive = data.is_active ? '1' : '0';
        status.textContent = 'Visibility saved.';
    } catch (error) {
        toggle.checked = row.dataset.calendarActive === '1';
        status.textContent = error.message;
        status.classList.add('auth-alert-error');
    } finally {
        toggle.disabled = false;
    }
});
