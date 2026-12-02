{{--
    Figma "Group Picker" (156:3093) and the mobile "Groups" sheet (159:5720 / 159:5797): one shared multi-select
    checklist <dialog> the notes script opens next to whichever trigger asked (card tag action, row "⋯" → Groups…,
    composer, editor, "+ New group" chip). Header "Groups" + "Clear" (when something is ticked). Search filters the
    rows; ticking a row saves at once and keeps the picker open. There is no "No group" row: nothing ticked = no group.
    Inline create: name (max 60) + 9 colour swatches + "N of 30"; the new group is appended and ticked. At 30 groups
    the create row is disabled with a hint. Footer hint: the card colour follows the first group.
--}}
<dialog data-group-picker aria-labelledby="group-picker-title"
        class="m-0 w-[304px] max-w-[calc(100vw-1rem)] rounded-xl border border-line bg-surface-raised p-0 text-fg shadow-lg backdrop:bg-transparent max-sm:inset-x-0 max-sm:top-auto max-sm:bottom-0 max-sm:max-h-[85dvh] max-sm:w-full max-sm:max-w-none max-sm:rounded-t-2xl max-sm:rounded-b-none max-sm:border-0 max-sm:backdrop:bg-[rgb(10_13_23/0.48)]">
    <div class="flex flex-col gap-0.5 p-1.5 max-sm:px-4 max-sm:pb-[calc(1rem+env(safe-area-inset-bottom))]">
        <span class="mx-auto mt-1 mb-3 h-1 w-9 rounded-full bg-line sm:hidden" aria-hidden="true"></span>
        <div class="flex items-center gap-2 px-1.5 py-1 max-sm:px-0 max-sm:pb-3">
            <h2 id="group-picker-title" data-picker-title class="min-w-0 flex-1 text-xs font-semibold text-fg-secondary max-sm:text-lg max-sm:text-fg">{{ __('Groups') }}</h2>
            <button type="button" data-picker-clear hidden class="shrink-0 rounded-md px-1 text-xs font-semibold text-fg-brand hover:underline max-sm:text-base">{{ __('Clear') }}</button>
        </div>
        <div class="relative" data-picker-browse>
            <label for="group-picker-search" class="sr-only">{{ __('Search groups') }}</label>
            <x-ui.icon name="search" size="16" class="pointer-events-none absolute start-2.5 top-1/2 -translate-y-1/2 text-icon-secondary" />
            <input id="group-picker-search" type="search" data-picker-search autocomplete="off" dir="auto" placeholder="{{ __('Search groups') }}" aria-controls="group-picker-list"
                   class="h-9 w-full rounded-lg bg-subtle ps-8 pe-2.5 text-[13px] text-fg placeholder:text-fg-tertiary focus:outline-2 focus:outline-line-focus max-sm:h-11 max-sm:text-base [&::-webkit-search-cancel-button]:hidden">
        </div>
        <div id="group-picker-list" role="listbox" aria-multiselectable="true" data-picker-list aria-labelledby="group-picker-title"
             class="mt-1 flex max-h-64 flex-col gap-0.5 overflow-y-auto max-sm:max-h-[40dvh]"></div>
        <div class="py-1" aria-hidden="true" data-picker-divider><div class="h-px bg-line-subtle"></div></div>
        <button type="button" data-picker-create-row
                class="flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-start text-[13px] font-semibold text-fg-brand hover:bg-subtle disabled:cursor-not-allowed disabled:text-fg-disabled disabled:hover:bg-transparent max-sm:h-11 max-sm:px-1.5">
            <x-ui.icon name="plus" size="16" class="shrink-0" />
            <span data-picker-create-label class="truncate">{{ __('Create group…') }}</span>
        </button>
        <p data-picker-limit hidden class="px-2.5 pb-1.5 text-[11px]/4 text-fg-tertiary">{{ __('You’ve reached 30 groups. Delete one to add another.') }}</p>
        <form data-picker-create-panel hidden novalidate class="flex flex-col gap-2.5 p-2">
            <label for="group-picker-name" class="text-xs font-semibold text-fg-secondary">{{ __('New group') }}</label>
            <input id="group-picker-name" data-picker-name maxlength="60" dir="auto" autocomplete="off" aria-describedby="group-picker-error"
                   class="h-9 rounded-lg border-[1.5px] border-line-focus bg-surface px-2.5 text-[13px] text-fg focus:outline-none aria-invalid:border-line-danger max-sm:h-11 max-sm:text-base">
            <p id="group-picker-error" data-picker-error role="alert" class="hidden items-center gap-1.5 text-xs text-fg-danger"></p>
            @include('admin.notes._swatches', ['name' => 'group-picker-color', 'size' => 'sm', 'selected' => 'default', 'class' => 'flex items-center justify-between'])
            <div class="flex items-center gap-2">
                <span data-picker-quota class="flex-1 text-[11px] text-fg-tertiary"></span>
                <x-ui.button type="button" variant="ghost" size="sm" data-picker-cancel>{{ __('Cancel') }}</x-ui.button>
                <x-ui.button size="sm">{{ __('Create') }}</x-ui.button>
            </div>
        </form>
        <p data-picker-hint class="flex items-center gap-1.5 px-2.5 pt-1 pb-1.5 text-[11px]/4 text-fg-tertiary max-sm:px-1.5">
            <x-ui.icon name="info" size="14" class="shrink-0" />
            {{ __('Card color follows the first group') }}
        </p>
        <p data-picker-live class="sr-only" aria-live="polite"></p>
    </div>
</dialog>
