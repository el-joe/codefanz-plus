{{--
    Group action of a note card (Figma Note Card tag action). The card colour is its first group's colour.
    Without JavaScript a <details> popover with one checkbox per group that PUTs the whole selection to urls.groups
    (a hidden empty note_group_ids clears every group when nothing is ticked); with it, the notes script opens the
    shared Group Picker (admin/notes/_group-picker) on the summary instead.
--}}
@php($currentGroupIds = array_column($data['groups'], 'id'))
<details data-note-group-menu class="group/menu">
    <summary data-group-trigger aria-haspopup="dialog" aria-label="{{ __('Groups') }}" title="{{ __('Groups') }}"
             class="relative z-10 flex size-8 cursor-pointer list-none items-center justify-center rounded-full text-note-icon opacity-0 transition-opacity group-hover/card:opacity-100 group-focus-within/card:opacity-100 group-open/menu:opacity-100 hover:bg-black/5 pointer-coarse:opacity-100 dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
        <x-ui.icon name="tag" size="18" />
    </summary>
    <form method="POST" action="{{ $data['urls']['groups'] }}" data-note-group-form
          class="absolute start-0 top-full z-30 mt-2 flex max-h-72 w-60 max-w-full flex-col gap-0.5 overflow-y-auto rounded-xl border border-line bg-surface-raised p-2 text-fg shadow-lg">
        @csrf
        @method('PUT')
        <input type="hidden" name="note_group_ids" value="">
        <p class="px-2 pt-1 pb-1.5 text-xs font-semibold text-fg-secondary">{{ __('Groups') }}</p>
        @foreach ($groups as $option)
            <label class="flex items-center gap-2.5 rounded-lg px-2 py-2 text-start text-sm hover:bg-subtle has-checked:font-semibold">
                <input type="checkbox" name="note_group_ids[]" value="{{ $option->id }}" data-group-id="{{ $option->id }}" data-group-color="{{ $option->color->value }}" @checked(in_array($option->id, $currentGroupIds, true))>
                <span data-note-tone="{{ $option->color->value }}" class="size-3.5 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
                <span class="min-w-0 flex-1 truncate" dir="auto">{{ $option->name }}</span>
            </label>
        @endforeach
        <button type="submit" class="mt-1 rounded-lg px-2 py-2 text-sm font-semibold text-fg-brand hover:bg-subtle">{{ __('Save') }}</button>
    </form>
</details>
