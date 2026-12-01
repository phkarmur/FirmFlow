export function wireTaskPeriods(root = document) {
    const form = root.querySelector('[data-period-form]');
    if (!form) return;
    const type = form.elements.task_type;
    const year = form.elements.fy;
    const period = form.elements.period;
    let generation = 0;

    async function get(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Unable to load periods.');
        return response.json();
    }

    async function refresh(suggest) {
        const request = ++generation;
        period.disabled = true;
        const kind = type.selectedOptions[0]?.dataset.periodKind;
        period.replaceChildren(new Option(kind === 'none' ? 'Not needed for this type' : 'Select period…', ''));
        if (!type.value) return;

        try {
            const suggested = suggest
                ? await get(form.dataset.suggestUrl + '?' + new URLSearchParams({ task_type: type.value }))
                : null;
            if (request !== generation) return;
            if (suggested?.fy) year.value = suggested.fy.id;
            if (kind === 'none' || !year.value) return;

            const params = new URLSearchParams({ kind, fy_id: year.value, page_size: '25' });
            const response = await get(form.dataset.periodsUrl + '?' + params);
            if (request !== generation) return;
            for (const item of response.results) period.add(new Option(item.label, item.id));
            if (suggested?.period) period.value = suggested.period.id;
            period.disabled = false;
        } catch (error) {
            if (request === generation) form.querySelector('[data-form-status]').textContent = error.message;
        }
    }

    period.disabled = !type.value || !year.value;
    type.addEventListener('change', () => refresh(true));
    year.addEventListener('change', () => refresh(false));
}

wireTaskPeriods();
