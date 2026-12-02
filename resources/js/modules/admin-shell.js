/**
 * Admin shell (layouts/admin): collapsible sidebar groups, the desktop icon rail with group flyouts, and the mobile
 * off-canvas drawer. Open/closed groups and the rail are per-browser conveniences kept in localStorage; the group holding
 * the current page is always expanded (server-rendered, data-active-group).
 */
const SIDEBAR_KEY = 'codefanz-admin-sidebar';
const GROUPS_KEY = 'codefanz-admin-nav-groups';
const desktop = window.matchMedia('(min-width: 64rem)');

const read = (key, fallback) => {
    try {
        return localStorage.getItem(key) ?? fallback;
    } catch {
        return fallback;
    }
};

const write = (key, value) => {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Storage can be unavailable (private mode, blocked site data); the UI still works for this page view.
    }
};

const storedGroups = () => {
    try {
        return JSON.parse(read(GROUPS_KEY, '{}')) || {};
    } catch {
        return {};
    }
};

export function init() {
    const shell = document.querySelector('[data-admin-shell]');

    if (!shell) {
        return;
    }

    const sidebar = shell.querySelector('[data-admin-sidebar]');
    const groups = [...shell.querySelectorAll('[data-nav-group]')];
    const isRail = () => desktop.matches && shell.dataset.collapsed === 'true';

    const setOpen = (group, open) => {
        group.dataset.open = open ? 'true' : 'false';
        group.querySelector('[data-nav-group-toggle]')?.setAttribute('aria-expanded', String(open));
    };

    // Expanded sidebar: active group + remembered groups. Icon rail: everything closed (flyouts open on demand).
    const restoreGroups = () => {
        const stored = storedGroups();
        groups.forEach((group) => setOpen(group, !isRail() && (group.hasAttribute('data-active-group') || stored[group.dataset.navGroup] === true)));
    };

    const closeFlyouts = (except = null) => {
        if (isRail()) {
            groups.filter((group) => group !== except).forEach((group) => setOpen(group, false));
        }
    };

    groups.forEach((group) => {
        const toggle = group.querySelector('[data-nav-group-toggle]');

        toggle?.addEventListener('click', () => {
            const open = group.dataset.open !== 'true';
            closeFlyouts(group);
            setOpen(group, open);

            if (!isRail()) {
                const stored = storedGroups();
                stored[group.dataset.navGroup] = open;
                write(GROUPS_KEY, JSON.stringify(stored));
            }
        });

        group.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isRail() && group.dataset.open === 'true') {
                setOpen(group, false);
                toggle?.focus();
            }
        });

        // Keyboard users moving on from a flyout close it.
        group.addEventListener('focusout', (event) => {
            if (isRail() && !group.contains(event.relatedTarget)) {
                setOpen(group, false);
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (isRail() && !event.target.closest('[data-nav-group]')) {
            closeFlyouts();
        }
    });

    // Desktop: collapse to an icon rail and back.
    const collapseButton = shell.querySelector('[data-sidebar-collapse]');
    const collapseLabel = shell.querySelector('[data-sidebar-collapse-label]');
    const syncCollapseButton = () => {
        const collapsed = shell.dataset.collapsed === 'true';
        collapseButton?.setAttribute('aria-pressed', String(collapsed));

        if (collapseButton && collapseLabel) {
            collapseLabel.textContent = collapsed ? collapseButton.dataset.labelExpand : collapseButton.dataset.labelCollapse;
        }
    };

    collapseButton?.addEventListener('click', () => {
        const collapsed = shell.dataset.collapsed !== 'true';

        if (collapsed) {
            shell.dataset.collapsed = 'true';
        } else {
            delete shell.dataset.collapsed;
        }

        write(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded');
        restoreGroups();
        syncCollapseButton();
    });

    // Mobile: off-canvas drawer.
    const openButton = shell.querySelector('[data-sidebar-open]');
    const backdrop = shell.querySelector('[data-sidebar-backdrop]');
    const closeDrawer = ({ restoreFocus = true } = {}) => {
        if (shell.dataset.drawer !== 'open') {
            return;
        }

        delete shell.dataset.drawer;
        backdrop.hidden = true;
        openButton?.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden');

        if (restoreFocus) {
            openButton?.focus();
        }
    };

    openButton?.addEventListener('click', () => {
        shell.dataset.drawer = 'open';
        backdrop.hidden = false;
        openButton.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden');
        (sidebar.querySelector('[aria-current="page"]') ?? sidebar.querySelector('a, button'))?.focus();
    });

    backdrop?.addEventListener('click', () => closeDrawer());
    shell.querySelector('[data-sidebar-close]')?.addEventListener('click', () => closeDrawer());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeDrawer();
        }
    });

    desktop.addEventListener('change', () => {
        closeDrawer({ restoreFocus: false });

        if (desktop.matches && read(SIDEBAR_KEY, 'expanded') === 'collapsed') {
            shell.dataset.collapsed = 'true';
        }

        restoreGroups();
        syncCollapseButton();
    });

    syncCollapseButton();
}
