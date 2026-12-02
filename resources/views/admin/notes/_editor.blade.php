{{--
    Figma "Note editor dialog" (144:1244) and the mobile editor sheet (147:2391): one native <dialog> the notes script
    fills per note. ≥640px a 640px modal in the note colour; below, a full-screen sheet with a top bar (back, pin,
    group, delete) and a bottom bar (group, status, Save). Edits autosave ~800ms after typing stops; the status is a
    live region. JavaScript only: without it the cards link to the edit page.
--}}
@php
    $iconButton = 'flex shrink-0 items-center justify-center rounded-full text-note-icon hover:bg-black/5 dark:hover:bg-white/10';
@endphp
<dialog data-note-editor aria-labelledby="note-editor-heading" data-note-tone="default"
        class="m-auto max-h-[calc(100dvh-4rem)] w-[min(640px,calc(100%-2rem))] max-w-none overflow-y-auto rounded-[20px] border border-(--note-border) bg-(--note-bg) p-0 text-note-text shadow-xl backdrop:bg-[rgb(10_13_23/0.48)] max-sm:h-dvh max-sm:max-h-none max-sm:w-full max-sm:rounded-none max-sm:border-0 motion-safe:open:animate-[note-editor-in_160ms_ease-out]">
    <h2 id="note-editor-heading" class="sr-only" data-editor-heading>{{ __('Edit note') }}</h2>
    <form data-editor-form novalidate class="flex flex-col max-sm:h-full">
        {{-- Mobile top bar --}}
        <div class="flex h-14 shrink-0 items-center gap-1 border-b border-(--note-border) px-1.5 sm:hidden">
            <button type="button" data-editor-close aria-label="{{ __('Back to notes') }}" title="{{ __('Back to notes') }}" class="{{ $iconButton }} size-11">
                <x-ui.icon name="arrow-left" size="22" class="rtl:-scale-x-100" />
            </button>
            <span class="flex-1"></span>
            <button type="button" data-editor-pin aria-pressed="false" aria-label="{{ __('Pin note') }}" title="{{ __('Pin note') }}" class="group/ep {{ $iconButton }} size-11 aria-pressed:text-icon-brand">
                <x-ui.icon name="pin" size="22" class="group-aria-pressed/ep:hidden" />
                <x-ui.icon name="pin-filled" size="22" class="hidden group-aria-pressed/ep:block" />
            </button>
            <button type="button" data-editor-group-shortcut aria-label="{{ __('Choose a group') }}" title="{{ __('Choose a group') }}" class="{{ $iconButton }} size-11">
                <x-ui.icon name="tag" size="22" />
            </button>
            <button type="button" data-editor-delete aria-label="{{ __('Delete note') }}" title="{{ __('Delete note') }}" class="{{ $iconButton }} size-11">
                <x-ui.icon name="trash" size="22" />
            </button>
        </div>

        <div class="flex items-start gap-1 px-6 pt-5 max-sm:px-5 max-sm:pt-4">
            <label for="editor-title" class="sr-only">{{ __('Title') }}</label>
            <input id="editor-title" name="title" maxlength="160" dir="auto" placeholder="{{ __('Title') }}" autocomplete="off" data-editor-title
                   class="min-w-0 flex-1 bg-transparent py-1 text-lg/[26px] font-semibold placeholder:font-normal placeholder:text-note-text-muted focus:outline-none max-sm:text-[22px]/[30px]">
            <button type="button" data-editor-pin aria-pressed="false" aria-label="{{ __('Pin note') }}" title="{{ __('Pin note') }}" class="group/ep {{ $iconButton }} size-9 aria-pressed:text-icon-brand max-sm:hidden">
                <x-ui.icon name="pin" size="20" class="group-aria-pressed/ep:hidden" />
                <x-ui.icon name="pin-filled" size="20" class="hidden group-aria-pressed/ep:block" />
            </button>
            <button type="button" data-editor-close aria-label="{{ __('Close') }}" title="{{ __('Close') }}" class="{{ $iconButton }} size-9 max-sm:hidden">
                <x-ui.icon name="x" size="20" />
            </button>
        </div>

        <label for="editor-content" class="sr-only">{{ __('Note') }}</label>
        <textarea id="editor-content" name="content" rows="4" maxlength="20000" dir="auto" placeholder="{{ __('Take a note…') }}" data-editor-content data-autogrow
                  class="mt-3 min-h-28 resize-none bg-transparent px-6 text-base/[26px] placeholder:text-fg-tertiary focus:outline-none max-sm:min-h-0 max-sm:flex-1 max-sm:px-5"></textarea>

        <p class="mt-4 flex items-center gap-2 px-6 text-xs/[18px] text-note-text-muted max-sm:hidden">
            <span data-editor-time></span>
            @include('admin.notes._editor-status')
        </p>

        <div class="flex shrink-0 items-center gap-2 px-6 pt-4 pb-4 max-sm:border-t max-sm:border-(--note-border) max-sm:px-4 max-sm:pt-3 max-sm:pb-2">
            @include('admin.notes._group-select', ['id' => 'editor-group', 'groups' => $groups, 'selected' => null])
            <span class="flex-1 max-sm:hidden"></span>
            <button type="button" data-editor-delete aria-label="{{ __('Delete note') }}" title="{{ __('Delete note') }}" class="{{ $iconButton }} size-9 max-sm:hidden">
                <x-ui.icon name="trash" size="20" />
            </button>
            <x-ui.button type="button" data-editor-save class="max-sm:hidden">{{ __('Save') }}</x-ui.button>
        </div>

        <div class="flex shrink-0 items-center gap-2 px-4 pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:hidden">
            <p class="flex min-w-0 flex-1 items-center gap-2 text-xs/[18px] text-note-text-muted">
                <span data-editor-time class="truncate"></span>
                @include('admin.notes._editor-status')
            </p>
            <x-ui.button type="button" data-editor-save>{{ __('Save') }}</x-ui.button>
        </div>
    </form>
</dialog>
