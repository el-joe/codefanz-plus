/**
 * Toast notifications rendered into the [data-toast-region] live region.
 *
 * toast(message, tone, timeout) shows a plain toast. Passing an options object instead of the timeout adds an action
 * (Figma Notes "Soft delete → toast with Undo"): { timeout, icon: '<svg…>', action: { label, icon, onClick } } renders
 * the dark inverse toast with the action button and a dismiss button. Icons are trusted markup from our own modules.
 */
const X_ICON = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';

export function toast(message, tone = 'success', options = 5000) {
    const region = document.querySelector('[data-toast-region]');

    if (!region || !message) {
        return null;
    }

    const { timeout = 5000, action = null, icon = null, dismissLabel = 'Dismiss' } = typeof options === 'number' ? { timeout: options } : options;

    const tones = {
        success: 'border-line-success',
        danger: 'border-line-danger',
        info: 'border-line-info',
    };

    const item = document.createElement('div');
    item.setAttribute('role', tone === 'danger' ? 'alert' : 'status');

    if (!action) {
        item.className = `pointer-events-auto w-full max-w-sm rounded-lg border-s-4 ${tones[tone] ?? tones.info} bg-surface-raised px-4 py-3 text-sm text-fg shadow-lg`;
        item.textContent = message;
        region.append(item);

        if (tone !== 'danger') {
            setTimeout(() => item.remove(), timeout);
        }

        return item;
    }

    item.className = 'pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-lg bg-inverse py-2 ps-4 pe-2 text-sm text-fg-inverse shadow-lg';

    if (icon) {
        item.insertAdjacentHTML('beforeend', icon);
    }

    const text = document.createElement('span');
    text.className = 'min-w-0 flex-1';
    text.textContent = message;
    item.append(text);

    let timer = null;
    const close = () => {
        clearTimeout(timer);
        item.remove();
    };

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1.5 font-semibold text-brand-300 hover:bg-white/10 dark:text-brand-700 dark:hover:bg-black/10';
    button.innerHTML = action.icon ?? '';
    button.append(document.createTextNode(action.label));
    button.addEventListener('click', () => {
        close();
        action.onClick();
    });

    const dismiss = document.createElement('button');
    dismiss.type = 'button';
    dismiss.className = 'flex size-8 shrink-0 items-center justify-center rounded-full hover:bg-white/10 dark:hover:bg-black/10';
    dismiss.setAttribute('aria-label', dismissLabel);
    dismiss.innerHTML = X_ICON;
    dismiss.addEventListener('click', close);

    item.append(button, dismiss);
    region.append(item);

    // Keep the toast while the pointer or keyboard focus is on it, so the action stays reachable (WCAG 2.2.1).
    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(close, timeout);
    };
    item.addEventListener('mouseenter', () => clearTimeout(timer));
    item.addEventListener('mouseleave', schedule);
    item.addEventListener('focusin', () => clearTimeout(timer));
    item.addEventListener('focusout', schedule);
    schedule();

    return item;
}

export function init() {
    document.querySelectorAll('[data-flash]').forEach((node) => {
        toast(node.dataset.flash, node.dataset.tone ?? 'success');
        node.remove();
    });
}
