export function wireTaskClientPicker(root = document) {
    const picker = root.querySelector('[data-task-client-picker]');
    if (!picker) return;

    const select = picker.querySelector('select');
    const input = picker.querySelector('[data-client-search]');
    const list = picker.querySelector('[role=listbox]');
    const status = picker.querySelector('[data-picker-status]');
    const form = select.form;
    let timer;
    let request;
    let active = -1;

    select.closest('label').hidden = true;
    select.required = false;
    input.closest('label').hidden = false;
    input.required = true;

    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function choose(id, name) {
        if (![...select.options].some(option => option.value === id)) select.add(new Option(name, id));
        select.value = id;
        input.value = name;
        input.setCustomValidity('');
        status.textContent = '';
        close();
        input.focus();
    }

    async function search() {
        const controller = new AbortController();
        request = controller;
        const url = new URL(picker.dataset.clientUrl, window.location.href);
        url.search = new URLSearchParams({
            picker: 'true', is_active: 'true', is_blocked_for_new_tasks: 'false', search: input.value.trim(), page_size: '12',
        });
        status.textContent = 'Searching clients…';
        try {
            const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Could not search clients.');
            const data = await response.json();
            if (controller.signal.aborted || !input.isConnected) return;
            const options = data.results.map((client, index) => {
                const option = document.createElement('button');
                option.type = 'button';
                option.tabIndex = -1;
                option.id = list.id + '-' + index;
                option.setAttribute('role', 'option');
                option.textContent = client.name;
                option.addEventListener('pointerdown', event => event.preventDefault());
                option.addEventListener('click', () => choose(client.id, client.name));
                return option;
            });
            list.replaceChildren(...options);
            list.hidden = options.length === 0;
            input.setAttribute('aria-expanded', String(!list.hidden));
            status.textContent = options.length ? '' : 'No active client matches.';
        } catch (error) {
            if (error.name !== 'AbortError') status.textContent = 'Could not search clients. Try again.';
        }
    }

    input.addEventListener('input', () => {
        request?.abort();
        clearTimeout(timer);
        close();
        select.value = '';
        input.setCustomValidity(input.value.trim() ? 'Choose a client from the search results.' : '');
        status.textContent = '';
        if (input.value.trim()) timer = setTimeout(search, 250);
    });
    input.addEventListener('keydown', event => {
        if (list.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            list.children[active].click();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            active = active < 0 ? (direction === 1 ? 0 : list.children.length - 1) : (active + direction + list.children.length) % list.children.length;
            for (const [index, option] of [...list.children].entries()) option.setAttribute('aria-selected', String(index === active));
            input.setAttribute('aria-activedescendant', list.children[active].id);
            list.children[active].scrollIntoView({ block: 'nearest' });
        }
    });
    input.addEventListener('blur', () => {
        request?.abort();
        clearTimeout(timer);
        status.textContent = '';
        close();
    });
    form.addEventListener('reset', () => {
        input.setCustomValidity('');
        status.textContent = '';
        close();
    });
}

wireTaskClientPicker();
