const filter = document.querySelector('[data-client-filter]');
if (filter) {
    const directory = document.querySelector('[data-client-directory]');
    const status = document.querySelector('[data-directory-status]');
    const count = filter.querySelector('[data-client-count]');
    let pending;
    let timer;

    async function refresh(url) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        const endpoint = new URL(url);
        endpoint.searchParams.set('fragment', 'directory');
        directory.setAttribute('aria-busy', 'true');
        status.textContent = 'Loading clients directory…';
        try {
            const response = await fetch(endpoint, { signal: request.signal });
            if (response.redirected) return location.assign(response.url);
            if (!response.ok) throw new Error('Could not load clients.');
            const html = await response.text();
            if (request.signal.aborted) return;
            directory.innerHTML = html;
            const total = Number(directory.firstElementChild.dataset.directoryTotal);
            count.textContent = total + (total === 1 ? ' client' : ' clients');
            status.textContent = count.textContent;
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name === 'AbortError') return;
            status.classList.remove('visually-hidden');
            status.textContent = 'Could not load clients. Submit the filter to try again.';
        } finally {
            if (!request.signal.aborted) directory.removeAttribute('aria-busy');
        }
    }

    function filteredUrl() {
        const url = new URL(filter.action);
        for (const [key, value] of new FormData(filter)) {
            if (value.trim()) url.searchParams.set(key, value.trim());
        }
        return url;
    }

    filter.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(timer);
        refresh(filteredUrl());
    });
    filter.elements.search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => refresh(filteredUrl()), 350);
    });
    filter.elements.client_type.addEventListener('change', () => filter.requestSubmit());
    directory.addEventListener('click', event => {
        const link = event.target.closest('[data-directory-pagination] a');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        refresh(new URL(link.href));
    });
    document.addEventListener('workbench:refresh', event => {
        event.preventDefault();
        refresh(new URL(location.href));
    });
}

document.addEventListener('input', event => {
    const input = event.target;
    if (!input.matches('[data-uppercase], [data-client-pan]')) return;
    const cursor = input.selectionStart;
    input.value = input.value.toUpperCase();
    if (cursor !== null) input.setSelectionRange(cursor, cursor);
    if (input.hasAttribute('data-client-pan')) {
        const types = { P: 'individual', C: 'company', F: 'partnership', H: 'huf', T: 'trust', A: 'aop', B: 'aop' };
        const type = types[input.value[3]];
        if (type) input.form.elements.client_type.value = type;
    }
});

document.addEventListener('click', async event => {
    const button = event.target.closest('[data-reveal-reason], [data-copy-pan]');
    if (!button) return;
    if (button.hasAttribute('data-reveal-reason')) {
        button.form.elements.reason.value = button.dataset.revealReason;
        button.form.elements.reason.focus();
        return;
    }
    const result = button.closest('.workbench-pan-result');
    try {
        await navigator.clipboard.writeText(result.querySelector('output').textContent);
        result.querySelector('[role=status]').textContent = 'Copied';
    } catch {
        result.querySelector('[role=status]').textContent = 'Select the PAN above and copy it.';
    }
});
