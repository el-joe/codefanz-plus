{{--
    Group field of the composer, the editor and the no-JS edit page. Without JavaScript a native <select>; on the notes
    page the script swaps it for the Figma "Group Picker Trigger" (154:2861: dot + name + chevron, "No group" when
    empty), which opens the shared Group Picker and writes the choice back into the (hidden) select.
    $id, $groups, $selected (?int)
--}}
@php($selectedGroup = $groups->firstWhere('id', $selected))
<div class="relative flex min-w-0 items-center" data-note-group-field>
    <label for="{{ $id }}" class="sr-only">{{ __('Group') }}</label>
    <span data-note-group-dot data-note-tone="{{ $selectedGroup?->color->value ?? 'default' }}"
          class="pointer-events-none absolute start-3 size-3 rounded-full border border-note-swatch-ring bg-(--note-dot) in-data-enhanced:hidden" aria-hidden="true"></span>
    <select id="{{ $id }}" name="note_group_id" data-note-group-select
            class="h-9 max-w-48 min-w-0 truncate rounded-full border border-(--note-border) bg-transparent ps-8 pe-8 text-sm font-semibold text-note-text hover:bg-black/5 focus:outline-none focus-visible:outline-2 focus-visible:outline-line-focus in-data-enhanced:hidden dark:hover:bg-white/10 [&>option]:bg-surface [&>option]:text-fg">
        <option value="" data-color="default">{{ __('No group') }}</option>
        @foreach ($groups as $option)
            <option value="{{ $option->id }}" data-color="{{ $option->color->value }}" @selected($selected === $option->id)>{{ $option->name }}</option>
        @endforeach
    </select>
    <button type="button" data-group-picker-trigger aria-haspopup="dialog" aria-label="{{ __('Group') }}: {{ $selectedGroup?->name ?? __('No group') }}"
            class="hidden h-9 max-w-52 min-w-0 items-center gap-2 rounded-full border border-(--note-border) bg-surface/70 ps-3 pe-2 text-sm font-semibold text-note-text hover:bg-surface in-data-enhanced:inline-flex">
        <span data-trigger-dot data-note-tone="{{ $selectedGroup?->color->value ?? 'default' }}" class="size-2.5 shrink-0 rounded-full border border-note-swatch-ring bg-(--note-dot)" aria-hidden="true"></span>
        <span data-trigger-label dir="auto" class="truncate">{{ $selectedGroup?->name ?? __('No group') }}</span>
        <x-ui.icon name="chevron-down" size="16" class="shrink-0 text-note-icon" />
    </button>
</div>
