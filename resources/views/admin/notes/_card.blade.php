{{--
    Figma "Note Card" (139:1470) / "Note Row" (164:7958) / "Note Row Mobile" (166:7472). One note in the masonry grid or
    the list; $note = null renders the empty <template> copy the notes script fills for notes created or restored in the
    page. data-note-json carries the same shape the write endpoints return. The card colour is its first group's colour;
    the "group-tags" row lists every group in the owner's order (the list view keeps 2 and shows the "+N" More Tag, whose
    title names the rest). Without JavaScript the stretched link opens the edit page and every action is a plain form.
--}}
@php
    $data = $note
        ? \App\Http\Resources\Admin\NoteResource::make($note)->resolve(request())
        : ['id' => null, 'title' => null, 'content' => null, 'color' => \App\Enums\NoteColor::Default->value, 'is_pinned' => false, 'updated_at' => null, 'updated_human' => null, 'groups' => [], 'urls' => ['edit' => '#', 'pin' => '#', 'groups' => '#', 'attach_group' => '#', 'detach_group' => '#', 'destroy' => '#']];
    $hiddenGroupNames = array_column(array_slice($data['groups'], 2), 'name');
    $titled = filled($data['title']);
    $pinned = (bool) $data['is_pinned'];
    $openLabel = $titled ? __('Open note: :title', ['title' => $data['title']]) : __('Open note: :title', ['title' => \Illuminate\Support\Str::limit((string) $data['content'], 40)]);
@endphp
<article data-note data-note-tone="{{ $data['color'] }}" data-titled="{{ $titled ? 'true' : 'false' }}" data-pinned="{{ $pinned ? 'true' : 'false' }}"
         data-note-json="{{ json_encode($data) }}"
         class="group/card relative mb-4 flex break-inside-avoid flex-col gap-2 rounded-[14px] border border-(--note-border) bg-(--note-bg) px-4 pt-4 pb-3 text-note-text transition-shadow duration-150 hover:shadow-md has-[[open]]:shadow-md">
    <a href="{{ $data['urls']['edit'] }}" data-note-open aria-label="{{ $openLabel }}" class="absolute inset-0 rounded-[14px] focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-line-focus"></a>

    <div class="flex items-start gap-2 group-data-[titled=false]/card:hidden">
        <x-ui.icon name="pin-filled" size="14" data-note-pin-mark class="mt-1 hidden shrink-0 text-icon-brand" />
        <h3 data-note-title dir="auto" class="line-clamp-2 min-w-0 flex-1 text-base/6 font-semibold break-words">{{ $data['title'] }}</h3>
        @include('admin.notes._pin', ['data' => $data, 'pinned' => $pinned, 'placement' => 'header'])
    </div>

    <p data-note-body dir="auto" class="line-clamp-8 text-sm/[22px] break-words whitespace-pre-line" @if (blank($data['content'])) hidden @endif>{{ $data['content'] }}</p>

    <div data-note-tags class="flex flex-wrap items-center gap-1" @if ($data['groups'] === []) hidden @endif>
        @foreach ($data['groups'] as $tagGroup)
            @include('admin.notes._note-tag', ['group' => $tagGroup])
        @endforeach
        {{-- Figma "More Tag" (183:8525): list rows only. --}}
        <span data-note-more-tag title="{{ implode(', ', $hiddenGroupNames) }}" @if ($hiddenGroupNames === []) hidden @endif
              class="relative z-10 hidden h-5 shrink-0 items-center rounded-[10px] bg-surface/70 px-[7px] text-[11px]/4 font-semibold text-note-text in-data-[notes-view=list]:inline-flex">
            <span data-note-more-count aria-hidden="true">+{{ count($hiddenGroupNames) }}</span>
            <span data-note-more-names class="sr-only">{{ implode(', ', $hiddenGroupNames) }}</span>
        </span>
    </div>

    <div class="flex h-8 items-center gap-1">
        <time data-note-time datetime="{{ $data['updated_at'] }}" class="min-w-0 flex-1 truncate text-xs/[18px] text-note-text-muted">{{ $data['updated_human'] ? __('Edited :time', ['time' => $data['updated_human']]) : '' }}</time>
        {{-- List view on phones: one "⋯" button replaces the inline actions (Figma "Note Row / Mobile"). --}}
        <button type="button" data-note-more aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Note actions') }}" title="{{ __('Note actions') }}"
                class="relative z-10 hidden size-9 shrink-0 items-center justify-center rounded-full text-note-icon hover:bg-black/5 dark:hover:bg-white/10">
            <x-ui.icon name="more-horizontal" size="20" />
        </button>
        <div data-note-actions class="flex items-center gap-1">
            @include('admin.notes._pin', ['data' => $data, 'pinned' => $pinned, 'placement' => 'footer'])
            @include('admin.notes._group-menu', ['data' => $data, 'groups' => $groups])
            <form method="POST" action="{{ $data['urls']['destroy'] }}" data-note-delete-form class="relative z-10 opacity-0 transition-opacity group-hover/card:opacity-100 group-focus-within/card:opacity-100 group-has-[[open]]/card:opacity-100 pointer-coarse:opacity-100">
                @csrf
                @method('DELETE')
                <button type="submit" aria-label="{{ __('Delete note') }}" title="{{ __('Delete note') }}"
                        class="flex size-8 items-center justify-center rounded-full text-note-icon hover:bg-black/5 focus-visible:opacity-100 dark:hover:bg-white/10">
                    <x-ui.icon name="trash" size="18" />
                </button>
            </form>
        </div>
    </div>
</article>
