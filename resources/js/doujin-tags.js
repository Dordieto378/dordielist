export function initDoujinTags(root = document) {
    const normalize = value => String(value).normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase().trim();
    root.querySelectorAll('[data-doujin-tags-mode]').forEach(group => {
        if (group.dataset.initialized) return;
        group.dataset.initialized = 'true';
        const editing = group.dataset.doujinTagsMode === 'edit';
        const publisher = root.getElementById(group.dataset.publisherInput);
        const options = JSON.parse(group.querySelector('[data-doujin-tag-options]').textContent);
        const chips = group.querySelector('[data-doujin-tag-selected]');
        const toggle = group.querySelector('[data-doujin-tag-toggle]');
        const summary = group.querySelector('[data-doujin-tag-summary]');
        const menu = group.querySelector('[data-doujin-tag-menu]');
        const search = group.querySelector('[data-doujin-tag-search]');
        const results = group.querySelector('[data-doujin-tag-results]');
        const add = group.querySelector('[data-add-doujin-tag]');
        const empty = group.querySelector('[data-doujin-tag-empty]');
        const selected = new Map([...chips.querySelectorAll('input')].map(input => [input.value, input.parentElement.querySelector('span').textContent.trim()]));
        const available = () => options.filter(tag => String(tag.publisher_id) === publisher.value);
        const valueFor = tag => editing ? tag.name : String(tag.id);
        const emitChange = () => group.dispatchEvent(new CustomEvent('doujin-tags-change', { bubbles: true }));
        const close = () => { menu.classList.add('hidden'); toggle.setAttribute('aria-expanded', 'false'); };
        const highlight = ['bg-red-50', 'ring-1', 'ring-inset', 'ring-red-600'];
        let activeRow = null;

        const setActiveRow = row => {
            activeRow?.classList.remove(...highlight);
            activeRow = row;
            if (!row) {
                search.removeAttribute('aria-activedescendant');
                return;
            }
            row.classList.add(...highlight);
            search.setAttribute('aria-activedescendant', row.querySelector('input').id);
            row.scrollIntoView({ block: 'nearest' });
        };

        const renderSelected = () => {
            chips.replaceChildren();
            for (const [value, name] of selected) {
                const chip = document.createElement('span');
                chip.className = 'inline-flex max-w-full items-center gap-1 rounded bg-gray-100 px-2 py-1 text-sm text-gray-800';
                const title = document.createElement('span');
                title.className = 'min-w-0 break-words';
                title.textContent = name;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'shrink-0 px-1 text-red-600';
                remove.dataset.removeDoujinTag = value;
                remove.setAttribute('aria-label', `Remove ${name}`);
                remove.textContent = '\u00d7';
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = `${group.dataset.inputName}[]`;
                input.value = value;
                chip.append(title, remove, input);
                chips.append(chip);
            }
            chips.classList.toggle('hidden', selected.size === 0);
            toggle.disabled = !publisher.value;
            summary.textContent = !publisher.value ? 'Choose a publisher first' : selected.size ? `${selected.size} selected` : 'Select Tags';
            results.querySelectorAll('input').forEach(input => { input.checked = selected.has(input.value); });
        };

        const renderResults = () => {
            if (activeRow) setActiveRow(null);
            const query = search.value.trim();
            const words = normalize(query).split(/\s+/);
            const tags = available();
            const matches = tags.filter(tag => words.every(word => normalize(tag.name).includes(word)));
            const fragment = document.createDocumentFragment();
            for (const tag of matches) {
                const label = document.createElement('label');
                label.className = 'flex cursor-pointer items-start gap-2 rounded px-2 py-2 text-sm text-gray-800 hover:bg-gray-100';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.id = `${results.id}-${tag.id}`;
                input.value = valueFor(tag);
                input.dataset.tagName = tag.name;
                input.checked = selected.has(input.value);
                input.className = 'mt-1 h-4 w-4 shrink-0 accent-red-600';
                const title = document.createElement('span');
                title.className = 'min-w-0 break-words';
                title.textContent = tag.name;
                label.append(input, title);
                fragment.append(label);
            }
            results.replaceChildren(fragment);
            if (editing) results.scrollTop = 0;
            const exists = tags.some(tag => normalize(tag.name) === normalize(query))
                || [...selected.values()].some(name => normalize(name) === normalize(query));
            add.classList.toggle('hidden', !editing || !query || exists || !publisher.value);
            add.textContent = `Add "${query}"`;
            empty.classList.toggle('hidden', matches.length > 0);
            empty.textContent = query ? 'No matching tags.' : editing ? 'Type a tag name to add one.' : 'No tags for this publisher yet.';
        };

        const addTag = (query = search.value.trim()) => {
            if (!editing || !publisher.value || !query) return;
            const known = available().find(tag => normalize(tag.name) === normalize(query));
            const name = known?.name ?? query;
            const alreadySelected = [...selected.values()].some(tag => normalize(tag) === normalize(name));
            if (!alreadySelected) selected.set(name, name);
            search.value = '';
            renderSelected();
            renderResults();
            if (!alreadySelected) emitChange();
            search.focus();
        };

        toggle.addEventListener('click', () => {
            if (toggle.disabled) return;
            if (!menu.classList.contains('hidden')) { close(); return; }
            renderResults();
            menu.classList.remove('hidden');
            toggle.setAttribute('aria-expanded', 'true');
            search.focus();
        });
        search.addEventListener('input', renderResults);
        if (editing) search.addEventListener('blur', () => setActiveRow(null));
        search.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (event.key === 'Enter') event.preventDefault();
            if (!editing) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                setActiveRow(event.key === 'ArrowDown'
                    ? activeRow?.nextElementSibling ?? results.firstElementChild
                    : activeRow?.previousElementSibling ?? results.lastElementChild);
            } else if (event.key === 'Enter') {
                addTag(activeRow?.querySelector('input').value);
            }
        });
        add.addEventListener('click', () => addTag());
        results.addEventListener('change', event => {
            const input = event.target;
            if (!input.matches('input[type="checkbox"]')) return;
            if (input.checked) selected.set(input.value, input.dataset.tagName);
            else selected.delete(input.value);
            renderSelected();
            emitChange();
        });
        chips.addEventListener('click', event => {
            const remove = event.target.closest('[data-remove-doujin-tag]');
            if (!remove) return;
            selected.delete(remove.dataset.removeDoujinTag);
            renderSelected();
            renderResults();
            emitChange();
            toggle.focus();
        });
        publisher.addEventListener('change', () => {
            selected.clear();
            search.value = '';
            close();
            renderSelected();
            renderResults();
            emitChange();
        });
        group.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !menu.classList.contains('hidden')) {
                event.preventDefault();
                event.stopPropagation();
                close();
                toggle.focus();
            }
        });
        root.addEventListener('click', event => { if (!group.contains(event.target)) close(); });
        if (!publisher.value) selected.clear();
        renderSelected();
    });
}
