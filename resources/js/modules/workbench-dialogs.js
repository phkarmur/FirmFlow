import { wireApiForms } from './api-forms.js';
import { wireTabs } from './task-tabs.js';

function initialize(content, panel) {
    wireApiForms(content);
    wireTabs(content, panel, 'client');
    content.dispatchEvent(new CustomEvent('workbench:ready', { bubbles: true }));
}

async function load(dialog, url, panel) {
    const content = dialog.querySelector('[data-workbench-content]');
    const request = new AbortController();
    dialog.addEventListener('close', () => request.abort(), { once: true, signal: request.signal });
    const endpoint = new URL(url);
    endpoint.searchParams.set('fragment', '1');
    content.textContent = 'Loading…';
    content.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(endpoint, { signal: request.signal });
        if (response.redirected) return location.assign(response.url);
        if (!response.ok) throw new Error('Could not load this form.');
        const html = await response.text();
        if (request.signal.aborted) return;
        content.innerHTML = html;
        initialize(content, panel);
    } catch (error) {
        if (error.name === 'AbortError') return;
        const link = document.createElement('a');
        link.href = url;
        link.textContent = 'Open page';
        content.replaceChildren('Could not load this form. ', link);
    } finally {
        content.removeAttribute('aria-busy');
        request.abort();
    }
}

document.addEventListener('click', event => {
    const close = event.target.closest('[data-close-dialog]');
    if (close) {
        const dialog = close.closest('dialog[data-workbench-dialog]');
        if (dialog) dialog.close();
        else if (close.dataset.returnUrl) location.assign(close.dataset.returnUrl);
        return;
    }
    const trigger = event.target.closest('[data-open-dialog]');
    if (!trigger || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const dialog = document.getElementById(trigger.dataset.openDialog);
    if (!dialog?.showModal || dialog.open) return;
    event.preventDefault();

    const heading = dialog.querySelector('h2');
    const content = dialog.querySelector('[data-workbench-content]');
    if (trigger.dataset.dialogTitle) heading.textContent = trigger.dataset.dialogTitle;
    dialog.showModal();
    heading.focus();
    if (trigger.href) load(dialog, trigger.href);

    let changed = false;
    const lifecycle = new AbortController();
    dialog.addEventListener('workbench:changed', event => {
        changed = true;
        if (event.detail.close) dialog.close();
        else if (!event.detail.keepContent && trigger.href) load(dialog, trigger.href, event.detail.panel);
        else if (!event.detail.keepContent) location.reload();
    }, { signal: lifecycle.signal });
    dialog.addEventListener('close', () => {
        lifecycle.abort();
        if (trigger.href) content.replaceChildren();
        for (const form of content.querySelectorAll('[data-reset-on-close]')) {
            form.reset();
            form.querySelector('[data-form-status]').textContent = '';
        }
        if (changed) {
            const refreshed = document.dispatchEvent(new Event('workbench:refresh', { cancelable: true }));
            if (refreshed) location.reload();
        }
    }, { once: true });
});
