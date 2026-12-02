{{--
    Figma "Note Group Chip" (142:548): 32px pill, colour dot, label, count; selected = brand-subtle + check. The
    selected look follows aria-current on the link, so the notes script can reuse this markup (from a <template>) and
    only toggle attributes. Group chips get a 20px "⋯" button (JavaScript only) that opens the Group Menu.
    $label, $href, $selected, $tone (?string, null = no dot), $count (?int), $groupId (?int), $menu (bool)
--}}
<span data-group-chip @if ($groupId) data-group-id="{{ $groupId }}" @endif
      class="group/chip inline-flex h-8 shrink-0 items-center rounded-full border border-line bg-surface text-xs/4 font-semibold tracking-[0.2px] whitespace-nowrap text-fg-secondary transition-colors hover:bg-subtle has-[[aria-current=true]]:border-line-brand has-[[aria-current=true]]:bg-brand-subtle has-[[aria-current=true]]:text-fg-brand">
    <a href="{{ $href }}" data-chip-link @if ($selected) aria-current="true" @endif
       class="inline-flex h-full items-center gap-1.5 rounded-full px-3 {{ $menu ? 'group-hover/chip:pe-1 group-focus-within/chip:pe-1 pointer-coarse:pe-1' : '' }}">
        <x-ui.icon name="check" size="14" class="hidden shrink-0 group-has-[[aria-current=true]]/chip:block" />
        @if ($tone !== null)
            <span data-chip-dot data-note-tone="{{ $tone }}" class="size-3 shrink-0 rounded-full bg-(--note-dot) data-[note-tone=default]:border data-[note-tone=default]:border-note-swatch-ring" aria-hidden="true"></span>
        @endif
        <span data-chip-label dir="auto" class="max-w-40 truncate">{{ $label }}</span>
        @if ($count !== null)
            <span data-chip-count class="font-medium text-fg-tertiary group-has-[[aria-current=true]]/chip:text-fg-brand">{{ $count }}</span>
        @endif
    </a>
    @if ($menu)
        <button type="button" data-chip-menu aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Group options for :name', ['name' => $label]) }}"
                class="me-1.5 hidden size-5 shrink-0 items-center justify-center rounded-full border border-current/40 hover:bg-black/5 group-hover/chip:flex group-focus-within/chip:flex aria-expanded:flex pointer-coarse:flex dark:hover:bg-white/10">
            <x-ui.icon name="more-horizontal" size="14" />
        </button>
    @endif
</span>
