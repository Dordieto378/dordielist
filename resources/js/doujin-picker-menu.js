export function initDoujinPickerMenu(root, group, { toggle, menu, search, renderResults }) {
    const isOpen = () => !menu.classList.contains('hidden');
    const close = () => {
        menu.classList.add('hidden');
        toggle.setAttribute('aria-expanded', 'false');
    };

    toggle.addEventListener('click', () => {
        if (isOpen()) {
            close();
            return;
        }
        renderResults();
        menu.classList.remove('hidden');
        toggle.setAttribute('aria-expanded', 'true');
        search.focus();
    });

    search.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
    });

    group.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !isOpen()) return;
        event.preventDefault();
        event.stopPropagation();
        close();
        toggle.focus();
    });

    root.addEventListener('click', event => {
        if (!group.contains(event.target)) close();
    });

    return close;
}
