{{-- "⋯" menu of a list row on phones (Figma "Note Row / Mobile" 166:7472): Pin / Unpin · Move to group · Delete. --}}
<div data-note-actions-menu role="menu" hidden aria-label="{{ __('Note actions') }}"
     class="fixed z-50 w-56 rounded-xl border border-line bg-surface-raised p-1.5 text-sm text-fg shadow-lg">
    <button type="button" role="menuitem" data-action="pin" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2.5 text-start hover:bg-subtle focus-visible:bg-subtle">
        <x-ui.icon name="pin" size="18" class="shrink-0 text-icon-primary" />
        <span data-action-pin-label>{{ __('Pin note') }}</span>
    </button>
    <button type="button" role="menuitem" data-action="group" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2.5 text-start hover:bg-subtle focus-visible:bg-subtle">
        <x-ui.icon name="tag" size="18" class="shrink-0 text-icon-primary" />
        {{ __('Move to group') }}
    </button>
    <div class="py-1" aria-hidden="true"><div class="h-px bg-line-subtle"></div></div>
    <button type="button" role="menuitem" data-action="delete" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2.5 text-start text-fg-danger hover:bg-danger-subtle focus-visible:bg-danger-subtle">
        <x-ui.icon name="trash" size="18" class="shrink-0" />
        {{ __('Delete note') }}
    </button>
</div>
