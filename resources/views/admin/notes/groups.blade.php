{{--
    No-JavaScript "Manage groups" (the notes page opens the Figma dialog 157:2965 over the same link instead). Plain
    forms against the note-groups endpoints, each answering back here with a toast: rename + recolour (PATCH), move
    up / down (PATCH reorder with the whole new order), delete behind a <details> confirm step (DELETE), add (POST).
    $groups (ordered, with notes_count), $colors, $limit
--}}
@php
    $ids = $groups->pluck('id')->all();
    $swapped = function (int $from, int $to) use ($ids): array {
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];

        return $ids;
    };
    $field = 'h-10 rounded-md border border-line-strong bg-surface px-3 text-sm text-fg focus:border-line-focus focus:ring-4 focus:ring-brand/20 focus:outline-none';
    $iconButton = 'flex size-9 shrink-0 items-center justify-center rounded-md text-icon-primary hover:bg-subtle disabled:cursor-not-allowed disabled:text-fg-disabled disabled:hover:bg-transparent';
@endphp
<x-layouts.admin :title="__('Manage groups')" :crumb="__('Notes')">
    <div class="mx-auto flex w-full max-w-[720px] flex-col gap-6">
        <div class="flex items-start gap-4">
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <h2 class="text-[22px]/[30px] font-semibold tracking-[-0.2px] text-fg">{{ __('Manage groups') }}</h2>
                <p class="text-sm/[22px] text-fg-secondary">{{ __('Groups are private to you. Deleting a group keeps its notes.') }}</p>
            </div>
            <x-ui.button variant="secondary" size="sm" :href="route('admin.notes.index')">
                <x-ui.icon name="arrow-left" size="16" class="rtl:-scale-x-100" />
                {{ __('Back to notes') }}
            </x-ui.button>
        </div>

        @if ($errors->any())
            <p role="alert" class="flex items-center gap-1.5 rounded-lg border border-line-danger bg-danger-subtle px-4 py-3 text-sm text-fg-danger">
                <x-ui.icon name="alert-triangle" size="16" class="shrink-0" />
                {{ $errors->first() }}
            </p>
        @endif

        @if ($groups->isEmpty())
            <p class="rounded-xl border border-line bg-surface px-6 py-10 text-center text-sm/[22px] text-fg-secondary">{{ __('No groups yet — create groups like “Clients” or “Ideas” to sort your notes.') }}</p>
        @else
            <ol aria-label="{{ __('Groups') }}" class="flex flex-col divide-y divide-line-subtle rounded-xl border border-line bg-surface">
                @foreach ($groups as $index => $group)
                    <li data-group-row data-group-id="{{ $group->id }}" class="flex flex-wrap items-center gap-2 px-3 py-3">
                        <div class="flex shrink-0 items-center">
                            @foreach (['up' => [$index - 1, __('Move up'), 'chevron-down', 'rotate-180'], 'down' => [$index + 1, __('Move down'), 'chevron-down', '']] as $direction => [$target, $label, $iconName, $iconClass])
                                <form method="POST" action="{{ route('admin.note-groups.reorder') }}">
                                    @csrf
                                    @method('PATCH')
                                    @if (isset($ids[$target]))
                                        @foreach ($swapped($index, $target) as $id)
                                            <input type="hidden" name="ids[]" value="{{ $id }}">
                                        @endforeach
                                    @endif
                                    <button type="submit" class="{{ $iconButton }}" aria-label="{{ $label }}: {{ $group->name }}" title="{{ $label }}" @disabled(! isset($ids[$target]))>
                                        <x-ui.icon :name="$iconName" size="18" class="{{ $iconClass }}" />
                                    </button>
                                </form>
                            @endforeach
                        </div>

                        <form method="POST" action="{{ route('admin.note-groups.update', $group) }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <span data-note-tone="{{ $group->color->value }}" class="size-3.5 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
                            <label for="group-name-{{ $group->id }}" class="sr-only">{{ __('Group name') }}</label>
                            <input id="group-name-{{ $group->id }}" name="name" value="{{ $group->name }}" required maxlength="60" dir="auto" class="{{ $field }} min-w-36 flex-1">
                            <label for="group-color-{{ $group->id }}" class="sr-only">{{ __('Group color') }}</label>
                            <select id="group-color-{{ $group->id }}" name="color" class="{{ $field }} w-32 px-2">
                                @foreach ($colors as $color)
                                    <option value="{{ $color->value }}" @selected($group->color === $color)>{{ $color->label() }}</option>
                                @endforeach
                            </select>
                            <x-ui.button variant="secondary" size="sm">{{ __('Save') }}</x-ui.button>
                        </form>

                        <span class="w-20 shrink-0 text-end text-xs text-fg-tertiary">{{ trans_choice(':count note|:count notes', $group->notes_count, ['count' => $group->notes_count]) }}</span>

                        <details class="group/delete relative shrink-0">
                            <summary class="{{ $iconButton }} cursor-pointer list-none hover:bg-danger-subtle hover:text-fg-danger [&::-webkit-details-marker]:hidden" aria-label="{{ __('Delete group :name', ['name' => $group->name]) }}" title="{{ __('Delete group') }}">
                                <x-ui.icon name="trash" size="18" />
                            </summary>
                            <form method="POST" action="{{ route('admin.note-groups.destroy', $group) }}" role="alertdialog" aria-labelledby="delete-group-{{ $group->id }}"
                                  class="absolute end-0 top-full z-30 mt-2 flex w-72 flex-col gap-2 rounded-xl border border-line bg-surface-raised p-4 text-start shadow-lg">
                                @csrf
                                @method('DELETE')
                                <p id="delete-group-{{ $group->id }}" dir="auto" class="text-sm font-semibold text-fg">{{ __('Delete “:name”?', ['name' => $group->name]) }}</p>
                                <p class="text-sm/[22px] text-fg-secondary">{{ trans_choice('It will be removed from :count note. The notes stay.|It will be removed from :count notes. The notes stay.', $group->notes_count, ['count' => $group->notes_count]) }}</p>
                                <x-ui.button variant="danger" size="sm" class="self-end">{{ __('Delete') }}</x-ui.button>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ol>
        @endif

        <form method="POST" action="{{ route('admin.note-groups.store') }}" class="flex flex-col gap-3 rounded-xl border border-line bg-surface p-4">
            @csrf
            <h3 class="text-sm font-semibold text-fg">{{ __('Add group') }}</h3>
            @if ($groups->count() >= $limit)
                <p class="text-sm text-fg-secondary">{{ __('You’ve reached 30 groups. Delete one to add another.') }}</p>
            @else
                <div class="flex flex-wrap items-center gap-2">
                    <label for="new-group-name" class="sr-only">{{ __('New group name') }}</label>
                    <input id="new-group-name" name="name" required maxlength="60" dir="auto" placeholder="{{ __('New group name') }}" value="{{ old('name') }}" class="{{ $field }} min-w-48 flex-1">
                    <label for="new-group-color" class="sr-only">{{ __('Group color') }}</label>
                    <select id="new-group-color" name="color" class="{{ $field }} w-32 px-2">
                        @foreach ($colors as $color)
                            <option value="{{ $color->value }}">{{ $color->label() }}</option>
                        @endforeach
                    </select>
                    <x-ui.button size="sm">
                        <x-ui.icon name="plus" size="16" />
                        {{ __('Add group') }}
                    </x-ui.button>
                </div>
            @endif
            <p class="text-xs text-fg-tertiary">{{ __(':count of :max groups', ['count' => $groups->count(), 'max' => $limit]) }}</p>
        </form>
    </div>
</x-layouts.admin>
