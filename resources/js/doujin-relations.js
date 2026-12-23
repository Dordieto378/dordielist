export function initDoujinRelations(root = document) {
    const source = root.querySelector('[data-doujin-relation-options]');
    if (!source) return;
    const options = JSON.parse(source.textContent).map(option => ({ ...option, id: String(option.id) }));
    const byId = new Map(options.map(option => [option.id, option]));
    const normalize = value => String(value).normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase().trim();
    const pickers = [];

    root.querySelectorAll('[data-doujin-relation-picker]').forEach(group => {
        if (group.dataset.initialized) return;
        group.dataset.initialized = 'true';
        const name = group.dataset.doujinRelationPicker;
        const selected = new Set([...group.querySelectorAll('input[type="hidden"]')].map(input => input.value));
        const chips = group.querySelector('[data-relation-selected]');
        const menu = group.querySelector('[data-relation-menu]');
        const summary = group.querySelector('[data-relation-summary]');
        const search = group.querySelector('[data-relation-search]');
        const results = group.querySelector('[data-relation-results]');
        const empty = group.querySelector('[data-relation-empty]');

        const refreshSelection = () => {
            chips.replaceChildren();
            for (const id of selected) {
                const option = byId.get(id);
                if (!option) { selected.delete(id); continue; }
                const chip = document.createElement('span');
                chip.className = 'inline-flex max-w-full items-center gap-1 rounded bg-gray-100 px-2 py-1 text-sm text-gray-800';
                const title = document.createElement('span');
                title.className = 'min-w-0 break-words';
                title.textContent = option.title;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'shrink-0 px-1 text-red-600';
                remove.dataset.removeRelation = id;
                remove.setAttribute('aria-label', `Remove ${option.title}`);
                remove.textContent = '×';
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${name}[]`;
                input.value = id;
                chip.append(title, remove, input);
                chips.append(chip);
            }
            chips.classList.toggle('hidden', selected.size === 0);
            summary.textContent = selected.size ? `${selected.size} selected` : summary.dataset.placeholder;
            results.querySelectorAll('input').forEach(input => { input.checked = selected.has(input.value); });
        };

        const renderResults = () => {
            const words = normalize(search.value).split(/\s+/);
            const matches = options.filter(option => words.every(word => normalize(option.title).includes(word)));
            const fragment = document.createDocumentFragment();
            for (const option of matches) {
                const label = document.createElement('label');
                label.className = 'flex cursor-pointer items-start gap-2 rounded px-2 py-2 text-sm text-gray-800 hover:bg-gray-200';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.value = option.id;
                input.checked = selected.has(option.id);
                input.className = 'mt-1 h-4 w-4 shrink-0 accent-red-600';
                const title = document.createElement('span');
                title.className = 'min-w-0 break-words';
                title.textContent = option.title;
                label.append(input, title);
                fragment.append(label);
            }
            results.replaceChildren(fragment);
            empty.classList.toggle('hidden', matches.length > 0);
        };

        results.addEventListener('change', event => {
            const input = event.target;
            if (!input.matches('input[type="checkbox"]')) return;
            if (input.checked) {
                selected.add(input.value);
                for (const picker of pickers) {
                    if (picker.selected !== selected && picker.selected.delete(input.value)) picker.refreshSelection();
                }
            } else selected.delete(input.value);
            refreshSelection();
        });
        chips.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-relation]');
            if (!remove) return;
            const buttons = [...chips.querySelectorAll('button')];
            const index = buttons.indexOf(remove);
            selected.delete(remove.dataset.removeRelation);
            refreshSelection();
            const remaining = chips.querySelectorAll('button');
            (remaining[Math.min(index, remaining.length - 1)] ?? menu.querySelector('summary')).focus();
        });
        search.addEventListener('input', renderResults);
        menu.addEventListener('toggle', () => {
            if (menu.open) { renderResults(); search.focus(); }
        });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) {
                event.preventDefault();
                event.stopPropagation();
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
        root.addEventListener('click', event => {
            if (!menu.contains(event.target)) menu.open = false;
        });
        pickers.push({ selected, refreshSelection });
        refreshSelection();
    });
}
