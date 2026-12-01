const inbox = document.querySelector('[data-notifications]');

if (inbox) {
    const count = inbox.querySelector('[data-notification-count]');
    const list = inbox.querySelector('[data-notification-results]');
    const token = document.querySelector('meta[name=csrf-token]').content;

    async function call(url, method = 'GET') {
        const response = await fetch(url, { method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
        if (!response.ok) throw new Error('Unable to load notifications.');
        return response.json();
    }

    async function refreshCount() {
        try {
            const { unread_count: unread } = await call(inbox.dataset.unread);
            count.textContent = unread > 99 ? '99+' : unread;
            count.hidden = !unread;
        } catch {
            count.hidden = true;
        }
    }

    async function refreshList() {
        try {
            const { results } = await call(inbox.dataset.index + '?page_size=20');
            list.replaceChildren();
            if (!results.length) list.textContent = 'No notifications.';
            for (const item of results) {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'notification-item';
                row.dataset.unread = String(!item.is_read);
                const title = document.createElement('strong');
                title.textContent = item.title;
                const body = document.createElement('span');
                body.textContent = item.body;
                row.append(title, body);
                row.addEventListener('click', async () => {
                    try {
                        await call(inbox.dataset.index + '/' + item.id + '/mark_read', 'POST');
                        if (item.can_open) {
                            const link = item.task ? '/tasks/' + encodeURIComponent(item.task) : item.link;
                            const target = new URL(link, location.origin);
                            if (target.origin === location.origin) {
                                location.assign(target);
                                return;
                            }
                        }
                        await Promise.all([refreshList(), refreshCount()]);
                    } catch (error) {
                        list.textContent = error.message;
                    }
                });
                list.append(row);
            }
        } catch (error) {
            list.textContent = error.message;
        }
    }

    inbox.addEventListener('toggle', () => {
        if (inbox.open) refreshList();
    });
    inbox.querySelector('[data-notification-read-all]').addEventListener('click', async () => {
        try {
            await call(inbox.dataset.readAll, 'POST');
            await Promise.all([refreshList(), refreshCount()]);
        } catch (error) {
            list.textContent = error.message;
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && inbox.open) {
            inbox.open = false;
            inbox.querySelector('summary').focus();
        }
    });
    refreshCount();
    setInterval(refreshCount, 60000);
}
