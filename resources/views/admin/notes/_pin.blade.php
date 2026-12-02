{{--
    Pin toggle of a note card. A titled card shows it in the header, an untitled card in the footer (the other copy is
    hidden by the card's data-titled). Visible while pinned, on hover, on keyboard focus and always on touch screens.
--}}
<form method="POST" action="{{ $data['urls']['pin'] }}" data-note-pin-form data-placement="{{ $placement }}"
      class="relative z-10 shrink-0 opacity-0 transition-opacity group-hover/card:opacity-100 group-focus-within/card:opacity-100 group-has-[[open]]/card:opacity-100 group-data-[pinned=true]/card:opacity-100 pointer-coarse:opacity-100 {{ $placement === 'header' ? '' : 'group-data-[titled=true]/card:hidden' }}">
    @csrf
    @method('PATCH')
    <button type="submit" aria-pressed="{{ $pinned ? 'true' : 'false' }}" aria-label="{{ __('Pin note') }}" title="{{ $pinned ? __('Unpin note') : __('Pin note') }}"
            class="flex size-8 items-center justify-center rounded-full text-note-icon hover:bg-black/5 group-data-[pinned=true]/card:text-icon-brand dark:hover:bg-white/10">
        <x-ui.icon name="pin" size="18" class="group-data-[pinned=true]/card:hidden" />
        <x-ui.icon name="pin-filled" size="18" class="hidden group-data-[pinned=true]/card:block" />
    </button>
</form>
