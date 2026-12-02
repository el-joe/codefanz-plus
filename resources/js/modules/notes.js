/**
 * Admin Notes page ([data-notes], admin/notes/index): progressive enhancement of a page that already works with
 * plain forms. Adds the collapsing composer, the editor dialog / mobile sheet with debounced autosave, optimistic
 * pin, group ticks (a note may sit in many groups; attach / detach save at once) and delete (with Undo), note groups
 * (multi-select picker, chip menu, Manage dialog — see note-groups.js), debounced live search and the grid / list
 * switch. A card's colour is its first group's colour in the user's group order. Note text is only ever written with
 * textContent / value.
 */
import { request } from '../services/http';
import { toast } from './toast';
import {
    createDeleteConfirm,
    createGroupManager,
    createGroupMenu,
    createGroupPicker,
    createGroupStore,
    errorText,
    isDesktop,
    placeNear,
    renameChipInline,
    renderGroupChips,
    selectedColor,
    selectedGroupIds,
    setSelectedGroups,
    showError,
    syncGroupSelect,
} from './note-groups';

const AUTOSAVE_DELAY = 800;
const SEARCH_DELAY = 300;
const UNDO_TIMEOUT = 6000;
const VIEW_KEY = 'codefanz-notes-view';
const GROUP_PLACEHOLDER = '__GROUP__';
const PLURAL_ORDER = ['zero', 'one', 'two', 'few', 'many', 'other'];
const TRASH_ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>';
const UNDO_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="rtl:-scale-x-100"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg>';

const isBlank = (value) => (value ?? '').trim() === '';
const groupIds = (note) => (note?.groups ?? []).map((group) => group.id);
const sameIds = (a, b) => a.join() === b.join();

/** Grows a textarea with its content (the mobile sheet lets the textarea fill and scroll instead). */
function autoGrow(textarea) {
    if (!textarea || (textarea.closest('dialog') && !isDesktop())) {
        if (textarea) {
            textarea.style.height = '';
        }

        return;
    }

    textarea.style.height = 'auto';
    textarea.style.height = `${textarea.scrollHeight + 2}px`;
}

/** GET a server-rendered page as a document (no JSON headers, so the controller answers HTML). */
async function fetchDocument(url, signal) {
    const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' }, signal });

    if (!response.ok) {
        throw new Error(`Request failed with status ${response.status}`);
    }

    return new DOMParser().parseFromString(await response.text(), 'text/html');
}

export function init() {
    const root = document.querySelector('[data-notes]');

    if (!root) {
        return;
    }

    const i18n = JSON.parse(root.dataset.i18n ?? '{}');
    const lang = document.documentElement.lang || 'en';
    const t = (key, replace = {}) => Object.entries(replace).reduce((line, [name, value]) => line.replaceAll(`:${name}`, String(value)), i18n[key] ?? key);

    /** Laravel-style "a|b|c" choice picked with the locale's CLDR plural rules (en: one|other, ar: zero…other). */
    const choice = (line, count) => {
        const forms = line.split('|');
        const rules = new Intl.PluralRules(lang);
        const ordered = PLURAL_ORDER.filter((category) => rules.resolvedOptions().pluralCategories.includes(category));
        const index = Math.min(ordered.indexOf(rules.select(count)), forms.length - 1);

        return (forms[Math.max(index, 0)] ?? forms.at(-1)).replaceAll(':count', String(count));
    };

    const template = root.querySelector('template[data-note-template]');
    const tagTemplate = root.querySelector('template[data-note-tag-template]');
    // The results region is swapped by live search, so its parts are always looked up fresh.
    const results = () => root.querySelector('[data-notes-results]');
    const section = (name) => root.querySelector(`[data-notes-section="${name}"]`);
    const gridFor = (pinned) => section(pinned ? 'pinned' : 'others').querySelector('[data-notes-grid]');
    const filters = root.querySelector('[data-notes-filters]');
    const countBadge = root.querySelector('[data-notes-count]');
    const live = root.querySelector('[data-notes-live]');
    const activeGroup = root.dataset.activeGroup ?? '';
    let total = Number(root.dataset.total ?? 0);
    let ungrouped = Number(root.dataset.ungroupedCount ?? 0);

    root.dataset.enhanced = 'true';

    const readNote = (card) => JSON.parse(card.dataset.noteJson);
    const cards = () => [...root.querySelectorAll('[data-notes-grid] > [data-note]')];
    const failed = (error) => toast(errorText(error, t('error')), 'danger');

    // ── Groups ──────────────────────────────────────────────────────────────
    const store = createGroupStore(root);
    const groupRef = (group) => ({ id: group.id, name: group.name, color: group.color });

    /** The note with its groups refreshed from the store (names, colours, order) and its colour = the first group's. */
    const normalize = (note) => {
        const groups = (note.groups ?? [])
            .map((group) => store.find(group.id))
            .filter(Boolean)
            .sort((a, b) => store.indexOf(a.id) - store.indexOf(b.id))
            .map(groupRef);

        return { ...note, groups, color: groups[0]?.color ?? 'default' };
    };

    /** Whether a note belongs in the current group filter (as a reload would show it). */
    const matchesFilter = (note) => {
        if (activeGroup === '') {
            return true;
        }

        return activeGroup === 'none' ? note.groups.length === 0 : note.groups.some((group) => String(group.id) === activeGroup);
    };

    const chipUrl = (value) => {
        const url = new URL(root.dataset.indexUrl, window.location.origin);
        const current = new URL(window.location.href);

        if (root.dataset.search) {
            url.searchParams.set('q', root.dataset.search);
        }

        if (value) {
            url.searchParams.set('group', value);
        }

        if (current.searchParams.get('view')) {
            url.searchParams.set('view', current.searchParams.get('view'));
        }

        return url.toString();
    };
    const refreshChips = () => renderGroupChips(root, store, { total, ungrouped, activeGroup, chipUrl, t });

    /**
     * Moves one note's weight between chip counts: fromIds → toIds (null = the note is absent, e.g. created or
     * deleted). A note counts once in each of its groups, and in "No group" when it has none.
     */
    function moveCounts(fromIds, toIds) {
        const deltas = {};
        let ungroupedDelta = 0;

        [[fromIds, -1], [toIds, 1]].forEach(([ids, sign]) => {
            if (!ids) {
                return;
            }

            ids.forEach((id) => {
                deltas[id] = (deltas[id] ?? 0) + sign;
            });

            if (ids.length === 0) {
                ungroupedDelta += sign;
            }
        });

        ungrouped = Math.max(0, ungrouped + ungroupedDelta);
        store.adjustCounts(deltas);
        refreshChips();
    }

    /** The server's "No group" count, after changes this page cannot count itself (a deleted group). */
    async function refreshUngroupedCount() {
        try {
            const page = await fetchDocument(window.location.href);
            const value = page.querySelector('[data-notes]')?.dataset.ungroupedCount;

            if (value !== undefined) {
                ungrouped = Number(value);
                refreshChips();
            }
        } catch {
            // Keep the local estimate.
        }
    }

    const groupSelects = () => [...root.querySelectorAll('[data-note-group-select]')];
    const picker = createGroupPicker(root.querySelector('[data-group-picker]'), store, { t });
    const confirm = createDeleteConfirm(root.querySelector('[data-delete-group]'), { t, choice });
    const deleteGroup = async (group) => {
        if (!(await confirm.ask(group))) {
            return;
        }

        try {
            await store.destroy(group.id);
        } catch (error) {
            failed(error);
        }
    };
    const manager = createGroupManager(root.querySelector('[data-manage-groups]'), store, { t, choice, confirmDelete: deleteGroup, onError: failed });
    const chipError = root.querySelector('[data-chip-error]');
    const menu = createGroupMenu(root.querySelector('[data-group-menu]'), store, {
        onRename: (group) => {
            const chip = root.querySelector(`[data-group-chips] [data-group-id="${group.id}"]`);

            if (chip) {
                showError(chipError, null);
                renameChipInline(chip, group, store, { t, onError: (error) => showError(chipError, errorText(error, t('error'))) });
            }
        },
        onDelete: deleteGroup,
        onError: failed,
    });

    store.subscribe((event) => {
        // A renamed / recoloured / reordered / deleted group refreshes the tags and colour of every card it touches.
        if (event.type === 'update' || event.type === 'delete' || event.type === 'reorder') {
            const affected = new Set(event.affectedNoteIds ?? []);
            let emptied = 0;

            cards().forEach((card) => {
                const note = readNote(card);
                const touched = event.type === 'reorder' || affected.has(note.id) || note.groups.some((group) => group.id === event.group?.id);

                if (!touched) {
                    return;
                }

                const next = normalize({ ...note, groups: note.groups.filter((group) => event.type !== 'delete' || group.id !== event.group.id) });

                if (note.groups.length > 0 && next.groups.length === 0) {
                    emptied += 1;
                }

                renderCard(card, next);
            });

            if (event.type === 'delete') {
                ungrouped += emptied;
                refreshUngroupedCount();
            }

            syncSections();
            editor.refresh();
        }

        groupSelects().forEach((select) => syncGroupSelect(select, store, t));

        if (composer) {
            composer.dataset.noteTone = selectedColor(composer.querySelector('[data-note-group-select]'), store);
        }

        refreshChips();
    });

    root.addEventListener('click', (event) => {
        const chipMenu = event.target.closest('[data-chip-menu]');

        if (chipMenu) {
            event.preventDefault();
            const group = store.find(Number(chipMenu.closest('[data-group-chip]').dataset.groupId));

            if (group) {
                menu.toggle(group, chipMenu);
            }

            return;
        }

        // Manage links lead to the no-JS groups page; here they open the dialog instead.
        const manage = event.target.closest('[data-open-manage]');

        if (manage && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            event.preventDefault();
            manager.open();

            return;
        }

        const newGroup = event.target.closest('[data-new-group] > summary');

        if (newGroup) {
            event.preventDefault();
            picker.open({ anchor: newGroup, createOnly: true });
        }
    });

    // ── Grid / list view ────────────────────────────────────────────────────
    const viewButtons = [...root.querySelectorAll('[data-view-option]')];

    function setView(view, remember = true) {
        root.dataset.notesView = view;
        viewButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.viewOption === view)));

        if (!remember) {
            return;
        }

        try {
            localStorage.setItem(VIEW_KEY, view);
        } catch {
            // Storage can be unavailable (private mode); the cookie below still carries the choice.
        }

        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `notes_view=${view}; path=/; max-age=31536000; SameSite=Lax${secure}`;
    }

    viewButtons.forEach((button) => button.addEventListener('click', (event) => {
        event.preventDefault();
        setView(button.dataset.viewOption);
    }));

    try {
        const stored = localStorage.getItem(VIEW_KEY);

        // The cookie normally renders the right view already; this only repairs a cleared cookie.
        if ((stored === 'grid' || stored === 'list') && stored !== root.dataset.notesView && !new URL(window.location.href).searchParams.has('view')) {
            setView(stored);
        }
    } catch {
        // No storage: keep the server-rendered view.
    }

    // ── Cards ───────────────────────────────────────────────────────────────
    function setTotal(next) {
        total = Math.max(0, next);

        if (countBadge) {
            countBadge.textContent = choice(t('count'), total);
        }

        refreshChips();
    }

    const shown = (grid) => [...grid.children].filter((card) => !card.hidden).length;

    function syncSections() {
        const pinnedCount = shown(gridFor(true));
        const othersCount = shown(gridFor(false));

        section('pinned').hidden = pinnedCount === 0;
        section('others').hidden = othersCount === 0 && !section('others').querySelector('nav');
        root.querySelector('[data-notes-others-heading]')?.classList.toggle('sr-only', pinnedCount === 0);
        root.querySelector('[data-notes-empty]').hidden = pinnedCount + othersCount > 0;

        if (filters && total > 0) {
            filters.hidden = false;
        }
    }

    /** The group tags of a card: every group, plus the "+N" More Tag naming those past the second (list rows). */
    function renderTags(card, groups) {
        const box = card.querySelector('[data-note-tags]');
        const more = box.querySelector('[data-note-more-tag]');
        const hiddenNames = groups.slice(2).map((group) => group.name);

        box.querySelectorAll('[data-note-tag]').forEach((tag) => tag.remove());
        groups.forEach((group) => {
            const tag = tagTemplate.content.firstElementChild.cloneNode(true);
            tag.dataset.groupId = group.id;
            tag.querySelector('[data-note-tag-dot]').dataset.noteTone = group.color;
            tag.querySelector('[data-note-tag-name]').textContent = group.name;
            box.insertBefore(tag, more);
        });

        more.hidden = hiddenNames.length === 0;
        more.title = hiddenNames.join(', ');
        more.querySelector('[data-note-more-count]').textContent = `+${hiddenNames.length}`;
        more.querySelector('[data-note-more-names]').textContent = hiddenNames.join(', ');
        box.hidden = groups.length === 0;
    }

    /** Writes a note into a card (also used for template clones). The same markup serves grid and list views. */
    function renderCard(card, raw) {
        const note = normalize(raw);
        card.dataset.noteJson = JSON.stringify(note);
        card.dataset.noteTone = note.color;
        card.dataset.titled = String(!isBlank(note.title));
        card.dataset.pinned = String(Boolean(note.is_pinned));
        card.hidden = !matchesFilter(note);

        card.querySelector('[data-note-title]').textContent = note.title ?? '';
        const body = card.querySelector('[data-note-body]');
        body.textContent = note.content ?? '';
        body.hidden = isBlank(note.content);
        renderTags(card, note.groups);

        const time = card.querySelector('[data-note-time]');
        time.textContent = note.updated_human ? t('edited', { time: note.updated_human }) : '';
        time.dateTime = note.updated_at ?? '';

        const open = card.querySelector('[data-note-open]');
        open.href = note.urls.edit;
        open.setAttribute('aria-label', t('open', { title: isBlank(note.title) ? (note.content ?? '').slice(0, 40) : note.title }));

        card.querySelectorAll('[data-note-pin-form]').forEach((form) => {
            form.action = note.urls.pin;
            const button = form.querySelector('button');
            button.setAttribute('aria-pressed', String(Boolean(note.is_pinned)));
            button.title = note.is_pinned ? t('unpin') : t('pin');
        });
        card.querySelectorAll('[data-note-delete-form]').forEach((form) => {
            form.action = note.urls.destroy;
        });
        card.querySelectorAll('[data-note-group-form]').forEach((form) => {
            form.action = note.urls.groups;
            form.querySelectorAll('input[name="note_group_ids[]"]').forEach((input) => {
                input.checked = note.groups.some((group) => String(group.id) === input.value);
            });
        });
    }

    /** Renders a note the server answered, unless other group changes on the card are still in flight. */
    function settle(card, serverNote) {
        if ((card.dataset.pendingGroups ?? '0') !== '0') {
            renderCard(card, { ...serverNote, groups: readNote(card).groups });

            return;
        }

        const current = groupIds(readNote(card));
        const next = normalize(serverNote);

        if (!sameIds([...current].sort(), groupIds(next).sort())) {
            moveCounts(current, groupIds(next));
        }

        renderCard(card, next);
        syncSections();
    }

    const pending = (card, delta) => {
        card.dataset.pendingGroups = String(Math.max(0, Number(card.dataset.pendingGroups ?? 0) + delta));
    };

    function createCard(note) {
        const card = template.content.firstElementChild.cloneNode(true);
        card.querySelectorAll('input[name="_token"]').forEach((input) => {
            input.value = document.querySelector('meta[name="csrf-token"]')?.content ?? input.value;
        });
        renderCard(card, note);

        return card;
    }

    /** Remembers where a card sits so a failed request (or Undo) can put it back. */
    function placeOf(card) {
        const parent = card.parentElement;
        const next = card.nextElementSibling;

        return () => {
            parent.insertBefore(card, next && next.parentElement === parent ? next : null);
            syncSections();
        };
    }

    const visibleIn = (card, selector) => [...card.querySelectorAll(selector)].find((element) => element.offsetParent !== null) ?? null;

    function moveToTop(card, pinned) {
        const focused = document.activeElement;
        const hadFocus = card.contains(focused);
        gridFor(pinned).prepend(card);
        syncSections();

        if (hadFocus) {
            (focused?.closest('[data-note-pin-form]') ? visibleIn(card, '[data-note-pin-form] button') : focused)?.focus();
        }
    }

    async function togglePin(card) {
        const note = readNote(card);
        const restore = placeOf(card);
        renderCard(card, { ...note, is_pinned: !note.is_pinned });
        moveToTop(card, !note.is_pinned);

        try {
            const response = await request(note.urls.pin, { method: 'PATCH' });
            settle(card, response.note);

            return response.note;
        } catch (error) {
            renderCard(card, { ...readNote(card), is_pinned: note.is_pinned });
            restore();
            failed(error);

            return null;
        }
    }

    /** Optimistically ticks / unticks one group on a note, then attaches / detaches it on the server. */
    async function toggleNoteGroup(card, group, checked) {
        const note = readNote(card);

        if (note.groups.some((item) => item.id === group.id) === checked) {
            return note;
        }

        const apply = (on) => {
            const current = readNote(card);
            const others = current.groups.filter((item) => item.id !== group.id);
            const next = normalize({ ...current, groups: on ? [...others, groupRef(group)] : others });
            moveCounts(groupIds(current), groupIds(next));
            renderCard(card, next);
            syncSections();
        };

        apply(checked);
        pending(card, 1);

        try {
            const url = (checked ? note.urls.attach_group : note.urls.detach_group).replace(GROUP_PLACEHOLDER, String(group.id));
            const response = await request(url, { method: checked ? 'POST' : 'DELETE' });
            pending(card, -1);
            settle(card, response.note);

            return response.note;
        } catch (error) {
            pending(card, -1);
            apply(!checked);
            failed(error);

            return null;
        }
    }

    /** Optimistically replaces a note's groups (Clear, the no-JS form), then syncs them on the server. */
    async function syncNoteGroups(card, ids) {
        const note = readNote(card);
        const next = normalize({ ...note, groups: ids.map((id) => store.find(id)).filter(Boolean) });
        moveCounts(groupIds(note), groupIds(next));
        renderCard(card, next);
        syncSections();
        pending(card, 1);

        try {
            const response = await request(note.urls.groups, { method: 'PUT', body: { note_group_ids: groupIds(next) } });
            pending(card, -1);
            settle(card, response.note);

            return response.note;
        } catch (error) {
            pending(card, -1);
            moveCounts(groupIds(readNote(card)), groupIds(note));
            renderCard(card, { ...readNote(card), groups: note.groups });
            syncSections();
            failed(error);

            return null;
        }
    }

    /** Opens the Group Picker for a card: ticks save at once and the card re-renders from the answer. */
    function openCardPicker(card, anchor, after = () => {}) {
        picker.open({
            anchor,
            selectedIds: groupIds(readNote(card)),
            onToggle: async (group, checked) => {
                const note = await toggleNoteGroup(card, group, checked);
                after(note);

                return Boolean(note);
            },
            onClear: async () => {
                const note = await syncNoteGroups(card, []);
                after(note);

                return Boolean(note);
            },
        });
    }

    async function remove(card) {
        const note = readNote(card);
        const restore = placeOf(card);
        const focusNext = card.nextElementSibling ?? card.previousElementSibling;
        const hadFocus = card.contains(document.activeElement);

        card.remove();
        moveCounts(groupIds(note), null);
        setTotal(total - 1);
        syncSections();

        if (hadFocus) {
            (focusNext?.querySelector('[data-note-open]') ?? root.querySelector('#notes-search') ?? root.querySelector('[data-note-new]'))?.focus();
        }

        try {
            const response = await request(note.urls.destroy, { method: 'DELETE' });
            toast(t('trashed'), 'info', {
                timeout: UNDO_TIMEOUT,
                icon: TRASH_ICON,
                dismissLabel: t('dismiss'),
                action: {
                    label: t('undo'),
                    icon: UNDO_ICON,
                    onClick: async () => {
                        try {
                            const restored = await request(response.undo_url, { method: 'POST' });
                            renderCard(card, restored.note);
                            restore();
                            moveCounts(null, groupIds(readNote(card)));
                            setTotal(total + 1);
                            card.querySelector('[data-note-open]')?.focus();
                        } catch (error) {
                            failed(error);
                        }
                    },
                },
            });
        } catch (error) {
            restore();
            moveCounts(null, groupIds(note));
            setTotal(total + 1);
            failed(error);
        }
    }

    root.addEventListener('click', (event) => {
        const open = event.target.closest('[data-note-open]');

        if (open && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            event.preventDefault();
            editor.open(open.closest('[data-note]'));

            return;
        }

        const trigger = event.target.closest('[data-note] [data-group-trigger]');

        if (trigger) {
            event.preventDefault();
            openCardPicker(trigger.closest('[data-note]'), trigger);
        }
    });

    // List rows on phones: "⋯" opens Pin / Unpin · Groups… · Delete.
    const actionsMenu = root.querySelector('[data-note-actions-menu]');
    let actionsFor = null;
    const closeActions = (focusButton = true) => {
        if (actionsMenu.hidden) {
            return;
        }

        actionsMenu.hidden = true;
        const button = actionsFor?.querySelector('[data-note-more]');
        button?.setAttribute('aria-expanded', 'false');

        if (focusButton && button?.isConnected) {
            button.focus();
        }
    };

    root.addEventListener('click', (event) => {
        const more = event.target.closest('[data-note-more]');

        if (!more) {
            return;
        }

        const card = more.closest('[data-note]');

        if (!actionsMenu.hidden && actionsFor === card) {
            closeActions();

            return;
        }

        const pinned = Boolean(readNote(card).is_pinned);
        const pinItem = actionsMenu.querySelector('[data-action="pin"]');
        actionsFor = card;
        pinItem.toggleAttribute('data-pinned', pinned);
        actionsMenu.querySelector('[data-action-pin-label]').textContent = pinned ? t('unpinShort') : t('pinShort');
        actionsMenu.hidden = false;
        placeNear(actionsMenu, more);
        more.setAttribute('aria-expanded', 'true');
        actionsMenu.querySelector('[role="menuitem"]').focus();
    });
    actionsMenu.addEventListener('click', (event) => {
        const item = event.target.closest('[data-action]');
        const card = actionsFor;

        if (!item || !card) {
            return;
        }

        closeActions(item.dataset.action === 'pin');

        if (item.dataset.action === 'pin') {
            togglePin(card);
        } else if (item.dataset.action === 'group') {
            openCardPicker(card, card.querySelector('[data-note-more]'));
        } else {
            remove(card);
        }
    });
    actionsMenu.addEventListener('keydown', (event) => {
        const items = [...actionsMenu.querySelectorAll('[role="menuitem"]')];

        if (event.key === 'Escape') {
            event.preventDefault();
            closeActions();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const index = items.indexOf(document.activeElement) + (event.key === 'ArrowDown' ? 1 : -1);
            items[(index + items.length) % items.length].focus();
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (!actionsMenu.hidden && !actionsMenu.contains(event.target) && !event.target.closest('[data-note-more]')) {
            closeActions(false);
        }
    });
    window.addEventListener('scroll', () => closeActions(false), { passive: true });

    root.addEventListener('submit', (event) => {
        const form = event.target;
        const card = form.closest('[data-note]');

        if (!card) {
            return;
        }

        if (form.matches('[data-note-pin-form]')) {
            event.preventDefault();
            togglePin(card);
        } else if (form.matches('[data-note-group-form]')) {
            event.preventDefault();
            form.closest('details').open = false;
            syncNoteGroups(card, [...form.querySelectorAll('input[name="note_group_ids[]"]:checked')].map((input) => Number(input.value)));
        } else if (form.matches('[data-note-delete-form]')) {
            event.preventDefault();
            remove(card);
        }
    });

    /**
     * Wires a composer / editor groups field: its trigger opens the picker; `handlers` decide what a tick does
     * (onToggle(group, checked) / onClear() → bool). The ticks live in the field's hidden <select multiple>.
     */
    function bindGroupField(field, handlers) {
        const select = field?.querySelector('[data-note-group-select]');
        const trigger = field?.querySelector('[data-group-picker-trigger]');

        if (!select || !trigger) {
            return { open: () => {}, select: null };
        }

        const open = (anchor = trigger) => picker.open({
            anchor,
            selectedIds: selectedGroupIds(select, store),
            onToggle: (group, checked) => handlers.onToggle(group, checked),
            onClear: () => handlers.onClear(),
        });

        trigger.addEventListener('click', () => open());

        return { open, select };
    }

    /** Picker handlers that only tick the field's select (nothing is saved until the note is). */
    const localTicks = (getSelect, onChange) => ({
        onToggle(group, checked) {
            const select = getSelect();
            const ids = new Set(selectedGroupIds(select, store));

            if (checked) {
                ids.add(group.id);
            } else {
                ids.delete(group.id);
            }

            setSelectedGroups(select, [...ids], store, t);
            onChange();

            return true;
        },
        onClear() {
            setSelectedGroups(getSelect(), [], store, t);
            onChange();

            return true;
        },
    });

    // ── Composer ────────────────────────────────────────────────────────────
    const composer = root.querySelector('[data-note-composer]');
    const composerApi = composer ? initComposer(composer) : null;

    function initComposer(form) {
        const title = form.querySelector('[name="title"]');
        const content = form.querySelector('[name="content"]');
        const pin = form.querySelector('[data-composer-pin]');
        const pinShortcut = form.querySelector('[data-composer-shortcut="pin"]');
        const error = form.querySelector('[data-composer-error-text]');
        const close = form.querySelector('[data-composer-close]');
        let group = null;
        const groupField = bindGroupField(form.querySelector('[data-note-group-field]'), localTicks(() => group, () => {
            form.dataset.noteTone = selectedColor(group, store);
        }));
        group = groupField.select;
        let quiet = false;

        close.hidden = false;

        const isEmpty = () => isBlank(title.value) && isBlank(content.value);
        const clearError = () => {
            delete form.dataset.error;
            [title, content].forEach((field) => {
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
            });
        };
        const showComposerError = (message) => {
            form.dataset.error = '';
            error.textContent = message;
            [title, content].forEach((field) => {
                field.setAttribute('aria-invalid', 'true');
                field.setAttribute('aria-describedby', 'composer-error');
            });
        };
        const syncPin = () => pinShortcut.setAttribute('aria-pressed', String(pin.checked));
        const expand = (focus = content) => {
            form.dataset.state = 'expanded';
            autoGrow(content);
            focus?.focus();
        };
        const collapse = () => {
            form.dataset.state = 'collapsed';
            content.style.height = '';
        };
        const reset = () => {
            form.reset();
            setSelectedGroups(group, [], store, t);
            form.dataset.noteTone = 'default';
            syncPin();
            clearError();
        };

        if (form.dataset.error === undefined && isEmpty()) {
            collapse();
        }

        content.addEventListener('focus', () => {
            if (!quiet && form.dataset.state === 'collapsed') {
                expand(null);
            }
        });
        content.addEventListener('input', () => {
            if (form.dataset.state === 'collapsed') {
                expand(null);
            }
            autoGrow(content);
            clearError();
        });
        title.addEventListener('input', clearError);
        pin.addEventListener('change', syncPin);

        form.querySelector('[data-composer-shortcut="group"]').addEventListener('click', () => {
            expand(null);
            groupField.open();
        });
        pinShortcut.addEventListener('click', () => {
            pin.checked = !pin.checked;
            syncPin();
            expand();
        });

        const dismiss = () => {
            if (isEmpty()) {
                reset();
                collapse();
            } else {
                form.requestSubmit();
            }
        };
        close.addEventListener('click', dismiss);
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && form.dataset.state === 'expanded') {
                event.preventDefault();
                dismiss();
            }
        });
        form.addEventListener('focusout', () => {
            requestAnimationFrame(() => {
                if (!picker.isOpen() && !form.contains(document.activeElement) && isEmpty() && form.dataset.error === undefined) {
                    collapse();
                }
            });
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (isEmpty()) {
                showComposerError(t('blank'));
                title.focus();

                return;
            }

            const save = form.querySelector('[type="submit"]');
            save.disabled = true;

            try {
                const response = await request(form.action, {
                    method: 'POST',
                    body: { title: title.value, content: content.value, note_group_ids: selectedGroupIds(group, store), is_pinned: pin.checked },
                });
                gridFor(response.note.is_pinned).prepend(createCard(response.note));
                moveCounts(null, groupIds(response.note));
                setTotal(total + 1);
                syncSections();
                reset();
                collapse();
                quiet = true;
                content.focus();
                quiet = false;
            } catch (error) {
                if (error?.status === 422) {
                    showComposerError(errorText(error, t('error')));
                } else {
                    failed(error);
                }
            } finally {
                save.disabled = false;
            }
        });

        return { expand: () => expand(title) };
    }

    // ── Editor dialog / mobile sheet ────────────────────────────────────────
    const editor = initEditor(root.querySelector('[data-note-editor]'));

    function initEditor(dialog) {
        const form = dialog.querySelector('[data-editor-form]');
        const title = dialog.querySelector('[data-editor-title]');
        const content = dialog.querySelector('[data-editor-content]');
        const heading = dialog.querySelector('[data-editor-heading]');
        const state = { card: null, note: null, pinned: false, timer: null, saving: null, queued: false, changed: false, returnFocus: null };

        const setStatus = (status) => dialog.querySelectorAll('[data-editor-status]').forEach((node) => {
            node.dataset.status = status;
        });
        const status = () => dialog.querySelector('[data-editor-status]').dataset.status;
        const setPinned = (pinned) => {
            state.pinned = pinned;
            dialog.querySelectorAll('[data-editor-pin]').forEach((button) => {
                button.setAttribute('aria-pressed', String(pinned));
                button.title = pinned ? t('unpin') : t('pin');
            });
        };
        const setTime = (note) => dialog.querySelectorAll('[data-editor-time]').forEach((node) => {
            node.textContent = note?.updated_human ? t('edited', { time: note.updated_human }) : '';
        });
        /** Takes the server's note (keeping group ticks still in flight) into the card and the dialog. */
        const adopt = (note) => {
            if (state.card) {
                settle(state.card, note);
                state.note = readNote(state.card);
            } else {
                state.note = note;
            }

            setTime(state.note);
        };
        const syncGroupsFromCard = () => {
            if (state.card) {
                state.note = readNote(state.card);
                setSelectedGroups(group, groupIds(state.note), store, t);
                dialog.dataset.noteTone = state.note.color;
            } else {
                dialog.dataset.noteTone = selectedColor(group, store);
            }
        };

        let group = null;
        const local = localTicks(() => group, syncGroupsFromCard);
        const groupField = bindGroupField(dialog.querySelector('[data-note-group-field]'), {
            // A saved note ticks groups on the server at once; a note not created yet keeps them until its first save.
            async onToggle(picked, checked) {
                if (!state.card) {
                    return local.onToggle(picked, checked);
                }

                setStatus('saving');
                const note = await toggleNoteGroup(state.card, picked, checked);
                syncGroupsFromCard();
                setStatus(note ? 'saved' : 'error');

                return Boolean(note);
            },
            async onClear() {
                if (!state.card) {
                    return local.onClear();
                }

                setStatus('saving');
                const note = await syncNoteGroups(state.card, []);
                syncGroupsFromCard();
                setStatus(note ? 'saved' : 'error');

                return Boolean(note);
            },
        });
        group = groupField.select;

        async function save() {
            clearTimeout(state.timer);
            state.timer = null;

            if (state.saving) {
                state.queued = true;

                return state.saving;
            }

            if (isBlank(title.value) && isBlank(content.value)) {
                setStatus('idle');

                return null;
            }

            setStatus('saving');
            state.saving = (async () => {
                try {
                    if (!state.note) {
                        const ticked = selectedGroupIds(group, store);
                        const response = await request(root.dataset.storeUrl, {
                            method: 'POST',
                            body: { title: title.value, content: content.value, note_group_ids: ticked, is_pinned: state.pinned },
                        });
                        state.card = createCard(response.note);
                        gridFor(response.note.is_pinned).prepend(state.card);
                        moveCounts(null, groupIds(readNote(state.card)));
                        setTotal(total + 1);
                        syncSections();
                        adopt(response.note);

                        // Groups ticked while the note was being created.
                        const now = selectedGroupIds(group, store);

                        if (!sameIds(now, ticked) && !(await syncNoteGroups(state.card, now))) {
                            throw new Error('Group sync failed');
                        }

                        syncGroupsFromCard();
                    } else {
                        const response = await request(state.note.urls.update, { method: 'PUT', body: { title: title.value, content: content.value } });
                        adopt(response.note);
                    }

                    state.changed = true;
                    setStatus('saved');
                } catch {
                    setStatus('error');
                } finally {
                    state.saving = null;
                }
            })();
            await state.saving;

            if (state.queued) {
                state.queued = false;
                await save();
            }

            return state.note;
        }

        const schedule = () => {
            clearTimeout(state.timer);
            setStatus('idle');
            state.timer = setTimeout(save, AUTOSAVE_DELAY);
        };

        /** Flushes a pending autosave, then closes; a failed save keeps the dialog open (closing again discards). */
        async function close() {
            const hadPending = Boolean(state.timer);

            if (hadPending) {
                await save();
            } else if (state.saving) {
                await state.saving;
            }

            if (hadPending && status() === 'error') {
                return;
            }

            dialog.close();
        }

        dialog.addEventListener('close', () => {
            if (state.card && state.changed && state.card.isConnected) {
                moveToTop(state.card, readNote(state.card).is_pinned);
            }

            const target = state.card?.isConnected && !state.card.hidden ? state.card.querySelector('[data-note-open]') : state.returnFocus;
            Object.assign(state, { card: null, note: null, changed: false });
            target?.focus();
        });
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            close();
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) {
                close();
            }
        });
        form.addEventListener('submit', (event) => event.preventDefault());
        dialog.querySelectorAll('[data-editor-close]').forEach((button) => button.addEventListener('click', close));
        dialog.querySelectorAll('[data-editor-save]').forEach((button) => button.addEventListener('click', async () => {
            if (state.timer || status() === 'error' || (!state.note && !(isBlank(title.value) && isBlank(content.value)))) {
                await save();
            } else if (state.saving) {
                await state.saving;
            }

            if (status() !== 'error') {
                dialog.close();
            }
        }));
        dialog.querySelectorAll('[data-editor-retry]').forEach((button) => button.addEventListener('click', save));
        dialog.querySelector('[data-editor-group-shortcut]')?.addEventListener('click', (event) => groupField.open(event.currentTarget));

        [title, content].forEach((field) => field.addEventListener('input', () => {
            autoGrow(content);
            schedule();
        }));

        dialog.querySelectorAll('[data-editor-pin]').forEach((button) => button.addEventListener('click', async () => {
            setPinned(!state.pinned);

            if (!state.card) {
                return;
            }

            setStatus('saving');
            const note = await togglePin(state.card);

            if (note) {
                state.note = readNote(state.card);
                setTime(state.note);
                setStatus('saved');
            } else {
                setPinned(!state.pinned);
                setStatus('error');
            }
        }));

        dialog.querySelectorAll('[data-editor-delete]').forEach((button) => button.addEventListener('click', () => {
            clearTimeout(state.timer);
            state.timer = null;
            const card = state.card;
            state.card = null;
            dialog.close();

            if (card) {
                remove(card);
            }
        }));

        return {
            /** Re-reads the open note's groups and colour after a group changed elsewhere. */
            refresh() {
                if (dialog.open) {
                    syncGroupsFromCard();
                }
            },
            open(card) {
                const note = card ? readNote(card) : null;
                Object.assign(state, { card, note, timer: null, queued: false, changed: false, returnFocus: document.activeElement });
                heading.textContent = note ? t('editNote') : t('newNote');
                title.value = note?.title ?? '';
                content.value = note?.content ?? '';
                dialog.dataset.noteTone = note?.color ?? 'default';
                setSelectedGroups(group, groupIds(note), store, t);
                setPinned(Boolean(note?.is_pinned));
                setTime(note);
                setStatus('idle');
                dialog.showModal();
                autoGrow(content);

                if (note) {
                    content.focus();
                    content.setSelectionRange(content.value.length, content.value.length);
                    content.scrollTop = 0;
                } else {
                    title.focus();
                }
            },
        };
    }

    // ── Live search ─────────────────────────────────────────────────────────
    // ~300ms after typing stops the results region is fetched from this page (same group / view) and swapped in.
    const filterForm = root.querySelector('[data-note-filters]');
    const searchInput = root.querySelector('#notes-search');
    const searchClear = root.querySelector('[data-search-clear]');
    const searchSpinner = root.querySelector('[data-search-spinner]');
    let searchTimer = null;
    let searchController = null;

    async function runSearch(force = false) {
        const term = searchInput.value.trim();

        if (!force && term === (root.dataset.search ?? '')) {
            return;
        }

        const url = new URL(window.location.href);

        if (term) {
            url.searchParams.set('q', term);
        } else {
            url.searchParams.delete('q');
        }

        url.searchParams.delete('page');
        searchController?.abort();
        const controller = new AbortController();
        searchController = controller;
        results().setAttribute('aria-busy', 'true');
        searchSpinner?.classList.remove('hidden');

        try {
            const page = await fetchDocument(url, controller.signal);
            const next = page.querySelector('[data-notes-results]');
            const pageRoot = page.querySelector('[data-notes]');

            if (!next || !pageRoot) {
                throw new Error('Unexpected response');
            }

            closeActions(false);
            results().replaceWith(document.importNode(next, true));
            root.dataset.search = term;
            total = Number(pageRoot.dataset.total ?? total);
            ungrouped = Number(pageRoot.dataset.ungroupedCount ?? ungrouped);
            window.history.replaceState(window.history.state, '', url);

            if (searchClear) {
                const cleared = new URL(url);
                cleared.searchParams.delete('q');
                searchClear.href = cleared.toString();
                searchClear.hidden = term === '';
            }

            cards().forEach((card) => renderCard(card, readNote(card)));
            syncSections();
            setTotal(total);
            live.textContent = choice(t('found'), Number(next.dataset.resultCount ?? 0));
        } catch (error) {
            if (error?.name !== 'AbortError') {
                live.textContent = t('searchFailed');
            }
        } finally {
            if (searchController === controller) {
                searchController = null;
                results().removeAttribute('aria-busy');
                searchSpinner?.classList.add('hidden');
            }
        }
    }

    if (filterForm && searchInput) {
        searchInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => runSearch(), SEARCH_DELAY);
        });
        // Enter searches at once (the no-JS form submits the same query).
        filterForm.addEventListener('submit', (event) => {
            event.preventDefault();
            clearTimeout(searchTimer);
            runSearch(true);
        });
        searchClear?.addEventListener('click', (event) => {
            event.preventDefault();
            searchInput.value = '';
            clearTimeout(searchTimer);
            runSearch();
            searchInput.focus();
        });
    }

    // ── "New note" buttons, FAB and empty-state CTA ─────────────────────────
    // Delegated: the empty-state CTA is re-rendered by live search.
    root.addEventListener('click', (event) => {
        const link = event.target.closest('[data-note-new]');

        if (!link) {
            return;
        }

        event.preventDefault();

        if (isDesktop() && composerApi) {
            composerApi.expand();
        } else {
            editor.open(null);
        }
    });

    root.querySelectorAll('textarea[data-autogrow]').forEach((textarea) => {
        if (!isBlank(textarea.value)) {
            autoGrow(textarea);
        }
    });

    refreshChips();
}
