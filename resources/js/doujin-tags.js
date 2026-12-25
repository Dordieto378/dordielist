import { initDoujinPickerMenu } from './doujin-picker-menu.js';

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
        const addLabel = add.querySelector('span');
        const empty = group.querySelector('[data-doujin-tag-empty]');
        const selected = new Map([...chips.querySelectorAll('input')].map(input => [input.value, input.parentElement.querySelector('span').textContent.trim()]));
        const available = () => options.filter(tag => String(tag.publisher_id) === publisher.value);
        const valueFor = tag => editing ? tag.name : String(tag.id);
        const emitChange = () => group.dispatchEvent(new CustomEvent('doujin-tags-change', { bubbles: true }));
        let activeRow = null;

        const setActiveRow = row => {
            activeRow?.removeAttribute('data-active');
            activeRow = row;
            if (!row) {
                search.removeAttribute('aria-activedescendant');
                return;
            }
            row.setAttribute('data-active', '');
            search.setAttribute('aria-activedescendant', row.querySelector('input').id);
            row.scrollIntoView({ block: 'nearest' });
        };

        const renderSelected = () => {
            chips.replaceChildren();
            for (const [value, name] of selected) {
                const chip = document.createElement('span');
                chip.className = 'doujin-picker-chip';
                const title = document.createElement('span');
                title.className = 'min-w-0 break-words';
                title.textContent = name;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'doujin-picker-remove';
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
            summary.classList.toggle('hidden', selected.size > 0);
            toggle.disabled = !publisher.value;
            summary.textContent = publisher.value ? 'Select Tags' : 'Choose a publisher first';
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
                label.className = 'doujin-picker-option';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.id = `${results.id}-${tag.id}`;
                input.value = valueFor(tag);
                input.dataset.tagName = tag.name;
                input.checked = selected.has(input.value);
                input.className = 'sr-only';
                const title = document.createElement('span');
                title.textContent = tag.name;
                label.append(input, title);
                fragment.append(label);
            }
            results.replaceChildren(fragment);
            if (editing) results.scrollTop = 0;
            const exists = tags.some(tag => normalize(tag.name) === normalize(query))
                || [...selected.values()].some(name => normalize(name) === normalize(query));
            add.classList.toggle('hidden', !editing || !query || exists || !publisher.value);
            addLabel.textContent = `Add "${query}"`;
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

        const close = initDoujinPickerMenu(root, group, { toggle, menu, search, renderResults });
        search.addEventListener('input', renderResults);
        if (editing) search.addEventListener('blur', () => setActiveRow(null));
        search.addEventListener('keydown', event => {
            if (event.isComposing) return;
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
        group.addEventListener('doujin-picker-load', event => {
            selected.clear();
            for (const name of event.detail) selected.set(name, name);
            search.value = '';
            setActiveRow(null);
            close();
            results.replaceChildren();
            renderSelected();
        });
        if (!publisher.value) selected.clear();
        renderSelected();
    });
}
