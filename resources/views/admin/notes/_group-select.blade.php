{{--
    Groups field of the composer, the editor and the no-JS edit page. A note may sit in many groups: without JavaScript
    a native multiple <select> (`note_group_ids[]`), preceded by a hidden empty `note_group_ids` so that selecting nothing
    clears every group. On the notes page the script hides it behind the Figma "Group Picker Trigger" (154:2861: up to
    two dots + names, then a "+N" More Tag; "No group" when empty), which opens the multi-select Group Picker and writes
    the ticks back into the (hidden) select. notes.js renders the trigger items with the same classes.
    $id, $groups, $selected (list<int>)
--}}
@php
    $selected = array_map('intval', (array) $selected);
    $selectedGroups = $groups->filter(fn ($group) => in_array($group->id, $selected, true))->values();
@endphp
<div class="relative flex min-w-0 items-center" data-note-group-field>
    <label for="{{ $id }}" class="sr-only">{{ __('Groups') }}</label>
    <input type="hidden" name="note_group_ids" value="">
    <select id="{{ $id }}" name="note_group_ids[]" multiple size="{{ min(max($groups->count(), 2), 5) }}" data-note-group-select
            class="max-w-60 min-w-40 rounded-lg border border-(--note-border) bg-surface/70 px-1 py-1 text-sm text-note-text focus:outline-none focus-visible:outline-2 focus-visible:outline-line-focus in-data-enhanced:hidden [&>option]:rounded-md [&>option]:px-2 [&>option]:py-1 [&>option:checked]:font-semibold">
        @foreach ($groups as $option)
            <option value="{{ $option->id }}" data-color="{{ $option->color->value }}" @selected(in_array($option->id, $selected, true))>{{ $option->name }}</option>
        @endforeach
    </select>
    <button type="button" data-group-picker-trigger aria-haspopup="dialog"
            aria-label="{{ __('Groups') }}: {{ $selectedGroups->isEmpty() ? __('No group') : $selectedGroups->pluck('name')->implode(', ') }}"
            class="hidden h-8 max-w-72 min-w-0 items-center gap-1.5 rounded-2xl border border-line bg-surface ps-3 pe-2.5 text-xs/4 font-semibold text-fg hover:bg-subtle focus-visible:outline-2 focus-visible:outline-line-focus in-data-enhanced:inline-flex">
        <span data-trigger-items class="flex min-w-0 items-center gap-1.5">
            @forelse ($selectedGroups->take(2) as $index => $option)
                <span data-trigger-item class="flex min-w-0 items-center gap-1.5 {{ $index > 0 ? 'ms-0.5' : '' }}">
                    <span data-note-tone="{{ $option->color->value }}" class="size-2.5 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
                    <span dir="auto" class="max-w-28 truncate">{{ $option->name }}</span>
                </span>
            @empty
                <span data-trigger-item class="flex min-w-0 items-center gap-1.5 text-fg-secondary">
                    <span data-note-tone="default" class="size-2.5 shrink-0 rounded-full border border-note-swatch-ring bg-(--note-dot)" aria-hidden="true"></span>
                    <span class="truncate">{{ __('No group') }}</span>
                </span>
            @endforelse
            @if ($selectedGroups->count() > 2)
                <span data-trigger-more class="flex h-5 shrink-0 items-center rounded-[10px] bg-subtle px-[7px] text-[11px]/4 text-fg">+{{ $selectedGroups->count() - 2 }}</span>
            @endif
        </span>
        <x-ui.icon name="chevron-down" size="14" class="shrink-0 text-icon-secondary" />
    </button>
</div>
