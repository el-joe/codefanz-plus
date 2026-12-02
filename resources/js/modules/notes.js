/**
 * Admin Notes page ([data-notes], admin/notes/index): progressive enhancement of a page that already works with
 * plain forms. Adds the collapsing composer, the editor dialog / mobile sheet with debounced autosave, optimistic
 * pin, regroup and delete (with Undo), note groups (picker, chip menu, Manage dialog — see note-groups.js) and the
 * grid / list switch. Note text is only ever written with textContent / value.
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
    selectedGroup,
    setSelectedGroup,
    showError,
    syncGroupSelect,
} from './note-groups';

const AUTOSAVE_DELAY = 800;
const UNDO_TIMEOUT = 6000;
const VIEW_KEY = 'codefanz-notes-view';
const PLURAL_ORDER = ['zero', 'one', 'two', 'few', 'many', 'other'];
const TRASH_ICON = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>';
const UNDO_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="rtl:-scale-x-100"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg>';

const isBlank = (value) => (value ?? '').trim() === '';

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
    const sections = {
        pinned: root.querySelector('[data-notes-section="pinned"]'),
        others: root.querySelector('[data-notes-section="others"]'),
    };
    const gridFor = (pinned) => sections[pinned ? 'pinned' : 'others'].querySelector('[data-notes-grid]');
    const emptyState = root.querySelector('[data-notes-empty]');
    const filters = root.querySelector('[data-notes-filters]');
    const countBadge = root.querySelector('[data-notes-count]');
    const activeGroup = root.dataset.activeGroup ?? '';
    let total = Number(root.dataset.total ?? 0);

    root.dataset.enhanced = 'true';

    const readNote = (card) => JSON.parse(card.dataset.noteJson);
    const cards = () => [...root.querySelectorAll('[data-notes-grid] > [data-note]')];
    const failed = (error) => toast(errorText(error, t('error')), 'danger');

    // ── Groups ──────────────────────────────────────────────────────────────
    const store = createGroupStore(root);
    const groupedTotal = () => store.all().reduce((sum, group) => sum + (group.notes_count ?? 0), 0);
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
    const refreshChips = () => renderGroupChips(root, store, { total, activeGroup, chipUrl, t });
    const groupSelects = () => [...root.querySelectorAll('[data-note-group-select]')];
    const picker = createGroupPicker(root.querySelector('[data-group-picker]'), store, { t, ungroupedCount: () => Math.max(0, total - groupedTotal()) });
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
        // A renamed / recoloured group recolours all of its cards at once; a deleted group leaves them ungrouped.
        if (event.type === 'update' || event.type === 'delete') {
            const { group } = event;
            cards().filter((card) => readNote(card).group?.id === group.id).forEach((card) => {
                const note = readNote(card);
                renderCard(card, event.type === 'delete'
                    ? { ...note, color: 'default', group: null }
                    : { ...note, color: group.color, group: { id: group.id, name: group.name, color: group.color } });
            });

            if (editor.current()?.group?.id === group.id) {
                editor.refresh();
            }
        }

        groupSelects().forEach((select) => syncGroupSelect(select, store, t));
        const composerSelect = composer?.querySelector('[data-note-group-select]');

        if (composer && composerSelect) {
            composer.dataset.noteTone = selectedGroup(composerSelect).color;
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

        if (event.target.closest('[data-open-manage]')) {
            manager.open();

            return;
        }

        const newGroup = event.target.closest('[data-new-group] > summary');

        if (newGroup) {
            event.preventDefault();
            picker.open({ anchor: newGroup, createOnly: true });
        }
    });
    root.querySelectorAll('[data-open-manage]').forEach((button) => {
        button.hidden = false;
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

    function syncSections() {
        const pinnedCount = gridFor(true).children.length;
        const othersCount = gridFor(false).children.length;

        sections.pinned.hidden = pinnedCount === 0;
        sections.others.hidden = othersCount === 0;
        root.querySelector('[data-notes-others-heading]')?.classList.toggle('sr-only', pinnedCount === 0);
        emptyState.hidden = pinnedCount + othersCount > 0;

        if (filters && total > 0) {
            filters.hidden = false;
        }
    }

    /** Writes a note into a card (also used for template clones). The same markup serves grid and list views. */
    function renderCard(card, note) {
        card.dataset.noteJson = JSON.stringify(note);
        card.dataset.noteTone = note.color ?? 'default';
        card.dataset.titled = String(!isBlank(note.title));
        card.dataset.pinned = String(Boolean(note.is_pinned));

        card.querySelector('[data-note-title]').textContent = note.title ?? '';
        const body = card.querySelector('[data-note-body]');
        body.textContent = note.content ?? '';
        body.hidden = isBlank(note.content);

        const tag = card.querySelector('[data-note-group-tag]');
        tag.hidden = !note.group;
        tag.querySelector('[data-note-group-dot]').dataset.noteTone = note.group?.color ?? 'default';
        tag.querySelector('[data-note-group-name]').textContent = note.group?.name ?? '';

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
            form.action = note.urls.group;
        });
    }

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
            renderCard(card, response.note);

            return response.note;
        } catch (error) {
            renderCard(card, note);
            restore();
            failed(error);

            return null;
        }
    }

    /** Optimistic move to a group (null = No group): the card recolours and the chip counts follow at once. */
    async function regroup(card, group) {
        const note = readNote(card);
        const fromId = note.group?.id ?? null;
        const toId = group?.id ?? null;

        if (fromId === toId) {
            return note;
        }

        renderCard(card, { ...note, color: group?.color ?? 'default', group: group ? { id: group.id, name: group.name, color: group.color } : null });
        store.adjustCount(fromId, -1);
        store.adjustCount(toId, 1);

        try {
            const response = await request(note.urls.group, { method: 'PATCH', body: { note_group_id: toId } });
            renderCard(card, response.note);

            return response.note;
        } catch (error) {
            renderCard(card, note);
            store.adjustCount(toId, -1);
            store.adjustCount(fromId, 1);
            failed(error);

            return null;
        }
    }

    async function remove(card) {
        const note = readNote(card);
        const restore = placeOf(card);
        const focusNext = card.nextElementSibling ?? card.previousElementSibling;
        const hadFocus = card.contains(document.activeElement);

        card.remove();
        store.adjustCount(note.group?.id, -1);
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
                            store.adjustCount(restored.note.group?.id, 1);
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
            store.adjustCount(note.group?.id, 1);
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
            const card = trigger.closest('[data-note]');
            picker.open({ anchor: trigger, selectedId: readNote(card).group?.id ?? null, onSelect: (group) => regroup(card, group) });
        }
    });

    // List rows on phones: "⋯" opens Pin / Unpin · Move to group · Delete.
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

        actionsFor = card;
        actionsMenu.querySelector('[data-action-pin-label]').textContent = readNote(card).is_pinned ? t('unpin') : t('pin');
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

        closeActions(item.dataset.action !== 'delete');

        if (item.dataset.action === 'pin') {
            togglePin(card);
        } else if (item.dataset.action === 'group') {
            picker.open({ anchor: card.querySelector('[data-note-more]'), selectedId: readNote(card).group?.id ?? null, onSelect: (group) => regroup(card, group) });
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
            const id = event.submitter?.value ? Number(event.submitter.value) : null;
            regroup(card, id ? store.find(id) : null);
        } else if (form.matches('[data-note-delete-form]')) {
            event.preventDefault();
            remove(card);
        }
    });

    /** Opens the picker for a composer / editor group field and writes the choice back into its select. */
    function bindGroupField(field, onChange) {
        const select = field?.querySelector('[data-note-group-select]');
        const trigger = field?.querySelector('[data-group-picker-trigger]');

        if (!select || !trigger) {
            return { open: () => {} };
        }

        const open = (anchor = trigger) => picker.open({
            anchor,
            selectedId: selectedGroup(select).id,
            onSelect: (group) => {
                setSelectedGroup(select, group?.id ?? null, store, t);
                onChange(selectedGroup(select), group);
            },
        });

        trigger.addEventListener('click', () => open());
        select.addEventListener('change', () => {
            setSelectedGroup(select, selectedGroup(select).id, store, t);
            onChange(selectedGroup(select), store.find(selectedGroup(select).id));
        });

        return { open, select };
    }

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
        const groupField = bindGroupField(form.querySelector('[data-note-group-field]'), ({ color }) => {
            form.dataset.noteTone = color;
        });
        const group = groupField.select;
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
            setSelectedGroup(group, null, store, t);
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
                const pickerOpen = root.querySelector('[data-group-picker]').open;

                if (!pickerOpen && !form.contains(document.activeElement) && isEmpty() && form.dataset.error === undefined) {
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
                    body: { title: title.value, content: content.value, note_group_id: selectedGroup(group).id, is_pinned: pin.checked },
                });
                gridFor(response.note.is_pinned).prepend(createCard(response.note));
                store.adjustCount(response.note.group?.id, 1);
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
        const adopt = (note) => {
            state.note = note;
            setTime(note);

            if (state.card) {
                renderCard(state.card, note);
            }
        };

        const groupField = bindGroupField(dialog.querySelector('[data-note-group-field]'), async (picked, group) => {
            dialog.dataset.noteTone = picked.color;

            if (!state.card) {
                return;
            }

            setStatus('saving');
            const note = await regroup(state.card, group ?? null);

            if (note) {
                adopt(note);
                setStatus('saved');
            } else {
                setSelectedGroup(groupField.select, state.note?.group?.id ?? null, store, t);
                dialog.dataset.noteTone = state.note?.color ?? 'default';
                setStatus('error');
            }
        });
        const group = groupField.select;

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
                        const response = await request(root.dataset.storeUrl, {
                            method: 'POST',
                            body: { title: title.value, content: content.value, note_group_id: selectedGroup(group).id, is_pinned: state.pinned },
                        });
                        state.card = createCard(response.note);
                        gridFor(response.note.is_pinned).prepend(state.card);
                        store.adjustCount(response.note.group?.id, 1);
                        setTotal(total + 1);
                        syncSections();
                        adopt(response.note);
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
            const pending = Boolean(state.timer);

            if (pending) {
                await save();
            } else if (state.saving) {
                await state.saving;
            }

            if (pending && status() === 'error') {
                return;
            }

            dialog.close();
        }

        dialog.addEventListener('close', () => {
            if (state.card && state.changed && state.card.isConnected) {
                moveToTop(state.card, readNote(state.card).is_pinned);
            }

            const target = state.card?.isConnected ? state.card.querySelector('[data-note-open]') : state.returnFocus;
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
                adopt(note);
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
            current: () => (dialog.open ? (state.card ? readNote(state.card) : null) : null),
            refresh() {
                if (state.card) {
                    state.note = readNote(state.card);
                    dialog.dataset.noteTone = state.note.color ?? 'default';
                    setSelectedGroup(group, state.note.group?.id ?? null, store, t);
                }
            },
            open(card) {
                const note = card ? readNote(card) : null;
                Object.assign(state, { card, note, timer: null, queued: false, changed: false, returnFocus: document.activeElement });
                heading.textContent = note ? t('editNote') : t('newNote');
                title.value = note?.title ?? '';
                content.value = note?.content ?? '';
                dialog.dataset.noteTone = note?.color ?? 'default';
                setSelectedGroup(group, note?.group?.id ?? null, store, t);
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

    // ── "New note" buttons, FAB and empty-state CTA ─────────────────────────
    root.querySelectorAll('[data-note-new]').forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault();

        if (isDesktop() && composerApi) {
            composerApi.expand();
        } else {
            editor.open(null);
        }
    }));

    root.querySelectorAll('textarea[data-autogrow]').forEach((textarea) => {
        if (!isBlank(textarea.value)) {
            autoGrow(textarea);
        }
    });

    refreshChips();
}
