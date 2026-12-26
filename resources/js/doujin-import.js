const chunkSize = 8 * 1024 * 1024;

export function buildDoujinQueue(files) {
    const entries = [];
    let ignored = 0;

    for (const file of files) {
        if (!file.name.toLowerCase().endsWith('.zip')) {
            ignored++;
            continue;
        }

        const relativePath = (file.webkitRelativePath || '').replace(/\\/g, '/');
        const parts = relativePath.split('/');
        if (parts.length !== 3 || parts.some(part => !part.trim() || ['.', '..'].includes(part) || /[\x00-\x1f:]/.test(part))) {
            throw new Error('Choose the outer folder containing author folders, with ZIP files directly inside each author folder.');
        }

        const title = file.name.slice(0, -4).trim();
        const author = parts[1].trim();
        if (parts[2] !== file.name || !title || Array.from(title).length > 255 || Array.from(author).length > 255) {
            throw new Error('Each ZIP needs a title and author name of up to 255 characters.');
        }

        entries.push({ file, relativePath, title, author, status: 'pending', message: 'Ready', progress: 0 });
    }

    if (!entries.length) {
        throw new Error('No ZIP files found. Select a folder containing author folders with doujin ZIP files.');
    }

    entries.sort((left, right) => left.relativePath.localeCompare(right.relativePath, undefined, { numeric: true, sensitivity: 'base' }));
    return { entries, ignored };
}

async function readResponse(response) {
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(payload.message || 'Upload failed. Please retry this ZIP.');
        error.status = response.status;
        throw error;
    }
    return payload;
}

export async function importDoujinQueue(entries, { chunkUrl, completeUrl, token, onUpdate = () => {}, request = fetch }) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
    };

    for (const entry of entries) {
        if (entry.status === 'added' || entry.status === 'skipped') continue;
        entry.status = 'uploading';
        entry.message = 'Uploading...';
        entry.progress = 0;
        onUpdate(entry);

        try {
            entry.session ??= {
                uploadId: globalThis.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`,
                totalChunks: Math.max(1, Math.ceil(entry.file.size / chunkSize)),
                uploadedChunks: 0,
            };
            const session = entry.session;
            for (let index = session.uploadedChunks; index < session.totalChunks; index++) {
                const body = new FormData();
                body.append('upload_id', session.uploadId);
                body.append('chunk_index', String(index));
                body.append('total_chunks', String(session.totalChunks));
                body.append('archive_chunk', entry.file.slice(index * chunkSize, (index + 1) * chunkSize), `${entry.file.name}.part${index}`);
                await readResponse(await request(chunkUrl, { method: 'POST', headers, body }));
                session.uploadedChunks = index + 1;
                entry.progress = 0.9 * session.uploadedChunks / session.totalChunks;
                entry.message = `Uploading ${Math.round(session.uploadedChunks / session.totalChunks * 100)}%`;
                onUpdate(entry);
            }

            entry.status = 'importing';
            entry.message = 'Importing...';
            entry.progress = 0.95;
            onUpdate(entry);
            const body = new FormData();
            body.append('upload_id', session.uploadId);
            body.append('total_chunks', String(session.totalChunks));
            body.append('original_name', entry.file.name);
            body.append('relative_path', entry.relativePath);
            if (entry.metadata) {
                const { title, existingAuthor, newAuthor, publisher, description, tags, prequels, sequels, listStatus } = entry.metadata;
                body.append('title_english', title);
                if (newAuthor) body.append('new_author[]', newAuthor);
                else body.append('existing_author', existingAuthor);
                body.append('publisher_id', publisher);
                body.append('description', description);
                if (listStatus) body.append('list_status', listStatus);
                for (const tag of tags) body.append('tags[]', tag);
                for (const id of prequels) body.append('prequels[]', id);
                for (const id of sequels) body.append('sequels[]', id);
            }
            const result = await readResponse(await request(completeUrl, { method: 'POST', headers, body }));
            entry.status = result.skipped ? 'skipped' : 'added';
            entry.message = result.skipped ? 'Already added' : 'Added';
            entry.session = null;
            entry.progress = 1;
        } catch (error) {
            if (entry.status === 'importing') entry.session = null;
            entry.status = 'failed';
            entry.message = error instanceof Error ? error.message : 'Upload failed. Please retry this ZIP.';
            entry.progress = 1;
            if ([401, 403, 419].includes(error.status)) {
                onUpdate(entry);
                break;
            }
        }
        onUpdate(entry);
    }
}

export function initDoujinImport() {
    const modal = document.getElementById('addDoujinModal');
    if (!modal) return;
    const form = document.getElementById('addDoujinForm');
    const folderInput = document.getElementById('doujinFolderInput');
    const submit = document.getElementById('submitAddDoujinBtn');
    const cancel = document.getElementById('cancelAddDoujinModal');
    const close = document.getElementById('closeAddDoujinModal');
    const errorBox = document.getElementById('addDoujinInlineError');
    const progress = document.getElementById('doujinImportProgress');
    const progressBar = document.getElementById('doujinImportProgressBar');
    const status = document.getElementById('doujinImportStatus');
    const preview = document.getElementById('doujinImportPreview');
    const rows = document.getElementById('doujinImportFiles');
    const editor = document.getElementById('doujinImportEditor');
    const editorHeading = document.getElementById('doujinImportEditorHeading');
    const titleInput = editor.querySelector('[name="title_english"]');
    const authorSelect = editor.querySelector('[name="author"]');
    const newAuthorInput = editor.querySelector('[name="new_author"]');
    const publisherSelect = editor.querySelector('[name="publisher_id"]');
    const descriptionInput = editor.querySelector('[name="description"]');
    const listSelect = editor.querySelector('[name="list_status"]');
    const tagPicker = editor.querySelector('[data-doujin-tags-mode]');
    const prequelPicker = editor.querySelector('[data-doujin-relation-picker="prequels"]');
    const sequelPicker = editor.querySelector('[data-doujin-relation-picker="sequels"]');
    let entries = [];
    let activeEntry = null;
    let busy = false;
    let hasChanges = false;
    let previousFocus;

    const showError = message => {
        errorBox.textContent = message;
        errorBox.classList.toggle('hidden', !message);
    };
    const canEdit = entry => ['pending', 'failed'].includes(entry.status);
    const syncAuthorSelection = () => {
        const addingAuthor = Boolean(newAuthorInput.value.trim());
        authorSelect.disabled = addingAuthor;
        authorSelect.required = !addingAuthor;
    };
    const loadPicker = (picker, values) => picker.dispatchEvent(new CustomEvent('doujin-picker-load', { detail: values }));

    const readDetails = () => {
        const data = new FormData(form);
        return {
            title: titleInput.value.trim(),
            existingAuthor: authorSelect.value,
            newAuthor: newAuthorInput.value.trim(),
            publisher: publisherSelect.value,
            description: descriptionInput.value.trim(),
            listStatus: listSelect.value,
            tags: data.getAll('tags[]'),
            prequels: data.getAll('prequels[]'),
            sequels: data.getAll('sequels[]'),
        };
    };

    const writeDetails = (draft = {}) => {
        titleInput.value = draft.title ?? '';
        authorSelect.value = draft.existingAuthor ?? '';
        newAuthorInput.value = draft.newAuthor ?? '';
        publisherSelect.value = draft.publisher ?? '';
        descriptionInput.value = draft.description ?? '';
        listSelect.value = draft.listStatus ?? 'PLANNING';
        syncAuthorSelection();
        loadPicker(tagPicker, draft.tags ?? []);
        loadPicker(prequelPicker, draft.prequels ?? []);
        loadPicker(sequelPicker, draft.sequels ?? []);
    };

    const saveDetails = () => {
        if (!activeEntry || !canEdit(activeEntry)) return;
        activeEntry.metadata = readDetails();
        activeEntry.titleButton.textContent = activeEntry.metadata.title || activeEntry.title;
        activeEntry.authorCell.textContent = activeEntry.metadata.newAuthor || activeEntry.metadata.existingAuthor || activeEntry.author;
    };

    const selectEntry = (entry, firstDraft = null) => {
        if (busy || !canEdit(entry) || activeEntry === entry) return;
        saveDetails();
        activeEntry?.titleButton.setAttribute('aria-pressed', 'false');
        activeEntry = entry;
        entry.titleButton.setAttribute('aria-pressed', 'true');
        editorHeading.textContent = `Details for ${entry.file.name}`;

        const folderAuthor = [...authorSelect.options].find(option => option.value.toLowerCase() === entry.author.toLowerCase());
        const hasDraftAuthor = firstDraft?.existingAuthor || firstDraft?.newAuthor;
        writeDetails(entry.metadata ?? {
            ...firstDraft,
            title: firstDraft?.title || entry.title,
            existingAuthor: hasDraftAuthor ? firstDraft.existingAuthor : (folderAuthor?.value ?? ''),
            newAuthor: hasDraftAuthor ? firstDraft.newAuthor : (folderAuthor ? '' : entry.author),
        });
        editor.disabled = false;
        editor.classList.remove('hidden');
        saveDetails();
    };

    const updateControls = () => {
        const remaining = entries.filter(canEdit);
        const retry = remaining.some(entry => entry.status === 'failed');
        submit.disabled = busy || !remaining.length;
        submit.textContent = busy ? 'Importing...' : remaining.length
            ? `${retry ? 'Retry' : 'Add'} ${remaining.length} ${retry ? (remaining.length === 1 ? 'ZIP' : 'ZIPs') : (remaining.length === 1 ? 'Doujin' : 'Doujins')}` : 'Add Doujins';
        folderInput.disabled = busy;
        close.disabled = busy;
        cancel.disabled = busy;
        cancel.textContent = hasChanges ? 'Done' : 'Cancel';
        const finished = activeEntry !== null && !canEdit(activeEntry);
        editor.disabled = busy || finished;
        editor.classList.toggle('hidden', !busy && finished);
        for (const entry of entries) entry.titleButton.disabled = busy || !canEdit(entry);
    };
    const setOpen = open => {
        if (busy) return;
        if (!open && hasChanges) {
            window.location.reload();
            return;
        }
        modal.classList.toggle('hidden', !open);
        document.body.classList.toggle('overflow-hidden', open);
        if (open) {
            previousFocus = document.activeElement;
            folderInput.focus();
        } else {
            previousFocus?.focus();
        }
    };
    const updateEntry = entry => {
        entry.statusCell.textContent = entry.message;
        entry.statusCell.classList.toggle('text-red-600', entry.status === 'failed');
        entry.statusCell.classList.toggle('text-emerald-700', ['added', 'skipped'].includes(entry.status));
        if (['added', 'skipped'].includes(entry.status)) hasChanges = true;
        const done = entries.filter(item => ['added', 'skipped', 'failed'].includes(item.status)).length;
        status.textContent = `${done} of ${entries.length} processed. ${entry.metadata?.title || entry.title}: ${entry.message}`;
        progressBar.value = Math.round(entries.reduce((sum, item) => sum + item.progress, 0) / entries.length * 100);
    };

    document.getElementById('openAddDoujinModal')?.addEventListener('click', () => setOpen(true));
    close.addEventListener('click', () => setOpen(false));
    cancel.addEventListener('click', () => setOpen(false));
    newAuthorInput.addEventListener('input', syncAuthorSelection);
    modal.addEventListener('click', event => {
        if (event.target === modal) setOpen(false);
    });
    modal.addEventListener('keydown', event => {
        if (event.key === 'Escape') setOpen(false);
        if (event.key === 'Tab') {
            const controls = [...modal.querySelectorAll('button, input:not([type="hidden"]), select, textarea')]
                .filter(control => !control.matches(':disabled') && control.getClientRects().length);
            const first = controls[0];
            const last = controls[controls.length - 1];
            if ((event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault();
                (event.shiftKey ? last : first)?.focus();
            }
        }
    });
    folderInput.addEventListener('change', () => {
        const firstDraft = activeEntry ? null : readDetails();
        entries = [];
        activeEntry = null;
        editorHeading.textContent = 'Doujin details';
        showError('');
        progress.classList.add('hidden');
        rows.replaceChildren();
        preview.classList.add('hidden');
        try {
            const selection = buildDoujinQueue(folderInput.files);
            entries = selection.entries;
            const authors = new Set(entries.map(entry => entry.author.toLowerCase()));
            document.getElementById('doujinFolderSummary').textContent = `${entries.length} ZIPs, ${authors.size} authors${selection.ignored ? `, ${selection.ignored} other files ignored` : ''}`;
            for (const entry of entries) {
                const row = document.createElement('tr');
                const titleButton = document.createElement('button');
                titleButton.type = 'button';
                titleButton.className = 'text-left font-medium hover:text-red-600 aria-pressed:text-red-600 disabled:cursor-default';
                titleButton.textContent = entry.title;
                titleButton.setAttribute('aria-controls', editor.id);
                titleButton.setAttribute('aria-pressed', 'false');
                titleButton.addEventListener('click', () => selectEntry(entry));
                for (const value of [titleButton, entry.author, entry.message]) {
                    const cell = document.createElement('td');
                    cell.className = 'px-3 py-2 align-top break-words';
                    cell.append(value);
                    row.appendChild(cell);
                }
                entry.titleButton = titleButton;
                entry.authorCell = row.children[1];
                entry.statusCell = row.lastElementChild;
                rows.appendChild(row);
            }
            preview.classList.remove('hidden');
            selectEntry(entries[0], firstDraft);
        } catch (error) {
            if (!firstDraft) writeDetails();
            showError(error.message);
        }
        updateControls();
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !entries.length) return;
        saveDetails();
        const invalid = entries.find(entry => canEdit(entry) && entry.metadata && (
            !entry.metadata.title || !(entry.metadata.newAuthor || entry.metadata.existingAuthor)
        ));
        if (invalid) {
            selectEntry(invalid);
            showError(`Enter a title and an author for ${invalid.file.name}.`);
            (!invalid.metadata.title ? titleInput : authorSelect).focus();
            return;
        }
        busy = true;
        showError('');
        entries.filter(entry => entry.status === 'failed').forEach(entry => { entry.progress = 0; });
        updateControls();
        progress.classList.remove('hidden');
        try {
            await importDoujinQueue(entries, {
                chunkUrl: form.dataset.chunkUrl,
                completeUrl: form.dataset.completeUrl,
                token: form.querySelector('input[name="_token"]').value,
                onUpdate: updateEntry,
            });
            const counts = state => entries.filter(entry => entry.status === state).length;
            const pending = counts('pending');
            status.textContent = `${counts('added')} added, ${counts('skipped')} already added, ${counts('failed')} failed${pending ? `, ${pending} waiting` : ''}.`;
        } finally {
            busy = false;
            updateControls();
        }
    });
    if (!errorBox.classList.contains('hidden')) setOpen(true);
}
