{{--
    Figma "Manage groups" dialog (157:2965) / mobile sheet (159:5402): rows of grip (drag, or focus it and use ↑/↓),
    colour button (swatch popover), name field (saves on Enter / leaving the field, Esc reverts), note count, delete
    (confirms). Add row at the bottom; footer "N of 30 groups" + Done. JavaScript only; rows come from <template>.
--}}
<dialog data-manage-groups aria-labelledby="manage-groups-title" aria-describedby="manage-groups-description"
        class="m-auto w-[min(560px,calc(100%-2rem))] max-w-none rounded-[20px] border border-line bg-surface-raised p-0 text-fg shadow-xl backdrop:bg-[rgb(10_13_23/0.48)] max-sm:h-dvh max-sm:max-h-none max-sm:w-full max-sm:rounded-none max-sm:border-0">
    <div class="flex max-h-[min(640px,calc(100dvh-4rem))] flex-col max-sm:h-full max-sm:max-h-none">
        <div class="flex items-start gap-3 px-5 pt-5 pb-3 max-sm:pt-[calc(1rem+env(safe-area-inset-top))]">
            <div class="min-w-0 flex-1">
                <h2 id="manage-groups-title" class="text-lg/[26px] font-semibold">{{ __('Manage groups') }}</h2>
                <p id="manage-groups-description" class="text-sm/[22px] text-fg-secondary">{{ __('Groups are private to you. Deleting a group keeps its notes.') }}</p>
            </div>
            <button type="button" data-manage-close aria-label="{{ __('Close') }}" title="{{ __('Close') }}" class="flex size-9 shrink-0 items-center justify-center rounded-full text-icon-primary hover:bg-subtle">
                <x-ui.icon name="x" size="20" />
            </button>
        </div>
        <ol data-manage-list aria-label="{{ __('Groups') }}" class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto px-3 pb-2"></ol>
        <p data-manage-empty hidden class="px-6 py-10 text-center text-sm/[22px] text-fg-secondary">{{ __('No groups yet — create groups like “Clients” or “Ideas” to sort your notes.') }}</p>
        <form data-manage-add novalidate class="flex flex-col gap-1.5 border-t border-line-subtle px-5 py-3">
            <div class="flex items-center gap-2">
                <button type="button" data-manage-add-color data-color="default" aria-haspopup="true" aria-label="{{ __('Group color') }}" title="{{ __('Group color') }}"
                        class="flex h-9 shrink-0 items-center gap-1 rounded-md border border-line px-2 hover:bg-subtle">
                    <span data-color-dot data-note-tone="default" class="size-3.5 rounded-full border border-note-swatch-ring bg-(--note-dot)" aria-hidden="true"></span>
                    <x-ui.icon name="chevron-down" size="14" class="text-icon-secondary" />
                </button>
                <label for="manage-new-name" class="sr-only">{{ __('New group name') }}</label>
                <input id="manage-new-name" data-manage-add-name maxlength="60" dir="auto" autocomplete="off" placeholder="{{ __('New group name') }}" aria-describedby="manage-add-error"
                       class="h-9 min-w-0 flex-1 rounded-md border border-line bg-surface px-3 text-sm text-fg placeholder:text-fg-tertiary focus:border-line-focus focus:ring-4 focus:ring-brand/20 focus:outline-none aria-invalid:border-line-danger max-sm:h-11 max-sm:text-base">
                <x-ui.button variant="secondary" size="sm" class="shrink-0 max-sm:h-11">
                    <x-ui.icon name="plus" size="16" />
                    {{ __('Add group') }}
                </x-ui.button>
            </div>
            <p id="manage-add-error" data-manage-add-error role="alert" class="hidden items-center gap-1.5 text-xs text-fg-danger"></p>
        </form>
        <div class="flex items-center gap-3 rounded-b-[20px] bg-subtle px-5 py-3 max-sm:rounded-none max-sm:pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
            <p data-manage-quota class="flex-1 text-xs text-fg-tertiary"></p>
            <x-ui.button type="button" size="sm" data-manage-close>{{ __('Done') }}</x-ui.button>
        </div>
        <p data-manage-live class="sr-only" aria-live="polite"></p>
    </div>
    <div data-manage-swatches hidden class="fixed z-10 w-60 rounded-xl border border-line bg-surface-raised p-3 shadow-lg">
        <p class="pb-2 text-xs font-semibold text-fg-secondary">{{ __('Group color') }}</p>
        @include('admin.notes._swatches', ['name' => 'manage-color', 'size' => 'md', 'selected' => null, 'class' => 'grid grid-cols-5 gap-1'])
    </div>
</dialog>

<template data-manage-row>
    <li data-group-row class="flex items-center gap-2 rounded-lg px-1 py-1 transition-colors data-dragging:bg-subtle data-dragging:shadow-md">
        <button type="button" data-row-grip class="flex size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-icon-secondary hover:bg-subtle active:cursor-grabbing">
            <x-ui.icon name="grip-vertical" size="18" />
        </button>
        <button type="button" data-row-color aria-haspopup="true" class="flex h-8 shrink-0 items-center gap-1 rounded-md border border-line px-1.5 hover:bg-subtle">
            <span data-color-dot class="size-3.5 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
            <x-ui.icon name="chevron-down" size="14" class="text-icon-secondary" />
        </button>
        <input data-row-name maxlength="60" dir="auto" autocomplete="off"
               class="h-9 min-w-0 flex-1 rounded-md border border-transparent bg-transparent px-2.5 text-sm text-fg hover:border-line focus:border-line-focus focus:bg-surface focus:outline-none aria-invalid:border-line-danger">
        <span data-row-count class="w-16 shrink-0 text-end text-xs text-fg-tertiary"></span>
        <button type="button" data-row-delete class="flex size-8 shrink-0 items-center justify-center rounded-md text-icon-primary hover:bg-danger-subtle hover:text-fg-danger">
            <x-ui.icon name="trash" size="18" />
        </button>
    </li>
</template>
