import { wireApiForms } from './api-forms.js';
import { wireMentions } from './mentions.js';
import { wireTaskClientPicker } from './task-client-picker.js';
import { wireTaskPeriods } from './task-periods.js';
import { wireTaskTabs } from './task-tabs.js';

for (const dialog of document.querySelectorAll('[data-task-dialog]')) {
    if (!dialog.showModal) continue;

    const creating = dialog.dataset.taskDialog === 'create';
    const content = dialog.querySelector('[data-task-dialog-content]');
    const heading = dialog.querySelector('h2');
    let pending;
    let currentLink;
    let changed = false;

    async function load(preferredPanel = null) {
        pending?.abort();
        const request = new AbortController();
        pending = request;

        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        status.textContent = creating ? 'Loading task form…' : 'Loading task details…';
        const link = currentLink;
        const updating = !creating && Boolean(content.querySelector('[data-task-tabs]'));
        if (!updating) content.replaceChildren(status);

        const url = new URL(link.href);
        url.searchParams.set('fragment', '1');
        try {
            const response = await fetch(url, { signal: request.signal });
            if (response.redirected) {
                location.assign(response.url);
                return;
            }
            if (!response.ok) throw new Error('The task could not be loaded.');
            const html = await response.text();
            if (request.signal.aborted) return;

            const summaryScroll = content.scrollTop;
            const panelScroll = content.querySelector('[data-task-panel-viewport]')?.scrollTop ?? 0;
            content.innerHTML = html;
            wireApiForms(content);
            if (creating) {
                wireTaskPeriods(content);
                wireTaskClientPicker(content);
                content.querySelector('[data-client-search]')?.focus();
            } else {
                wireTaskTabs(content, preferredPanel);
                wireMentions(content);
                if (updating) {
                    content.scrollTop = summaryScroll;
                    const viewport = content.querySelector('[data-task-panel-viewport]');
                    if (viewport && preferredPanel) viewport.scrollTop = panelScroll;
                    content.querySelector('[role=tab][aria-selected=true]')?.focus({ preventScroll: true });
                }
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            status.textContent = 'The task could not be loaded.';
            const fallback = document.createElement('a');
            fallback.href = link.href;
            fallback.textContent = creating ? 'Open task form' : 'Open task details';
            if (updating) {
                status.className = 'auth-alert-error';
                status.append(' ', fallback);
                content.querySelector('[data-task-refresh-error]')?.remove();
                status.setAttribute('data-task-refresh-error', '');
                content.prepend(status);
            } else {
                content.append(fallback);
            }
        }
    }

    dialog.addEventListener('click', event => {
        if (event.target.closest('[data-task-dialog-cancel]')) dialog.close();
    });
    dialog.addEventListener('close', () => {
        pending?.abort();
        if (!creating) {
            content.replaceChildren();
            if (!changed) currentLink?.focus({ preventScroll: true });
        }
        if (changed) window.location.reload();
    });
    if (creating) {
        dialog.addEventListener('api-form:saved', event => {
            if (!event.target.matches('.task-create-form')) return;
            event.preventDefault();
            changed = true;
            if (dialog.open) dialog.close();
            else window.location.reload();
        });
    }
    dialog.addEventListener('task:refresh', event => {
        changed = true;
        load(event.detail ?? content.querySelector('[data-task-tab][aria-selected=true]')?.dataset.taskTab);
    });
    document.addEventListener('click', event => {
        const link = event.target.closest(creating ? '[data-task-create]' : '[data-task-open]');
        if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();

        currentLink = link;
        dialog.showModal();
        heading.focus({ preventScroll: true });
        if (!creating || !content.querySelector('form')) load();
    });
}
