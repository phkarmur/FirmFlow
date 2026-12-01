function wireClientPicker(picker) {
    const stored = picker.querySelector('[name=client_selection]');
    const mode = picker.querySelector('[data-selection-mode]');
    const group = picker.querySelector('[data-selection-group]');
    const groupId = group.querySelector('select');
    const list = picker.querySelector('[data-selection-list]');
    const search = list.querySelector('[data-client-search]');
    const results = list.querySelector('[data-client-results]');
    const status = list.querySelector('[data-client-status]');
    const chosen = list.querySelector('[data-chosen-clients]');
    const ids = new Set(stored.value.startsWith('list:') ? stored.value.slice(6, -1).split(',').filter(Boolean) : []);
    const names = new Map();
    let request;
    let timer;

    function sync() {
        group.hidden = mode.value !== 'group';
        list.hidden = mode.value !== 'list';
        groupId.required = !group.hidden;
        stored.value = mode.value === 'list' ? `list:[${[...ids].join(',')}]`
            : mode.value === 'group' ? 'group:' + groupId.value : 'all';

        chosen.replaceChildren(...Array.from(ids, id => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = (names.get(id) || id.slice(0, 8)) + ' ×';
            button.setAttribute('aria-label', 'Remove ' + (names.get(id) || id.slice(0, 8)));
            button.addEventListener('click', () => {
                ids.delete(id);
                const checkbox = list.querySelector(`input[data-client-id="${CSS.escape(id)}"]`);
                if (checkbox) checkbox.checked = false;
                sync();
                search.focus();
            });
            return button;
        }));
    }

    async function searchClients() {
        request?.abort();
        const controller = new AbortController();
        request = controller;
        const url = new URL(picker.dataset.clientUrl, location.href);
        url.search = new URLSearchParams({ is_active: 'true', page_size: '20', search: search.value });
        status.textContent = 'Looking up clients…';
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok) throw new Error('Client search failed.');
            const data = await response.json();
            if (controller.signal.aborted) return;
            results.replaceChildren(...data.results.map(client => {
                names.set(client.id, client.name);
                const label = document.createElement('label');
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.dataset.clientId = client.id;
                input.checked = ids.has(client.id);
                input.addEventListener('change', () => {
                    if (input.checked && ids.size >= 6) {
                        input.checked = false;
                        status.textContent = 'Choose up to six clients for this batch, or use a client group.';
                        return;
                    }
                    if (input.checked) ids.add(client.id);
                    else ids.delete(client.id);
                    status.textContent = '';
                    sync();
                });
                label.append(input, client.name);
                return label;
            }));
            status.textContent = data.results.length ? '' : 'No clients match.';
            sync();
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = 'Client search failed.';
        }
    }

    mode.addEventListener('change', () => {
        sync();
        if (mode.value === 'list') searchClients();
    });
    groupId.addEventListener('change', sync);
    search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(searchClients, 250);
    });
    sync();
    if (mode.value === 'list') searchClients();
}

for (const picker of document.querySelectorAll('[data-client-selection]')) wireClientPicker(picker);
document.addEventListener('workbench:ready', event => {
    for (const picker of event.target.querySelectorAll('[data-client-selection]')) wireClientPicker(picker);
});
