{{-- No-JavaScript fallback of the note editor dialog: the same card, as a page. --}}
@php
    $groups ??= auth()->user()->noteGroups()->ordered()->get();
    $selectedGroupId = old('note_group_id', $note->note_group_id);
    $selectedGroupId = $selectedGroupId === null || $selectedGroupId === '' ? null : (int) $selectedGroupId;
@endphp
<x-layouts.admin :title="__('Edit note')" :crumb="__('Notes')">
    <div data-note-tone="{{ $note->color->value }}" class="mx-auto flex w-full max-w-[640px] flex-col gap-4 rounded-[20px] border border-(--note-border) bg-(--note-bg) px-6 pt-5 pb-4 text-note-text shadow-xl max-sm:px-5">
        <form method="POST" action="{{ route('admin.notes.update', $note) }}" class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            <div class="flex items-start gap-1">
                <label for="title" class="sr-only">{{ __('Title') }}</label>
                <input id="title" name="title" value="{{ old('title', $note->title) }}" maxlength="160" dir="auto" placeholder="{{ __('Title') }}"
                       @error('title') aria-invalid="true" aria-describedby="note-error" @enderror
                       class="min-w-0 flex-1 rounded-md bg-transparent py-1 text-lg/[26px] font-semibold placeholder:font-normal placeholder:text-note-text-muted">
                <input type="hidden" name="is_pinned" value="0">
                <label title="{{ __('Pin note') }}" class="group/pin flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-full text-note-icon hover:bg-black/5 has-checked:text-icon-brand has-focus-visible:outline-2 has-focus-visible:outline-line-focus dark:hover:bg-white/10">
                    <input type="checkbox" name="is_pinned" value="1" class="sr-only" @checked(old('is_pinned', $note->is_pinned))>
                    <span class="sr-only">{{ __('Pin note') }}</span>
                    <x-ui.icon name="pin" size="20" class="group-has-checked/pin:hidden" />
                    <x-ui.icon name="pin-filled" size="20" class="hidden group-has-checked/pin:block" />
                </label>
            </div>
            <label for="content" class="sr-only">{{ __('Note') }}</label>
            <textarea id="content" name="content" rows="10" maxlength="20000" dir="auto" placeholder="{{ __('Take a note…') }}"
                      @error('content') aria-invalid="true" aria-describedby="note-error" @enderror
                      class="resize-y rounded-md bg-transparent text-base/[26px] placeholder:text-fg-tertiary">{{ old('content', $note->content) }}</textarea>
            @if ($errors->has('title') || $errors->has('content'))
                <p id="note-error" class="flex items-center gap-1.5 text-sm text-fg-danger"><x-ui.icon name="alert-triangle" size="16" />{{ $errors->first('title') ?: $errors->first('content') }}</p>
            @endif
            <p class="text-xs/[18px] text-note-text-muted">{{ __('Edited :time', ['time' => $note->updated_at?->diffForHumans()]) }}</p>
            <div class="flex flex-wrap items-center gap-2">
                @include('admin.notes._group-select', ['id' => 'group', 'groups' => $groups, 'selected' => $selectedGroupId])
                <div class="ms-auto flex items-center gap-2">
                    <x-ui.button variant="ghost" :href="route('admin.notes.index')">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button>{{ __('Save') }}</x-ui.button>
                </div>
            </div>
        </form>
        <form method="POST" action="{{ route('admin.notes.destroy', $note) }}" class="border-t border-(--note-border) pt-3">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex items-center gap-2 rounded-md px-2 py-1.5 text-sm font-semibold text-fg-danger hover:bg-black/5 dark:hover:bg-white/10">
                <x-ui.icon name="trash" size="18" />
                {{ __('Delete note') }}
            </button>
        </form>
    </div>
</x-layouts.admin>
