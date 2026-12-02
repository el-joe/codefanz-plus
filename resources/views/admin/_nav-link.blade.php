{{-- One admin sidebar link (layouts/admin). Top-level links shrink to an icon in the desktop rail (lg:in-data-[collapsed=true]); group children show their label inside the flyout. --}}
<a href="{{ route($item['route']) }}" data-nav-link @if ($item['active']) aria-current="page" @endif @unless ($child) title="{{ $item['label'] }}" @endunless
   class="group/link relative flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-line-focus {{ $item['active'] ? 'bg-brand-subtle text-fg' : 'text-fg-secondary hover:bg-subtle hover:text-fg' }} {{ $child ? 'ps-7 lg:in-data-[collapsed=true]:ps-3' : 'lg:in-data-[collapsed=true]:size-11 lg:in-data-[collapsed=true]:justify-center lg:in-data-[collapsed=true]:px-0' }}">
    @if ($item['active'] && $child)
        <span class="absolute inset-y-2 start-0 w-0.5 rounded-full bg-brand-300" aria-hidden="true"></span>
    @endif
    <x-ui.icon :name="$item['icon']" :size="$child ? 18 : 20" class="shrink-0 {{ $item['active'] ? 'text-icon-brand' : 'text-icon-secondary group-hover/link:text-icon-primary' }}" />
    <span class="min-w-0 flex-1 truncate {{ $child ? '' : 'lg:in-data-[collapsed=true]:sr-only' }}">{{ $item['label'] }}</span>
    @if (! empty($item['count']))
        <span class="rounded-full bg-brand px-2 py-0.5 text-xs font-semibold text-fg-on-brand {{ $child ? '' : 'lg:in-data-[collapsed=true]:absolute lg:in-data-[collapsed=true]:-end-1 lg:in-data-[collapsed=true]:-top-1 lg:in-data-[collapsed=true]:px-1.5' }}">{{ $item['count'] }}</span>
    @endif
</a>
