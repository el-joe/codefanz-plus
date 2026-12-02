{{--
    Admin Notes (Figma page "Admin — Notes"). Server-rendered and complete without JavaScript (forms + links);
    resources/js/modules/notes.js enhances it in place: collapsing composer, editor dialog with autosave, optimistic
    pin / group ticks / delete with Undo, note groups (multi-select picker, chip menu, Manage dialog), live search
    (the [data-notes-results] region is fetched from this same page and swapped in) and the grid / list switch.
    The layout comes from ?view=, else the notes_view cookie the script writes, else grid.
--}}
@php
    $filtered = $search !== '' || $group !== null || $ungroupedOnly;
    $total = $filtered ? auth()->user()->notes()->count() : $pinned->count() + $notes->total();
    $hasResults = $pinned->isNotEmpty() || $notes->isNotEmpty();
    $viewChoice = request()->query('view', request()->cookie('notes_view'));
    $view = in_array($viewChoice, ['grid', 'list'], true) ? $viewChoice : 'grid';
    $groupLimit = \App\Models\NoteGroup::MAX_PER_USER;
    $groupsJson = \App\Http\Resources\Admin\NoteGroupResource::collection($groups)->resolve(request());
    $i18n = [
        'count' => __(':count note|:count notes'),
        'edited' => __('Edited :time'),
        'open' => __('Open note: :title'),
        'pin' => __('Pin note'),
        'unpin' => __('Unpin note'),
        'trashed' => __('Note moved to trash'),
        'undo' => __('Undo'),
        'dismiss' => __('Dismiss'),
        'restored' => __('Note restored.'),
        'error' => __('Something went wrong. Please try again.'),
        'blank' => __('Add a title or some text before saving.'),
        'newNote' => __('New note'),
        'editNote' => __('Edit note'),
        'noGroup' => __('No group'),
        'group' => __('Group'),
        'newGroup' => __('New group'),
        'firstGroup' => __('Create your first group'),
        'createGroup' => __('Create group…'),
        'createNamed' => __('Create “:name”'),
        'moveToGroup' => __('Move to group'),
        'quota' => __(':count of :max'),
        'quotaGroups' => __(':count of :max groups'),
        'groupOptions' => __('Group options for :name'),
        'reorder' => __('Reorder :name'),
        'moved' => __('Moved :name to position :position of :total.'),
        'groupName' => __('Group name'),
        'groupColor' => __('Group color'),
        'deleteGroupNamed' => __('Delete group :name'),
        'deleteTitle' => __('Delete “:name”?'),
        'deleteBody' => __('It will be removed from :count note. The notes stay.|It will be removed from :count notes. The notes stay.'),
        'groups' => __('Groups'),
        'groupsShort' => __('Groups…'),
        'pinShort' => __('Pin'),
        'unpinShort' => __('Unpin'),
        'found' => __(':count note found|:count notes found'),
        'searchFailed' => __('Search failed. Press Enter to try again.'),
        'nameRequired' => __('Give the group a name.'),
        'gridView' => __('Grid view'),
        'listView' => __('List view'),
        'limit' => __('You’ve reached 30 groups. Delete one to add another.'),
    ];
@endphp
<x-layouts.admin :title="__('Notes')" :crumb="__('Notes')">
    <div data-notes data-notes-view="{{ $view }}" data-i18n="{{ json_encode($i18n) }}" data-total="{{ $total }}"
         data-store-url="{{ route('admin.notes.store') }}" data-index-url="{{ route('admin.notes.index') }}"
         data-groups="{{ json_encode($groupsJson) }}" data-group-limit="{{ $groupLimit }}"
         data-group-store-url="{{ route('admin.note-groups.store') }}" data-group-reorder-url="{{ route('admin.note-groups.reorder') }}"
         data-active-group="{{ $ungroupedOnly ? 'none' : ($group?->id ?? '') }}" data-search="{{ $search }}" data-ungrouped-count="{{ $ungroupedCount }}"
         class="flex flex-col gap-6 pb-24 sm:pb-0">
        @if (session('undo_url'))
            <form method="POST" action="{{ session('undo_url') }}" class="flex items-center gap-3 self-start rounded-lg bg-inverse px-4 py-2.5 text-sm text-fg-inverse shadow-lg">
                @csrf
                <x-ui.icon name="trash" size="18" />
                <span>{{ __('Note moved to trash') }}</span>
                <button type="submit" class="inline-flex items-center gap-1 rounded-md px-2 py-1 font-semibold text-brand-300 hover:bg-white/10 dark:text-brand-700 dark:hover:bg-black/10">
                    <x-ui.icon name="undo" size="16" class="rtl:-scale-x-100" />
                    {{ __('Undo') }}
                </button>
            </form>
        @endif

        <div class="flex items-center gap-4 max-sm:hidden">
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <div class="flex items-center gap-2.5">
                    <h2 class="text-[22px]/[30px] font-semibold tracking-[-0.2px] text-fg">{{ __('My notes') }}</h2>
                    <x-ui.badge :dot="false" data-notes-count>{{ trans_choice(':count note|:count notes', $total, ['count' => $total]) }}</x-ui.badge>
                </div>
                <p class="flex items-center gap-1.5 text-sm/[22px] text-fg-secondary">
                    <x-ui.icon name="lock" size="14" class="shrink-0 text-icon-secondary" />
                    {{ __('Private — only you can see your notes.') }}
                </p>
            </div>
            <x-ui.button href="#note-composer" data-note-new>
                <x-ui.icon name="plus" size="20" />
                {{ __('New note') }}
            </x-ui.button>
        </div>

        <div class="flex justify-center in-data-enhanced:max-sm:hidden">
            @include('admin.notes._composer')
        </div>

        <div data-notes-filters @if ($total === 0 && ! $filtered) hidden @endif>
            @include('admin.notes._filters')
        </div>

        <div data-notes-results data-result-count="{{ $pinned->count() + $notes->total() }}" class="flex flex-col gap-6 transition-opacity aria-busy:opacity-60">
            <section data-notes-section="pinned" aria-labelledby="notes-pinned" class="flex flex-col gap-3" @if ($pinned->isEmpty()) hidden @endif>
                <h2 id="notes-pinned" class="flex items-center gap-1.5 text-xs/4 font-bold tracking-[1.2px] text-fg-tertiary uppercase">
                    <x-ui.icon name="pin-filled" size="14" class="text-icon-secondary" />
                    {{ __('Pinned') }}
                </h2>
                <div data-notes-grid class="columns-3xs gap-4">
                    @foreach ($pinned as $note)
                        @include('admin.notes._card', ['note' => $note])
                    @endforeach
                </div>
            </section>

            <section data-notes-section="others" aria-labelledby="notes-others" class="flex flex-col gap-3" @if ($notes->isEmpty()) hidden @endif>
                <h2 id="notes-others" data-notes-others-heading class="text-xs/4 font-bold tracking-[1.2px] text-fg-tertiary uppercase {{ $pinned->isEmpty() ? 'sr-only' : '' }}">{{ __('Others') }}</h2>
                <div data-notes-grid class="columns-3xs gap-4">
                    @foreach ($notes as $note)
                        @include('admin.notes._card', ['note' => $note])
                    @endforeach
                </div>
                {{ $notes->links() }}
            </section>

            <div data-notes-empty @if ($hasResults) hidden @endif>
                @if ($filtered)
                    <div class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                        <span class="mb-2 flex size-12 items-center justify-center rounded-full bg-brand-subtle text-icon-brand" aria-hidden="true"><x-ui.icon name="search" size="22" /></span>
                        <p class="text-lg/[26px] font-semibold text-fg" dir="auto">{{ $search !== '' ? __('No notes match “:term”', ['term' => $search]) : __('No notes in this group') }}</p>
                        <p class="max-w-md text-sm/[22px] text-fg-secondary">{{ __('Try a different word, or clear the group filter.') }}</p>
                        <x-ui.button variant="secondary" size="sm" :href="route('admin.notes.index')" class="mt-3">{{ $search !== '' ? __('Clear search') : __('Clear filter') }}</x-ui.button>
                    </div>
                @else
                    <div class="flex flex-col items-center gap-2 px-6 pt-2 pb-12 text-center">
                        <picture class="mb-4 block w-full max-w-[400px] overflow-hidden rounded-2xl">
                            <source type="image/avif" srcset="{{ asset('images/admin/notes/empty-state.avif') }}">
                            <img src="{{ asset('images/admin/notes/empty-state.webp') }}" alt="" width="1024" height="768" loading="lazy" decoding="async" class="block h-auto w-full">
                        </picture>
                        <p class="text-xl/[30px] font-semibold text-fg">{{ __('Your notes live here') }}</p>
                        <p class="max-w-[440px] text-base/[26px] text-fg-secondary">{{ __('Capture meeting notes, ideas and client follow-ups. Notes are private — only you can see them.') }}</p>
                        <x-ui.button href="#note-composer" data-note-new class="mt-3">
                            <x-ui.icon name="plus" size="20" />
                            {{ __('Create your first note') }}
                        </x-ui.button>
                    </div>
                @endif
            </div>
        </div>
        <p data-notes-live class="sr-only" aria-live="polite"></p>

        <template data-note-template>
            @include('admin.notes._card', ['note' => null])
        </template>
        <template data-note-tag-template>
            @include('admin.notes._note-tag', ['group' => null])
        </template>
        <template data-group-chip-template>
            @include('admin.notes._group-chip', ['label' => '', 'href' => '#', 'selected' => false, 'tone' => 'default', 'count' => 0, 'groupId' => null, 'menu' => true])
        </template>

        @include('admin.notes._editor')
        @include('admin.notes._group-picker')
        @include('admin.notes._group-chip-menu')
        @include('admin.notes._manage-groups')
        @include('admin.notes._delete-group')
        @include('admin.notes._note-actions-menu')

        <a href="#note-composer" data-note-new
           class="fixed end-4 bottom-[calc(1.5rem+env(safe-area-inset-bottom))] z-30 hidden h-14 items-center gap-2 rounded-full bg-brand ps-5 pe-6 text-base font-semibold text-fg-on-brand shadow-lg hover:bg-brand-hover max-sm:in-data-enhanced:flex">
            <x-ui.icon name="plus" size="22" />
            {{ __('New note') }}
        </a>
    </div>
</x-layouts.admin>
