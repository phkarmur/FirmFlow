// Bell popover: unread badge (polled), recent notifications, mark read, open the task.
const inbox = document.querySelector('[data-notifications]');

if (inbox) {
    const summary = inbox.querySelector('summary');
    const count = inbox.querySelector('[data-notification-count]');
    const fresh = inbox.querySelector('[data-notification-new]');
    const readAll = inbox.querySelector('[data-notification-read-all]');
    const list = inbox.querySelector('[data-notification-results]');
    const icons = inbox.querySelector('template[data-notification-icons]');
    const token = document.querySelector('meta[name=csrf-token]').content;
    const basePath = inbox.dataset.basePath ?? '';
    let unread = 0;
    let loaded = false;

    const KIND_ICON = {
        mentioned: 'mention',
        task_assigned: 'assigned', task_reassigned: 'assigned', role_granted: 'assigned',
        task_pickup: 'pickup',
        blocked: 'alert', issue_raised: 'alert', overdue: 'alert', due_today: 'alert', task_deleted: 'alert',
    };

    async function call(url, method = 'GET') {
        const response = await fetch(url, { method, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
        if (!response.ok) throw new Error('Could not load notifications.');
        return response.json();
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function glyph(name) {
        const source = icons?.content.querySelector(`[data-icon="${name}"]`);
        return source ? source.cloneNode(true) : el('span');
    }

    function setUnread(value) {
        unread = Math.max(0, value);
        count.textContent = unread > 9 ? '9+' : String(unread);
        count.hidden = unread === 0;
        summary.setAttribute('aria-label', unread ? `Notifications, ${unread} unread` : 'Notifications');
        fresh.textContent = `${unread} new`;
        fresh.hidden = unread === 0;
        readAll.hidden = unread === 0;
    }

    function ago(iso) {
        const date = new Date(iso);
        if (Number.isNaN(date.getTime())) return '';
        const minutes = Math.floor((Date.now() - date.getTime()) / 60000);
        if (minutes < 1) return 'Just now';
        if (minutes < 60) return `${minutes}m ago`;
        const hours = Math.floor(minutes / 60);
        if (hours < 24) return `${hours}h ago`;
        const days = Math.floor(hours / 24);
        if (days < 7) return `${days}d ago`;
        return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function sameOrigin(path) {
        const link = path.startsWith('/') && !path.startsWith('//') ? basePath + path : path;
        const target = new URL(link, location.origin);
        return target.origin === location.origin ? target : null;
    }

    function openTask(id) {
        const href = basePath + '/tasks/' + encodeURIComponent(id);
        // Pages with the task modal (dashboard, task list) open it through the delegated [data-task-open] handler.
        if (document.querySelector('dialog[data-task-dialog=detail]')) {
            let opener = document.querySelector('a[data-notification-task-opener]');
            if (!opener) {
                opener = el('a');
                opener.hidden = true;
                opener.setAttribute('data-task-open', '');
                opener.setAttribute('data-notification-task-opener', '');
                document.body.append(opener);
            }
            opener.href = href;
            opener.click();
            return;
        }
        location.assign(href);
    }

    function showError(message) {
        const alert = el('div', 'ff-alert ff-alert-error notification-error');
        alert.setAttribute('role', 'alert');
        alert.append(el('span', '', message));
        list.prepend(alert);
    }

    function row(item) {
        const blocked = Boolean(item.task) && item.can_open === false;
        const node = el('button', 'notification-item');
        node.type = 'button';
        node.dataset.unread = String(!item.is_read);
        if (blocked) node.dataset.locked = 'true';

        const kind = KIND_ICON[item.kind] ?? 'message';
        const iconBox = el('span', 'notification-kind');
        iconBox.dataset.kind = kind;
        iconBox.append(glyph(kind));

        const text = el('span', 'notification-text');
        const top = el('span', 'notification-top');
        top.append(el('strong', '', item.title), el('time', '', ago(item.created_at)));
        top.lastChild.dateTime = item.created_at;
        text.append(top);
        if (item.body) text.append(el('span', 'notification-body', item.body));
        if (item.task_number && blocked) {
            const note = el('span', 'notification-note');
            note.append(el('b', '', item.task_number), ' · You no longer have access to this task.');
            text.append(note);
        } else if (item.task_number) {
            const chip = el('span', 'notification-task', item.task_number);
            chip.append(glyph('external'));
            text.append(chip);
        }
        node.append(iconBox, text);
        if (!item.is_read) node.append(el('span', 'notification-dot'));

        node.addEventListener('click', async () => {
            if (!item.is_read) {
                try {
                    await call(inbox.dataset.index + '/' + item.id + '/mark_read', 'POST');
                    item.is_read = true;
                    node.dataset.unread = 'false';
                    node.querySelector('.notification-dot')?.remove();
                    setUnread(unread - 1);
                } catch {
                    // Opening still works when only the read mark failed.
                }
            }
            if (!item.task && item.link) {
                const target = sameOrigin(item.link);
                if (target) {
                    inbox.open = false;
                    location.assign(target);
                }
                return;
            }
            if (item.task && item.can_open !== false) {
                inbox.open = false;
                openTask(item.task);
            }
        });
        return node;
    }

    async function refreshCount() {
        try {
            const { unread_count: value } = await call(inbox.dataset.unread);
            setUnread(value);
        } catch {
            count.hidden = true;
        }
    }

    async function refreshList() {
        if (!loaded) list.replaceChildren(el('p', 'notification-loading', 'Loading notifications…'));
        try {
            const { results } = await call(inbox.dataset.index + '?page_size=20');
            loaded = true;
            list.replaceChildren();
            if (!results.length) {
                const empty = el('div', 'notification-empty');
                empty.append(glyph('caught-up'), el('strong', '', 'All caught up!'), el('span', '', 'No notifications right now.'));
                list.append(empty);
            }
            for (const item of results) list.append(row(item));
            refreshCount();
        } catch (error) {
            if (!loaded) list.replaceChildren();
            showError(error.message);
        }
    }

    inbox.addEventListener('toggle', () => {
        if (inbox.open) refreshList();
    });
    readAll.addEventListener('click', async () => {
        readAll.setAttribute('aria-busy', 'true');
        try {
            await call(inbox.dataset.readAll, 'POST');
            for (const node of list.querySelectorAll('.notification-item[data-unread=true]')) {
                node.dataset.unread = 'false';
                node.querySelector('.notification-dot')?.remove();
            }
            setUnread(0);
            refreshList();
        } catch {
            showError('Could not mark the notifications as read.');
        } finally {
            readAll.removeAttribute('aria-busy');
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (inbox.open && !inbox.contains(event.target)) inbox.open = false;
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && inbox.open) {
            inbox.open = false;
            summary.focus();
        }
    });
    refreshCount();
    setInterval(() => {
        if (!document.hidden) refreshCount();
    }, 45000);
}
