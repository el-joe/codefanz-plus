{{--
    Figma "Group Menu" (156:3240), opened from a group chip's "⋯": Rename (inline on the chip: Enter saves, Esc
    cancels) · Change color (inline 9-swatch grid, applies instantly) · Delete group (danger, confirms first).
--}}
<div data-group-menu role="menu" hidden aria-label="{{ __('Group options') }}"
     class="fixed z-50 w-56 rounded-xl border border-line bg-surface-raised p-1.5 text-sm text-fg shadow-lg">
    <button type="button" role="menuitem" data-menu-rename class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-start hover:bg-subtle focus-visible:bg-subtle">
        <x-ui.icon name="pencil" size="16" class="shrink-0 text-icon-primary" />
        {{ __('Rename') }}
    </button>
    <button type="button" role="menuitem" data-menu-color aria-expanded="false" class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-start hover:bg-subtle focus-visible:bg-subtle aria-expanded:bg-subtle">
        <x-ui.icon name="color-palette" size="16" class="shrink-0 text-icon-primary" />
        <span class="flex-1">{{ __('Change color') }}</span>
        <x-ui.icon name="chevron-right" size="16" class="shrink-0 text-icon-secondary rtl:-scale-x-100" />
    </button>
    <div data-menu-swatches hidden class="px-1.5 py-2">
        @include('admin.notes._swatches', ['name' => 'group-menu-color', 'size' => 'md', 'selected' => null, 'class' => 'grid grid-cols-5 gap-1'])
    </div>
    <div class="py-1" aria-hidden="true"><div class="h-px bg-line-subtle"></div></div>
    <button type="button" role="menuitem" data-menu-delete class="flex w-full items-center gap-2.5 rounded-lg px-2.5 py-2 text-start text-fg-danger hover:bg-danger-subtle focus-visible:bg-danger-subtle">
        <x-ui.icon name="trash" size="16" class="shrink-0" />
        {{ __('Delete group') }}
    </button>
</div>
