{{--
    Group action of a note card (Figma Note Card tag action). The card colour is its group's colour.
    Without JavaScript a <details> popover with one submit button per group; with it, the notes script opens the shared
    Group Picker (admin/notes/_group-picker) on the summary instead and regroups optimistically.
--}}
@php($currentGroupId = $data['group']['id'] ?? null)
<details data-note-group-menu class="group/menu">
    <summary data-group-trigger aria-haspopup="dialog" aria-label="{{ __('Move to group') }}" title="{{ __('Move to group') }}"
             class="relative z-10 flex size-8 cursor-pointer list-none items-center justify-center rounded-full text-note-icon opacity-0 transition-opacity group-hover/card:opacity-100 group-focus-within/card:opacity-100 group-open/menu:opacity-100 hover:bg-black/5 pointer-coarse:opacity-100 dark:hover:bg-white/10 [&::-webkit-details-marker]:hidden">
        <x-ui.icon name="tag" size="18" />
    </summary>
    <form method="POST" action="{{ $data['urls']['group'] }}" data-note-group-form
          class="absolute start-0 top-full z-30 mt-2 flex max-h-72 w-60 max-w-full flex-col gap-0.5 overflow-y-auto rounded-xl border border-line bg-surface-raised p-2 text-fg shadow-lg">
        @csrf
        @method('PATCH')
        <p class="px-2 pt-1 pb-1.5 text-xs font-semibold text-fg-secondary">{{ __('Group') }}</p>
        <button type="submit" name="note_group_id" value="" data-group-id="" data-group-color="default" aria-pressed="{{ $currentGroupId === null ? 'true' : 'false' }}"
                class="group/opt flex items-center gap-2.5 rounded-lg px-2 py-2 text-start text-sm hover:bg-subtle aria-pressed:font-semibold">
            <span data-note-tone="default" class="size-3.5 shrink-0 rounded-full border border-note-swatch-ring bg-(--note-dot)" aria-hidden="true"></span>
            <span class="min-w-0 flex-1 truncate">{{ __('No group') }}</span>
            <x-ui.icon name="check" size="16" class="hidden text-icon-brand group-aria-pressed/opt:block" />
        </button>
        @foreach ($groups as $option)
            <button type="submit" name="note_group_id" value="{{ $option->id }}" data-group-id="{{ $option->id }}" data-group-color="{{ $option->color->value }}"
                    aria-pressed="{{ $currentGroupId === $option->id ? 'true' : 'false' }}"
                    class="group/opt flex items-center gap-2.5 rounded-lg px-2 py-2 text-start text-sm hover:bg-subtle aria-pressed:font-semibold">
                <span data-note-tone="{{ $option->color->value }}" class="size-3.5 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
                <span class="min-w-0 flex-1 truncate" dir="auto">{{ $option->name }}</span>
                <x-ui.icon name="check" size="16" class="hidden text-icon-brand group-aria-pressed/opt:block" />
            </button>
        @endforeach
    </form>
</details>
