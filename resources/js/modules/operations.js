const operationsSchedule = document.querySelector('[data-operations-schedule]');
if (operationsSchedule) {
    function showScheduleFields() {
        for (const section of operationsSchedule.querySelectorAll('[data-schedule-type]')) {
            section.hidden = section.dataset.scheduleType !== operationsSchedule.elements.type.value;
            section.disabled = section.hidden;
        }
    }
    operationsSchedule.elements.type.addEventListener('change', showScheduleFields);
    showScheduleFields();
}
