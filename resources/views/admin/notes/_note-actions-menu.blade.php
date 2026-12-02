{{--
    "⋯" menu of a list row on phones (Figma "Note actions menu" 185:9971, open state 185:9725 / AR 185:9992): 224px,
    radius 12, 44px items with 18px icons — Pin / Unpin · Groups… (opens the Group Picker sheet) · divider · Delete.
--}}
<div data-note-actions-menu role="menu" hidden aria-label="{{ __('Note actions') }}"
     class="fixed z-50 w-56 rounded-xl border border-line bg-surface-raised p-1.5 text-sm/5 font-medium text-fg shadow-lg">
    <button type="button" role="menuitem" data-action="pin" class="group/pin flex h-11 w-full items-center gap-3 rounded-lg px-3 text-start hover:bg-subtle focus-visible:bg-subtle focus-visible:outline-none">
        <x-ui.icon name="pin" size="18" class="shrink-0 text-icon-primary group-data-pinned/pin:hidden" />
        <x-ui.icon name="pin-off" size="18" class="hidden shrink-0 text-icon-primary group-data-pinned/pin:block" />
        <span data-action-pin-label class="min-w-0 flex-1">{{ __('Pin') }}</span>
    </button>
    <button type="button" role="menuitem" data-action="group" aria-haspopup="dialog" class="flex h-11 w-full items-center gap-3 rounded-lg px-3 text-start hover:bg-subtle focus-visible:bg-subtle focus-visible:outline-none">
        <x-ui.icon name="tag" size="18" class="shrink-0 text-icon-primary" />
        <span class="min-w-0 flex-1">{{ __('Groups…') }}</span>
        <x-ui.icon name="chevron-right" size="16" class="shrink-0 text-icon-secondary rtl:-scale-x-100" />
    </button>
    <div class="py-1" aria-hidden="true"><div class="h-px bg-line-subtle"></div></div>
    <button type="button" role="menuitem" data-action="delete" class="flex h-11 w-full items-center gap-3 rounded-lg px-3 text-start text-fg-danger hover:bg-danger-subtle focus-visible:bg-danger-subtle focus-visible:outline-none">
        <x-ui.icon name="trash" size="18" class="shrink-0" />
        <span class="min-w-0 flex-1">{{ __('Delete') }}</span>
    </button>
</div>
