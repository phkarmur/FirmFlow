export function wireTabs(root = document, preferredPanel = null, prefix = 'task') {
    const section = root.querySelector(`[data-${prefix}-tabs]`);

    if (section) {
        const tabs = [...section.querySelectorAll(`[data-${prefix}-tab]`)];
        const panels = [...section.querySelectorAll(`[data-${prefix}-panel]`)];
        const nav = section.querySelector('nav');
        const viewport = section.querySelector('[data-task-panel-viewport]');
        nav.setAttribute('role', 'tablist');
        section.setAttribute('data-tabs-ready', '');

        function activate(tab, focus = false, remember = false) {
            const key = tab.getAttribute(`data-${prefix}-tab`);
            const changed = tab.getAttribute('aria-selected') !== 'true';
            for (const other of tabs) {
                const selected = other === tab;
                other.setAttribute('aria-selected', String(selected));
                other.tabIndex = selected ? 0 : -1;
            }
            for (const panel of panels) panel.hidden = panel.getAttribute(`data-${prefix}-panel`) !== key;
            if (viewport && changed) {
                viewport.scrollTop = 0;
                const strip = nav.getBoundingClientRect();
                const bounds = tab.getBoundingClientRect();
                if (bounds.left < strip.left) nav.scrollLeft += bounds.left - strip.left;
                if (bounds.right > strip.right) nav.scrollLeft += bounds.right - strip.right;
            }
            if (focus) tab.focus({ preventScroll: Boolean(viewport) });
            if (remember && section.hasAttribute('data-tab-history')) {
                const url = new URL(location.href);
                url.hash = prefix + '-panel-' + key;
                history.replaceState(null, '', url);
            }
        }

        for (const [index, tab] of tabs.entries()) {
            const key = tab.getAttribute(`data-${prefix}-tab`);
            const panel = panels.find(item => item.getAttribute(`data-${prefix}-panel`) === key);
            tab.id = prefix + '-tab-' + key;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', panel.id);
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', tab.id);
            tab.addEventListener('click', event => {
                event.preventDefault();
                activate(tab, false, true);
            });
            tab.addEventListener('keydown', event => {
                const position = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
                if (position === undefined) return;
                event.preventDefault();
                activate(tabs[position], true, true);
            });
        }
        const initial = preferredPanel || location.hash.slice(1).replace(prefix + '-panel-', '');
        activate(tabs.find(tab => tab.getAttribute(`data-${prefix}-tab`) === initial) ?? tabs[0]);
    }
}

export function wireTaskTabs(root = document, preferredPanel = null) {
    wireTabs(root, preferredPanel);
}

wireTaskTabs();
wireTabs(document, null, 'client');
