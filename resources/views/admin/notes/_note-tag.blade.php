{{--
    One group tag on a note card / row (Figma Note Card "group-tag": 20px pill, radius 10, 8px dot, 11 SemiBold).
    The notes script clones the empty copy from a <template> for cards it renders, so both stay identical.
    $group: array{id: int, name: string, color: string}|null
--}}
<span data-note-tag @if ($group) data-group-id="{{ $group['id'] }}" @endif
      class="inline-flex h-5 max-w-full min-w-0 shrink-0 items-center gap-[5px] rounded-[10px] bg-surface/70 ps-[7px] pe-2 text-[11px]/4 font-semibold text-note-text">
    <span data-note-tag-dot data-note-tone="{{ $group['color'] ?? 'default' }}" class="size-2 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
    <span data-note-tag-name dir="auto" class="truncate">{{ $group['name'] ?? '' }}</span>
</span>
