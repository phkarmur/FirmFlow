const toggle = document.querySelector('[data-menu-toggle]');
const sidebar = document.querySelector('#workspace-menu');
const search = document.querySelector('[data-global-search]');

if (toggle && sidebar) {
    sidebar.dataset.enhanced = '';
    const narrow = window.matchMedia('(max-width: 63.99rem)');

    function setExpanded(isOpen) {
        toggle.setAttribute('aria-expanded', String(isOpen));
        toggle.setAttribute('aria-label', isOpen ? 'Close menu' : 'Open menu');
        sidebar.toggleAttribute('data-open', isOpen);
        if (narrow.matches) sidebar.inert = !isOpen;
    }

    setExpanded(false);
    narrow.addEventListener('change', () => {
        if (narrow.matches) {
            sidebar.inert = toggle.getAttribute('aria-expanded') !== 'true';
        } else {
            sidebar.inert = false;
            setExpanded(false);
        }
    });

    toggle.addEventListener('click', () => {
        const opening = toggle.getAttribute('aria-expanded') !== 'true';
        setExpanded(opening);
        if (opening) sidebar.querySelector('[data-menu-close]')?.focus({ preventScroll: true });
    });

    for (const button of document.querySelectorAll('[data-menu-close]')) {
        button.addEventListener('click', () => {
            setExpanded(false);
            toggle.focus();
        });
    }

    document.addEventListener('keydown', (event) => {
        if (!narrow.matches || toggle.getAttribute('aria-expanded') !== 'true') return;
        if (event.key === 'Escape') {
            setExpanded(false);
            toggle.focus();
        } else if (event.key === 'Tab') {
            const controls = [...sidebar.querySelectorAll('button, a[href]')].filter(node => node.getClientRects().length > 0);
            const first = controls[0];
            const last = controls.at(-1);
            if (!sidebar.contains(document.activeElement) || document.activeElement === (event.shiftKey ? first : last)) {
                event.preventDefault();
                (event.shiftKey ? last : first)?.focus();
            }
        }
    });
}

if (search) {
    document.addEventListener('keydown', (event) => {
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey
            && !document.activeElement?.matches('input, textarea, select, [contenteditable]')) {
            event.preventDefault();
            search.focus();
        }
    });
}
