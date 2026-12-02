{{--
    Search field + group chip row (Figma index frames): All (count) · groups (dot, name, count) · No group (count) ·
    dashed "+ New group" · spacer · Manage. A plain GET form: the search submits on Enter, the chips are links that keep
    the search term. "+ New group" is a <details> form without JavaScript; with it, the notes script opens the Group
    Picker's create panel, rebuilds the group chips after every change, searches as you type (results swapped in place)
    and opens the Manage dialog over the Manage link (which leads to the no-JS groups page). On phones the row scrolls
    sideways and Manage is pinned as an icon at the end of the sticky search bar.
--}}
@php
    $activeGroup = $ungroupedOnly ? 'none' : ($group?->id);
    $viewQuery = in_array(request()->query('view'), ['grid', 'list'], true) ? request()->query('view') : null;
    $chipUrl = fn ($value, $term = null) => route('admin.notes.index', array_filter(['q' => $term ?? $search, 'group' => $value, 'view' => $viewQuery], fn ($item) => filled($item)));
@endphp
<form method="GET" action="{{ route('admin.notes.index') }}" role="search" data-note-filters
      class="flex flex-col gap-3 max-sm:sticky max-sm:top-0 max-sm:z-20 max-sm:-mx-5 max-sm:bg-canvas/95 max-sm:px-5 max-sm:py-3 max-sm:backdrop-blur">
    {{-- Enter in the search field submits with this button, not with the first view button. --}}
    <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('Search notes') }}</button>
    @if ($activeGroup)
        <input type="hidden" name="group" value="{{ $activeGroup }}">
    @endif
    @if (in_array(request()->query('view'), ['grid', 'list'], true))
        <input type="hidden" name="view" value="{{ request()->query('view') }}">
    @endif
    <div class="flex items-center gap-2">
        <div class="relative w-full sm:max-w-[420px]">
            <label for="notes-search" class="sr-only">{{ __('Search notes') }}</label>
            <x-ui.icon name="search" size="18" class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-icon-secondary" />
            <input id="notes-search" type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search notes') }}" maxlength="200" dir="auto" enterkeyhint="search"
                   class="h-11 w-full rounded-md border border-line bg-surface ps-10 pe-10 text-base text-fg placeholder:text-fg-tertiary focus:border-line-focus focus:ring-4 focus:ring-brand/20 focus:outline-none sm:h-10 sm:text-sm [&::-webkit-search-cancel-button]:hidden">
            <x-ui.icon name="loader" size="16" data-search-spinner class="pointer-events-none absolute end-10 top-1/2 hidden -translate-y-1/2 text-icon-secondary motion-safe:animate-spin" />
            <a href="{{ $chipUrl($activeGroup, '') }}" data-search-clear aria-label="{{ __('Clear search') }}" title="{{ __('Clear search') }}" @if ($search === '') hidden @endif
               class="absolute end-2 top-1/2 flex size-7 -translate-y-1/2 items-center justify-center rounded-full text-icon-primary hover:bg-subtle">
                <x-ui.icon name="x" size="16" />
            </a>
        </div>
        <a href="{{ route('admin.note-groups.index') }}" data-open-manage aria-label="{{ __('Manage groups') }}" title="{{ __('Manage groups') }}"
           class="flex size-9 shrink-0 items-center justify-center rounded-[10px] border border-line bg-surface text-icon-primary hover:bg-subtle sm:hidden">
            <x-ui.icon name="settings" size="18" />
        </a>
        {{-- Figma "View Toggle" (163:6418). Plain submit buttons without JavaScript (?view=); the script switches in place. --}}
        <div role="group" aria-label="{{ __('Layout') }}" class="inline-flex h-9 shrink-0 items-center gap-0.5 rounded-[10px] border border-line bg-subtle p-0.5">
            @foreach (['grid' => ['layout-grid', __('Grid view')], 'list' => ['list', __('List view')]] as $value => [$iconName, $label])
                <button type="submit" name="view" value="{{ $value }}" data-view-option="{{ $value }}" aria-pressed="{{ $view === $value ? 'true' : 'false' }}" aria-label="{{ $label }}" title="{{ $label }}"
                        class="flex size-8 items-center justify-center rounded-lg text-icon-secondary hover:text-icon-primary aria-pressed:bg-surface aria-pressed:text-icon-brand aria-pressed:shadow-xs">
                    <x-ui.icon :name="$iconName" size="18" />
                </button>
            @endforeach
        </div>
    </div>

    <nav aria-label="{{ __('Filter notes by group') }}" class="-mx-5 flex items-center gap-2 overflow-x-auto px-5 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0">
        @include('admin.notes._group-chip', ['label' => __('All'), 'href' => $chipUrl(null), 'selected' => $activeGroup === null, 'tone' => null, 'count' => $total, 'groupId' => null, 'menu' => false])
        <span data-group-chips class="contents">
            @foreach ($groups as $option)
                @include('admin.notes._group-chip', ['label' => $option->name, 'href' => $chipUrl($option->id), 'selected' => $activeGroup === $option->id, 'tone' => $option->color->value, 'count' => $option->notes_count, 'groupId' => $option->id, 'menu' => false])
            @endforeach
        </span>
        <span data-ungrouped-chip class="contents" @if ($groups->isEmpty()) hidden @endif>
            @include('admin.notes._group-chip', ['label' => __('No group'), 'href' => $chipUrl('none'), 'selected' => $activeGroup === 'none', 'tone' => 'default', 'count' => $ungroupedCount, 'groupId' => null, 'menu' => false])
        </span>

        <details data-new-group class="group/new relative shrink-0">
            <summary class="inline-flex h-8 cursor-pointer list-none items-center gap-1.5 rounded-full border border-dashed border-line-strong px-3 text-xs/4 font-semibold tracking-[0.2px] whitespace-nowrap text-fg-secondary hover:bg-subtle [&::-webkit-details-marker]:hidden">
                <x-ui.icon name="plus" size="14" />
                <span data-new-group-label>{{ $groups->isEmpty() ? __('Create your first group') : __('New group') }}</span>
            </summary>
            {{-- Without JavaScript: a small create form. --}}
            <form method="POST" action="{{ route('admin.note-groups.store') }}" class="absolute start-0 top-full z-30 mt-2 flex w-72 flex-col gap-2 rounded-xl border border-line bg-surface-raised p-3 shadow-lg">
                @csrf
                <label for="new-group-name" class="text-xs font-semibold text-fg-secondary">{{ __('New group') }}</label>
                <input id="new-group-name" name="name" required maxlength="60" dir="auto" class="h-9 rounded-md border border-line-strong bg-surface px-3 text-sm text-fg">
                <label for="new-group-color" class="text-xs font-semibold text-fg-secondary">{{ __('Group color') }}</label>
                <select id="new-group-color" name="color" class="h-9 rounded-md border border-line-strong bg-surface px-2 text-sm text-fg">
                    @foreach (\App\Enums\NoteColor::cases() as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
                <x-ui.button size="sm" class="self-end">{{ __('Create') }}</x-ui.button>
            </form>
        </details>

        <p data-no-groups-hint class="flex shrink-0 items-center gap-1.5 text-xs/[18px] whitespace-nowrap text-fg-tertiary sm:whitespace-normal" @if ($groups->isNotEmpty()) hidden @endif>
            <x-ui.icon name="alert-circle" size="14" class="shrink-0" />
            {{ __('No groups yet — create groups like “Clients” or “Ideas” to sort your notes.') }}
        </p>

        <a href="{{ route('admin.note-groups.index') }}" data-open-manage class="ms-auto hidden h-8 shrink-0 items-center gap-1.5 rounded-md px-2 text-xs/4 font-semibold text-fg-secondary hover:bg-subtle sm:inline-flex">
            <x-ui.icon name="settings" size="16" />
            {{ __('Manage') }}
        </a>
    </nav>
    <p data-chip-error role="alert" class="hidden items-center gap-1.5 text-xs text-fg-danger"></p>
</form>
