{{--
    Figma "Note Composer" (142:797). Server-rendered expanded so it is a complete form without JavaScript; the notes
    script collapses it to the 52px "Take a note…" bar, expands it on focus, recolours it live from the chosen group,
    saves over JSON and handles Esc / Close (save when something was typed, otherwise collapse).
--}}
@php
    $oldGroupIds = array_map('intval', array_filter((array) old('note_group_ids', []), 'filled'));
    $hasError = $errors->has('title') || $errors->has('content');
@endphp
<form id="note-composer" method="POST" action="{{ route('admin.notes.store') }}" data-note-composer data-state="expanded"
      data-note-tone="{{ $groups->first(fn ($group) => in_array($group->id, $oldGroupIds, true))?->color->value ?? 'default' }}" @if ($hasError) data-error @endif
      class="group/composer mx-auto flex w-full max-w-[600px] flex-col rounded-[14px] border border-(--note-border) bg-(--note-bg) text-note-text shadow-xs transition-colors focus-within:shadow-md data-error:border-line-danger">
    @csrf
    <div class="flex items-start gap-1 ps-5 pe-3 pt-3.5 group-data-[state=collapsed]/composer:hidden">
        <label for="composer-title" class="sr-only">{{ __('Title') }}</label>
        <input id="composer-title" name="title" value="{{ old('title') }}" maxlength="160" dir="auto" placeholder="{{ __('Title') }}" autocomplete="off"
               @if ($hasError) aria-invalid="true" aria-describedby="composer-error" @endif
               class="min-w-0 flex-1 bg-transparent py-1 text-base/6 font-semibold placeholder:font-normal placeholder:text-note-text-muted focus:outline-none">
        <label title="{{ __('Pin note') }}" class="group/pin flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-note-icon hover:bg-black/5 has-checked:text-icon-brand has-focus-visible:outline-2 has-focus-visible:outline-line-focus dark:hover:bg-white/10">
            <input type="checkbox" name="is_pinned" value="1" data-composer-pin class="sr-only" @checked(old('is_pinned'))>
            <span class="sr-only">{{ __('Pin note') }}</span>
            <x-ui.icon name="pin" size="18" class="group-has-checked/pin:hidden" />
            <x-ui.icon name="pin-filled" size="18" class="hidden group-has-checked/pin:block" />
        </label>
    </div>

    <div class="flex items-start gap-1 ps-5 pe-3 group-data-[state=collapsed]/composer:items-center">
        <label for="composer-content" class="sr-only">{{ __('Take a note…') }}</label>
        <textarea id="composer-content" name="content" rows="3" maxlength="20000" dir="auto" placeholder="{{ __('Take a note…') }}" data-autogrow
                  @if ($hasError) aria-invalid="true" aria-describedby="composer-error" @endif
                  class="max-h-[60vh] min-h-11 min-w-0 flex-1 resize-none bg-transparent py-2 text-sm/[22px] placeholder:text-fg-tertiary focus:outline-none group-data-[state=collapsed]/composer:h-[50px] group-data-[state=collapsed]/composer:overflow-hidden group-data-[state=collapsed]/composer:py-3 group-data-[state=collapsed]/composer:text-base/[26px]">{{ old('content') }}</textarea>
        <div class="hidden items-center gap-1 group-data-[state=collapsed]/composer:flex">
            <button type="button" data-composer-shortcut="group" aria-label="{{ __('Choose a group') }}" title="{{ __('Choose a group') }}"
                    class="flex size-8 items-center justify-center rounded-full text-note-icon hover:bg-black/5 dark:hover:bg-white/10">
                <x-ui.icon name="tag" size="18" />
            </button>
            <button type="button" data-composer-shortcut="pin" aria-pressed="false" aria-label="{{ __('Pin note') }}" title="{{ __('Pin note') }}"
                    class="group/sp flex size-8 items-center justify-center rounded-full text-note-icon hover:bg-black/5 aria-pressed:text-icon-brand dark:hover:bg-white/10">
                <x-ui.icon name="pin" size="18" class="group-aria-pressed/sp:hidden" />
                <x-ui.icon name="pin-filled" size="18" class="hidden group-aria-pressed/sp:block" />
            </button>
        </div>
    </div>

    <p id="composer-error" data-composer-error role="alert" class="mx-5 mt-1 hidden items-center gap-1.5 text-xs/[18px] text-fg-danger group-data-error/composer:flex">
        <x-ui.icon name="alert-triangle" size="14" class="shrink-0" />
        <span data-composer-error-text>{{ $hasError ? __('Add a title or some text before saving.') : '' }}</span>
    </p>

    <div class="flex flex-wrap items-center gap-2 px-4 pt-3 pb-3 group-data-[state=collapsed]/composer:hidden">
        @include('admin.notes._group-select', ['id' => 'composer-group', 'groups' => $groups, 'selected' => $oldGroupIds])
        <div class="ms-auto flex items-center gap-2">
            <button type="button" data-composer-close hidden class="rounded-md px-3 py-1.5 text-sm font-semibold text-fg-brand hover:bg-black/5 dark:hover:bg-white/10">{{ __('Close') }}</button>
            <x-ui.button size="sm">{{ __('Save') }}</x-ui.button>
        </div>
    </div>
</form>
