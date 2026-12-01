export function wireMentions(root = document) {
    for (const field of root.querySelectorAll('[data-mention-field]')) {
        const input = field.querySelector('textarea');
        const fallback = field.querySelector('.mention-picker-fallback');
        const candidates = [...fallback.querySelectorAll('option')];
        const suggestions = field.querySelector('[data-mention-suggestions]');
        let selected = 0;
        let active = [];
        let start = 0;

        fallback.hidden = true;
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', suggestions.id);
        suggestions.setAttribute('role', 'listbox');
        suggestions.setAttribute('aria-label', 'Matching staff');

        function close() {
            suggestions.hidden = true;
            input.removeAttribute('aria-activedescendant');
        }

        function choose(option) {
            input.setRangeText('@' + option.textContent.trim() + ' ', start, input.selectionStart, 'end');
            option.selected = true;
            close();
            input.focus();
        }

        function highlight() {
            for (const [index, button] of [...suggestions.children].entries()) {
                button.setAttribute('aria-selected', String(index === selected));
            }
            if (suggestions.children[selected]) {
                input.setAttribute('aria-activedescendant', suggestions.children[selected].id);
            }
        }

        input.addEventListener('input', () => {
            for (const candidate of candidates) {
                if (!input.value.includes('@' + candidate.textContent.trim())) candidate.selected = false;
            }
            const before = input.value.slice(0, input.selectionStart);
            const token = before.match(/(?:^|\s)@([\p{L}\p{N}._-]*)$/u);
            if (!token) return close();
            const query = token[1].toLocaleLowerCase();
            start = before.lastIndexOf('@');
            active = candidates.filter(option => option.textContent.toLocaleLowerCase().includes(query)).slice(0, 8);
            if (!active.length) return close();

            suggestions.replaceChildren(...active.map((option, index) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.tabIndex = -1;
                button.id = suggestions.id + '-' + index;
                button.setAttribute('role', 'option');
                button.textContent = option.textContent;
                button.addEventListener('pointerdown', event => event.preventDefault());
                button.addEventListener('click', () => choose(option));
                return button;
            }));
            suggestions.hidden = false;
            selected = 0;
            highlight();
        });

        input.addEventListener('keydown', event => {
            if (suggestions.hidden || !['Escape', 'Enter', 'ArrowDown', 'ArrowUp'].includes(event.key)) return;
            event.preventDefault();
            if (event.key === 'Escape') return close();
            if (event.key === 'Enter') return choose(active[selected]);
            selected = (selected + (event.key === 'ArrowDown' ? 1 : -1) + active.length) % active.length;
            highlight();
        });
        input.addEventListener('blur', close);
    }
}

wireMentions();
