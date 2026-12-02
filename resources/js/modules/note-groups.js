/**
 * Note groups on the Notes page: a small store over the admin.note-groups endpoints plus the UI that edits it —
 * the Group Picker (admin/notes/_group-picker), the chip "⋯" Group Menu, inline chip rename, the Manage groups
 * dialog (rename, recolour, delete, add, reorder by drag or keyboard) and the delete confirmation.
 * notes.js owns the cards and reacts to store events (recolouring cards, rebuilding chips and selects).
 * User text is only ever written with textContent / value.
 */
import { request } from '../services/http';

const CHECK_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-icon-brand"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';

export const isDesktop = () => window.matchMedia('(min-width: 640px)').matches;

/** First validation message of a 422, else the fallback. */
export const errorText = (error, fallback) => (error?.status === 422 ? (Object.values(error.errors ?? {})[0]?.[0] ?? error.message) : fallback);

export function showError(node, message) {
    if (!node) {
        return;
    }

    node.textContent = message ?? '';
    node.classList.toggle('hidden', !message);
    node.classList.toggle('flex', Boolean(message));
}

const checkedColor = (scope) => scope.querySelector('[data-swatches] input:checked')?.value ?? 'default';
const checkColor = (scope, color) => scope.querySelectorAll('[data-swatches] input').forEach((input) => {
    input.checked = input.value === color;
});

/** Places a fixed-position element next to an anchor, aligned to the inline start and kept inside the viewport. */
export function placeNear(element, anchor) {
    const rect = anchor.getBoundingClientRect();
    const rtl = document.documentElement.dir === 'rtl';
    const width = element.offsetWidth;
    const height = element.offsetHeight;
    const left = Math.min(Math.max(8, rtl ? rect.right - width : rect.left), window.innerWidth - width - 8);
    let top = rect.bottom + 6;

    if (top + height > window.innerHeight - 8) {
        top = Math.max(8, rect.top - height - 6);
    }

    Object.assign(element.style, { position: 'fixed', margin: '0', inset: 'auto', left: `${left}px`, top: `${top}px` });
}

const clearPlacement = (element) => ['position', 'margin', 'inset', 'left', 'top'].forEach((property) => element.style.removeProperty(property));

// ── Store ────────────────────────────────────────────────────────────────────
export function createGroupStore(root) {
    let groups = JSON.parse(root.dataset.groups ?? '[]');
    const limit = Number(root.dataset.groupLimit ?? 30);
    const listeners = new Set();
    const emit = (event) => listeners.forEach((listener) => listener(event));
    const withCount = (group, previous) => ({ ...group, notes_count: group.notes_count ?? previous?.notes_count ?? 0 });
    const find = (id) => groups.find((group) => group.id === id) ?? null;
    const replace = (group) => {
        groups = groups.map((item) => (item.id === group.id ? group : item));
    };

    return {
        limit,
        find,
        all: () => groups,
        atLimit: () => groups.length >= limit,
        subscribe: (listener) => listeners.add(listener),

        async create(name, color) {
            const response = await request(root.dataset.groupStoreUrl, { method: 'POST', body: { name, color } });
            const group = withCount(response.group);
            groups = [...groups, group];
            emit({ type: 'create', group });

            return group;
        },

        /** Optimistic rename / recolour; reverts (and rethrows) when the server refuses. */
        async update(id, changes) {
            const previous = find(id);

            if (!previous) {
                return null;
            }

            const next = { ...previous, ...changes };
            replace(next);
            emit({ type: 'update', group: next });

            try {
                const response = await request(previous.urls.update, { method: 'PATCH', body: { name: next.name, color: next.color } });
                const saved = withCount(response.group, next);
                replace(saved);
                emit({ type: 'update', group: saved });

                return saved;
            } catch (error) {
                replace(previous);
                emit({ type: 'update', group: previous });
                throw error;
            }
        },

        async destroy(id) {
            const group = find(id);
            await request(group.urls.destroy, { method: 'DELETE' });
            groups = groups.filter((item) => item.id !== id);
            emit({ type: 'delete', group });
        },

        /** Optimistic reorder; the server answers the stored order. */
        async reorder(ids) {
            const previous = groups;
            groups = ids.map(find).filter(Boolean);
            emit({ type: 'reorder' });

            try {
                const response = await request(root.dataset.groupReorderUrl, { method: 'PATCH', body: { ids } });
                groups = response.groups.map((group) => withCount(group, find(group.id)));
                emit({ type: 'reorder' });
            } catch (error) {
                groups = previous;
                emit({ type: 'reorder' });
                throw error;
            }
        },

        adjustCount(id, delta) {
            if (!id || !find(id)) {
                return;
            }

            replace({ ...find(id), notes_count: Math.max(0, (find(id).notes_count ?? 0) + delta) });
            emit({ type: 'count' });
        },
    };
}

// ── Group Picker ─────────────────────────────────────────────────────────────
export function createGroupPicker(dialog, store, { t, ungroupedCount }) {
    const search = dialog.querySelector('[data-picker-search]');
    const list = dialog.querySelector('[data-picker-list]');
    const createRow = dialog.querySelector('[data-picker-create-row]');
    const createLabel = dialog.querySelector('[data-picker-create-label]');
    const limitHint = dialog.querySelector('[data-picker-limit]');
    const panel = dialog.querySelector('[data-picker-create-panel]');
    const nameInput = dialog.querySelector('[data-picker-name]');
    const error = dialog.querySelector('[data-picker-error]');
    const quota = dialog.querySelector('[data-picker-quota]');
    const title = dialog.querySelector('[data-picker-title]');
    const browse = [search.parentElement, list];
    let state = { anchor: null, selectedId: null, onSelect: null, createOnly: false };

    const options = () => [...list.querySelectorAll('[role="option"]')];

    function renderRows() {
        const query = search.value.trim().toLocaleLowerCase();
        const entries = [
            { id: null, name: t('noGroup'), color: 'default', count: ungroupedCount() },
            ...store.all().map((group) => ({ id: group.id, name: group.name, color: group.color, count: group.notes_count ?? 0 })),
        ].filter((entry) => !query || entry.name.toLocaleLowerCase().includes(query));

        list.replaceChildren(...entries.map((entry) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', String(entry.id === state.selectedId && !state.createOnly));
            option.dataset.groupId = entry.id ?? '';
            option.className = 'flex h-9 w-full shrink-0 items-center gap-2.5 rounded-lg px-2.5 text-start text-[13px] font-medium text-fg hover:bg-subtle focus-visible:bg-subtle focus-visible:outline-none aria-selected:bg-brand-subtle aria-selected:font-semibold max-sm:h-11 max-sm:text-sm';

            const dot = document.createElement('span');
            dot.dataset.noteTone = entry.color;
            dot.className = 'size-3 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring';
            const name = document.createElement('span');
            name.className = 'min-w-0 flex-1 truncate';
            name.dir = 'auto';
            name.textContent = entry.name;
            const count = document.createElement('span');
            count.className = 'shrink-0 text-xs font-normal text-fg-tertiary';
            count.textContent = String(entry.count);
            option.append(dot, name, count);

            if (option.getAttribute('aria-selected') === 'true') {
                option.insertAdjacentHTML('beforeend', CHECK_ICON);
            }

            return option;
        }));

        const typed = search.value.trim();
        const exact = store.all().some((group) => group.name.toLocaleLowerCase() === typed.toLocaleLowerCase());
        createLabel.textContent = typed && !exact ? t('createNamed', { name: typed }) : t('createGroup');
        createRow.disabled = store.atLimit();
        limitHint.hidden = !store.atLimit();
    }

    function openCreate(prefill = '') {
        if (store.atLimit()) {
            return;
        }

        panel.hidden = false;
        createRow.hidden = true;
        limitHint.hidden = true;
        nameInput.value = prefill;
        nameInput.removeAttribute('aria-invalid');
        showError(error, null);
        checkColor(panel, 'default');
        quota.textContent = t('quota', { count: store.all().length, max: store.limit });
        nameInput.focus();
    }

    function closeCreate() {
        panel.hidden = true;
        createRow.hidden = false;
        renderRows();
        createRow.focus();
    }

    function choose(id) {
        const group = id === null ? null : store.find(id);
        const { onSelect } = state;
        dialog.close();
        onSelect?.(group);
    }

    search.addEventListener('input', renderRows);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            options()[0]?.focus();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const first = options()[0];

            if (search.value.trim() && !first) {
                openCreate(search.value.trim());
            } else if (first) {
                first.click();
            }
        }
    });
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');

        if (option) {
            choose(option.dataset.groupId ? Number(option.dataset.groupId) : null);
        }
    });
    list.addEventListener('keydown', (event) => {
        const items = options();
        const index = items.indexOf(document.activeElement);

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const next = index + (event.key === 'ArrowDown' ? 1 : -1);
            (next < 0 ? search : items[Math.min(next, items.length - 1)])?.focus();
        }
    });
    createRow.addEventListener('click', () => openCreate(search.value.trim()));
    dialog.querySelector('[data-picker-cancel]').addEventListener('click', () => (state.createOnly ? dialog.close() : closeCreate()));
    nameInput.addEventListener('input', () => {
        nameInput.removeAttribute('aria-invalid');
        showError(error, null);
    });

    panel.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = nameInput.value.trim();

        if (!name) {
            nameInput.setAttribute('aria-invalid', 'true');
            showError(error, t('nameRequired'));
            nameInput.focus();

            return;
        }

        const submit = panel.querySelector('[type="submit"]');
        submit.disabled = true;

        try {
            const group = await store.create(name, checkedColor(panel));

            if (state.createOnly) {
                dialog.close();
            } else {
                choose(group.id);
            }
        } catch (failure) {
            nameInput.setAttribute('aria-invalid', 'true');
            showError(error, errorText(failure, t('error')));
            nameInput.focus();
        } finally {
            submit.disabled = false;
        }
    });

    dialog.addEventListener('cancel', (event) => {
        if (!panel.hidden && !state.createOnly) {
            event.preventDefault();
            closeCreate();
        }
    });
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => {
        if (state.anchor?.isConnected) {
            state.anchor.focus();
        }
    });
    store.subscribe(() => {
        if (dialog.open && panel.hidden) {
            renderRows();
        }
    });

    return {
        /** open({ anchor, selectedId, onSelect(group|null), createOnly }) */
        open(options) {
            state = { anchor: null, selectedId: null, onSelect: null, createOnly: false, ...options };
            title.textContent = state.createOnly ? t('newGroup') : t('moveToGroup');
            search.value = '';
            panel.hidden = true;
            createRow.hidden = state.createOnly;
            browse.forEach((element) => {
                element.hidden = state.createOnly;
            });
            renderRows();
            dialog.showModal();

            if (isDesktop() && state.anchor) {
                placeNear(dialog, state.anchor);
            } else {
                clearPlacement(dialog);
            }

            if (state.createOnly) {
                openCreate('');
            } else if (isDesktop()) {
                search.focus();
            } else {
                (list.querySelector('[aria-selected="true"]') ?? search).focus();
            }
        },
    };
}

// ── Delete confirmation ─────────────────────────────────────────────────────
export function createDeleteConfirm(dialog, { t, choice }) {
    let resolve = null;
    const finish = (answer) => {
        resolve?.(answer);
        resolve = null;

        if (dialog.open) {
            dialog.close();
        }
    };

    dialog.querySelector('[data-delete-confirm]').addEventListener('click', () => finish(true));
    dialog.querySelector('[data-delete-cancel]').addEventListener('click', () => finish(false));
    dialog.addEventListener('close', () => finish(false));

    return {
        ask(group) {
            dialog.querySelector('[data-delete-title]').textContent = t('deleteTitle', { name: group.name });
            dialog.querySelector('[data-delete-description]').textContent = choice(t('deleteBody'), group.notes_count ?? 0);
            dialog.showModal();
            dialog.querySelector('[data-delete-cancel]').focus();

            return new Promise((done) => {
                resolve = done;
            });
        },
    };
}

// ── Chip "⋯" Group Menu ─────────────────────────────────────────────────────
export function createGroupMenu(menu, store, { onRename, onDelete, onError }) {
    const colorToggle = menu.querySelector('[data-menu-color]');
    const swatches = menu.querySelector('[data-menu-swatches]');
    let current = null;
    let anchor = null;

    const items = () => [...menu.querySelectorAll('[role="menuitem"]')];

    function close(returnFocus = true) {
        if (menu.hidden) {
            return;
        }

        menu.hidden = true;
        anchor?.setAttribute('aria-expanded', 'false');

        if (returnFocus && anchor?.isConnected) {
            anchor.focus();
        }
    }

    menu.querySelector('[data-menu-rename]').addEventListener('click', () => {
        close(false);
        onRename(current);
    });
    menu.querySelector('[data-menu-delete]').addEventListener('click', () => {
        close(false);
        onDelete(current);
    });
    colorToggle.addEventListener('click', () => {
        const open = swatches.hidden;
        swatches.hidden = !open;
        colorToggle.setAttribute('aria-expanded', String(open));

        if (open) {
            swatches.querySelector('input:checked')?.focus();
        }
    });
    swatches.addEventListener('change', async (event) => {
        try {
            const group = current;
            await store.update(group.id, { color: event.target.value });
        } catch (error) {
            onError(error);
        }
    });
    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && event.target.matches('[role="menuitem"]')) {
            event.preventDefault();
            const list = items();
            const index = list.indexOf(event.target) + (event.key === 'ArrowDown' ? 1 : -1);
            list[(index + list.length) % list.length].focus();
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (!menu.hidden && !menu.contains(event.target) && !anchor?.contains(event.target)) {
            close(false);
        }
    });
    window.addEventListener('resize', () => close(false));

    return {
        toggle(group, button) {
            if (!menu.hidden && anchor === button) {
                close();

                return;
            }

            close(false);
            current = group;
            anchor = button;
            swatches.hidden = true;
            colorToggle.setAttribute('aria-expanded', 'false');
            checkColor(swatches, group.color);
            menu.hidden = false;
            placeNear(menu, button);
            button.setAttribute('aria-expanded', 'true');
            items()[0].focus();
        },
    };
}

// ── Manage groups dialog ────────────────────────────────────────────────────
export function createGroupManager(dialog, store, { t, choice, confirmDelete, onError }) {
    const list = dialog.querySelector('[data-manage-list]');
    const empty = dialog.querySelector('[data-manage-empty]');
    const rowTemplate = document.querySelector('template[data-manage-row]');
    const addForm = dialog.querySelector('[data-manage-add]');
    const addName = dialog.querySelector('[data-manage-add-name]');
    const addColor = dialog.querySelector('[data-manage-add-color]');
    const addError = dialog.querySelector('[data-manage-add-error]');
    const quota = dialog.querySelector('[data-manage-quota]');
    const live = dialog.querySelector('[data-manage-live]');
    const popover = dialog.querySelector('[data-manage-swatches]');
    let colorTarget = null;
    let returnFocus = null;

    const rowFor = (id) => list.querySelector(`[data-group-row][data-group-id="${id}"]`);
    const idsInDom = () => [...list.querySelectorAll('[data-group-row]')].map((row) => Number(row.dataset.groupId));

    function fillRow(row, group) {
        const nameField = row.querySelector('[data-row-name]');
        row.dataset.groupId = group.id;
        row.querySelector('[data-row-grip]').setAttribute('aria-label', t('reorder', { name: group.name }));
        row.querySelector('[data-row-color] [data-color-dot]').dataset.noteTone = group.color;
        row.querySelector('[data-row-color]').setAttribute('aria-label', `${t('groupColor')}: ${group.color_label ?? group.color}`);
        row.querySelector('[data-row-count]').textContent = choice(t('count'), group.notes_count ?? 0);
        row.querySelector('[data-row-delete]').setAttribute('aria-label', t('deleteGroupNamed', { name: group.name }));
        nameField.setAttribute('aria-label', t('groupName'));

        if (document.activeElement !== nameField) {
            nameField.value = group.name;
            nameField.removeAttribute('aria-invalid');
        }
    }

    function render() {
        const focused = document.activeElement?.closest('[data-group-row]');
        const focusId = focused?.dataset.groupId;
        const focusRole = document.activeElement?.matches('[data-row-grip]') ? '[data-row-grip]' : null;

        list.replaceChildren(...store.all().map((group) => {
            const row = rowTemplate.content.firstElementChild.cloneNode(true);
            fillRow(row, group);

            return row;
        }));
        empty.hidden = store.all().length > 0;
        list.hidden = store.all().length === 0;
        syncQuota();

        if (focusId && focusRole) {
            rowFor(focusId)?.querySelector(focusRole)?.focus();
        }
    }

    function syncQuota() {
        quota.textContent = t('quotaGroups', { count: store.all().length, max: store.limit });
        const full = store.atLimit();
        addName.disabled = full;
        addForm.querySelector('[type="submit"]').disabled = full;

        if (full) {
            showError(addError, t('limit'));
        } else if (addError.textContent === t('limit')) {
            showError(addError, null);
        }
    }

    async function saveName(row) {
        const id = Number(row.dataset.groupId);
        const field = row.querySelector('[data-row-name]');
        const group = store.find(id);
        const name = field.value.trim();

        if (!group || name === group.name) {
            field.value = group?.name ?? field.value;

            return;
        }

        if (!name) {
            field.value = group.name;

            return;
        }

        try {
            await store.update(id, { name });
            field.removeAttribute('aria-invalid');
        } catch (error) {
            field.setAttribute('aria-invalid', 'true');
            field.value = group.name;
            onError(error);
        }
    }

    async function move(row, offset) {
        const ids = idsInDom();
        const id = Number(row.dataset.groupId);
        const from = ids.indexOf(id);
        const to = from + offset;

        if (to < 0 || to >= ids.length) {
            return;
        }

        ids.splice(to, 0, ids.splice(from, 1)[0]);
        await commitOrder(ids, id);
    }

    async function commitOrder(ids, movedId) {
        const before = store.all().map((group) => group.id);

        if (ids.join() === before.join()) {
            return;
        }

        try {
            await store.reorder(ids);
            const group = store.find(movedId);
            live.textContent = t('moved', { name: group?.name ?? '', position: ids.indexOf(movedId) + 1, total: ids.length });
        } catch (error) {
            onError(error);
        }

        rowFor(movedId)?.querySelector('[data-row-grip]')?.focus();
    }

    function openSwatches(button, color, target) {
        colorTarget = target;
        checkColor(popover, color);
        popover.hidden = false;
        placeNear(popover, button);
        popover.querySelector('input:checked')?.focus();
    }

    function closeSwatches(focusButton = true) {
        if (popover.hidden) {
            return;
        }

        popover.hidden = true;
        const button = colorTarget === 'add' ? addColor : rowFor(colorTarget)?.querySelector('[data-row-color]');
        colorTarget = null;

        if (focusButton) {
            button?.focus();
        }
    }

    popover.addEventListener('change', async (event) => {
        const color = event.target.value;
        const target = colorTarget;
        closeSwatches();

        if (target === 'add') {
            addColor.dataset.color = color;
            addColor.querySelector('[data-color-dot]').dataset.noteTone = color;

            return;
        }

        try {
            await store.update(target, { color });
        } catch (error) {
            onError(error);
        }
    });
    popover.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            closeSwatches();
        }
    });
    dialog.addEventListener('pointerdown', (event) => {
        if (!popover.hidden && !popover.contains(event.target) && !event.target.closest('[data-row-color], [data-manage-add-color]')) {
            closeSwatches(false);
        }
    });
    dialog.addEventListener('cancel', (event) => {
        if (!popover.hidden) {
            event.preventDefault();
            closeSwatches();
        }
    });

    addColor.addEventListener('click', () => openSwatches(addColor, addColor.dataset.color, 'add'));
    addName.addEventListener('input', () => {
        addName.removeAttribute('aria-invalid');
        showError(addError, null);
    });
    addForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = addName.value.trim();

        if (!name) {
            addName.setAttribute('aria-invalid', 'true');
            showError(addError, t('nameRequired'));
            addName.focus();

            return;
        }

        try {
            const group = await store.create(name, addColor.dataset.color ?? 'default');
            addName.value = '';
            addColor.dataset.color = 'default';
            addColor.querySelector('[data-color-dot]').dataset.noteTone = 'default';
            live.textContent = group.name;
            addName.focus();
        } catch (error) {
            addName.setAttribute('aria-invalid', 'true');
            showError(addError, errorText(error, t('error')));
            addName.focus();
        }
    });

    list.addEventListener('click', async (event) => {
        const row = event.target.closest('[data-group-row]');

        if (!row) {
            return;
        }

        const group = store.find(Number(row.dataset.groupId));

        if (event.target.closest('[data-row-color]')) {
            if (!popover.hidden && colorTarget === group.id) {
                closeSwatches();
            } else {
                openSwatches(event.target.closest('[data-row-color]'), group.color, group.id);
            }
        } else if (event.target.closest('[data-row-delete]')) {
            await confirmDelete(group);

            if (dialog.open) {
                (list.querySelector('[data-row-name]') ?? addName).focus();
            }
        }
    });
    list.addEventListener('keydown', (event) => {
        const row = event.target.closest('[data-group-row]');

        if (!row) {
            return;
        }

        if (event.target.matches('[data-row-name]')) {
            if (event.key === 'Enter') {
                event.preventDefault();
                event.target.blur();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                event.target.value = store.find(Number(row.dataset.groupId))?.name ?? '';
                event.target.blur();
            }
        } else if (event.target.matches('[data-row-grip]') && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            move(row, event.key === 'ArrowUp' ? -1 : 1);
        }
    });
    list.addEventListener('focusout', (event) => {
        if (event.target.matches('[data-row-name]')) {
            saveName(event.target.closest('[data-group-row]'));
        }
    });
    // Escape inside a name field reverts it; keep it from closing the dialog.
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && event.target.matches('[data-row-name]')) {
            event.preventDefault();
        }
    });

    // Pointer drag on the grip: the row follows the pointer between its siblings; the order is saved on release.
    list.addEventListener('pointerdown', (event) => {
        const grip = event.target.closest('[data-row-grip]');

        if (!grip || event.button !== 0) {
            return;
        }

        const row = grip.closest('[data-group-row]');
        const id = Number(row.dataset.groupId);
        row.dataset.dragging = '';
        grip.setPointerCapture(event.pointerId);

        const onMove = (moveEvent) => {
            const rows = [...list.querySelectorAll('[data-group-row]')].filter((item) => item !== row);
            const after = rows.find((item) => {
                const rect = item.getBoundingClientRect();

                return moveEvent.clientY < rect.top + rect.height / 2;
            });
            list.insertBefore(row, after ?? null);
        };
        const onUp = () => {
            grip.removeEventListener('pointermove', onMove);
            grip.removeEventListener('pointerup', onUp);
            grip.removeEventListener('pointercancel', onUp);
            delete row.dataset.dragging;
            commitOrder(idsInDom(), id);
        };

        grip.addEventListener('pointermove', onMove);
        grip.addEventListener('pointerup', onUp);
        grip.addEventListener('pointercancel', onUp);
    });

    dialog.querySelectorAll('[data-manage-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        closeSwatches(false);

        if (returnFocus?.isConnected) {
            returnFocus.focus();
        }
    });

    store.subscribe((event) => {
        if (!dialog.open) {
            return;
        }

        if (event.type === 'update' || event.type === 'count') {
            store.all().forEach((group) => {
                const row = rowFor(group.id);

                if (row) {
                    fillRow(row, group);
                }
            });
            syncQuota();
        } else {
            render();
        }
    });

    return {
        open() {
            returnFocus = document.activeElement;
            showError(addError, null);
            addName.value = '';
            render();
            dialog.showModal();
            (store.all().length ? dialog.querySelector('[data-manage-close]') : addName).focus();
        },
    };
}

// ── Chips ───────────────────────────────────────────────────────────────────
/** Rebuilds the group chips (and the All / No group counts) from the store. */
export function renderGroupChips(root, store, { total, activeGroup, chipUrl, t }) {
    const nav = root.querySelector('[data-note-filters] nav');
    const container = root.querySelector('[data-group-chips]');
    const template = root.querySelector('template[data-group-chip-template]');

    if (!nav || !container || !template) {
        return;
    }

    const groups = store.all();
    const grouped = groups.reduce((sum, group) => sum + (group.notes_count ?? 0), 0);

    container.replaceChildren(...groups.map((group) => {
        const chip = template.content.firstElementChild.cloneNode(true);
        const link = chip.querySelector('[data-chip-link]');
        chip.dataset.groupId = group.id;
        link.href = chipUrl(group.id);

        if (activeGroup === String(group.id)) {
            link.setAttribute('aria-current', 'true');
        }

        chip.querySelector('[data-chip-dot]').dataset.noteTone = group.color;
        chip.querySelector('[data-chip-label]').textContent = group.name;
        chip.querySelector('[data-chip-count]').textContent = String(group.notes_count ?? 0);
        chip.querySelector('[data-chip-menu]').setAttribute('aria-label', t('groupOptions', { name: group.name }));

        return chip;
    }));

    const allCount = nav.querySelector('[data-group-chip]:not([data-group-id]) [data-chip-count]');

    if (allCount) {
        allCount.textContent = String(total);
    }

    const ungrouped = root.querySelector('[data-ungrouped-chip]');
    ungrouped.hidden = groups.length === 0;
    ungrouped.querySelector('[data-chip-count]').textContent = String(Math.max(0, total - grouped));
    root.querySelector('[data-new-group-label]').textContent = groups.length ? t('newGroup') : t('firstGroup');
    root.querySelector('[data-no-groups-hint]').hidden = groups.length > 0;
}

/** Inline rename on a chip (Figma states board: Enter saves, Esc cancels). */
export function renameChipInline(chip, group, store, { t, onError }) {
    const link = chip.querySelector('[data-chip-link]');
    const menuButton = chip.querySelector('[data-chip-menu]');
    const input = document.createElement('input');
    let done = false;

    input.value = group.name;
    input.maxLength = 60;
    input.dir = 'auto';
    input.setAttribute('aria-label', t('groupName'));
    input.className = 'h-full w-40 rounded-full bg-transparent px-3 text-xs font-semibold text-fg focus:outline-none';
    chip.classList.add('outline-2', 'outline-line-focus');
    link.hidden = true;

    if (menuButton) {
        menuButton.hidden = true;
    }

    chip.prepend(input);
    input.focus();
    input.select();

    const finish = async (save) => {
        if (done) {
            return;
        }

        done = true;
        const name = input.value.trim();
        input.remove();
        link.hidden = false;
        chip.classList.remove('outline-2', 'outline-line-focus');

        if (menuButton) {
            menuButton.hidden = false;
        }

        if (save && name && name !== group.name) {
            try {
                await store.update(group.id, { name });
            } catch (error) {
                onError(error);
            }
        }

        (chip.isConnected ? chip : document.querySelector(`[data-group-chip][data-group-id="${group.id}"]`))?.querySelector('[data-chip-link]')?.focus();
    };

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            finish(true);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            finish(false);
        }
    });
    input.addEventListener('blur', () => finish(true));
}

// ── Group selects (composer / editor) ───────────────────────────────────────
/** Rebuilds the options of a group <select> from the store, keeping its value, and syncs its picker trigger. */
export function syncGroupSelect(select, store, t) {
    if (!select) {
        return;
    }

    const value = select.value;
    const none = select.querySelector('option[value=""]') ?? new Option(t('noGroup'), '');
    none.dataset.color = 'default';
    select.replaceChildren(none, ...store.all().map((group) => {
        const option = new Option(group.name, String(group.id));
        option.dataset.color = group.color;

        return option;
    }));
    select.value = store.find(Number(value)) ? value : '';
    syncTrigger(select, store, t);
}

/** Group currently chosen in a group select: { id: number|null, color }. */
export function selectedGroup(select) {
    const option = select?.selectedOptions[0];

    return {
        id: select?.value ? Number(select.value) : null,
        color: option?.dataset.color ?? 'default',
    };
}

/** Sets a group select (and its trigger) to a group id. */
export function setSelectedGroup(select, id, store, t) {
    if (!select) {
        return;
    }

    select.value = id ? String(id) : '';

    if (select.value !== (id ? String(id) : '')) {
        select.value = '';
    }

    syncTrigger(select, store, t);
}

function syncTrigger(select, store, t) {
    const field = select.closest('[data-note-group-field]');
    const group = store.find(Number(select.value));
    const color = group?.color ?? 'default';
    const label = group?.name ?? t('noGroup');

    field.querySelectorAll('[data-note-group-dot], [data-trigger-dot]').forEach((dot) => {
        dot.dataset.noteTone = color;
    });

    const trigger = field.querySelector('[data-group-picker-trigger]');

    if (trigger) {
        trigger.querySelector('[data-trigger-label]').textContent = label;
        trigger.setAttribute('aria-label', `${t('group')}: ${label}`);
    }
}
