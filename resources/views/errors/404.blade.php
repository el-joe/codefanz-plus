@php(\App\Services\ErrorPageLocale::apply(request()))
<x-layouts.error code="404" :title="__('This page can’t be found')" :message="__('The link may be broken or the page may have moved. Try searching or head to one of these pages.')">
    @php($locale = app()->getLocale())
    <div class="flex flex-wrap gap-3">
        <x-ui.button :href="route('home', ['locale' => $locale])" size="lg">{{ __('Go to homepage') }}</x-ui.button>
        <x-ui.button :href="route('contact', ['locale' => $locale])" variant="secondary" size="lg">{{ __('Contact us') }}</x-ui.button>
    </div>
    {{-- Search only: no field label/helper from the contact form (designer QA); the input is named by aria-label. --}}
    <form method="GET" action="{{ route('search', ['locale' => $locale]) }}" role="search" aria-label="{{ __('Search the site') }}" class="flex h-12 w-full max-w-[26rem] items-center gap-2 rounded-cine-control border border-white/14 bg-cine-surface/80 ps-4 pe-1.5 backdrop-blur-[12px] transition-[border-color,box-shadow] hover:border-white/24 focus-within:border-cine-indigo-300 focus-within:shadow-[0_0_0_3px_#05060d,0_0_0_5px_#9c8cff,0_0_16px_5px_rgb(90_61_245/0.45)]">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-icon-secondary"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input id="error-search" type="search" name="q" maxlength="80" required aria-label="{{ __('Search the site') }}" placeholder="{{ __('Search the site…') }}" data-field-bare class="w-full bg-transparent type-body-md text-fg placeholder:text-cine-placeholder focus:outline-none">
        <button type="submit" class="rounded-lg px-4 py-1.5 type-label-md text-fg-brand hover:bg-white/8">{{ __('Search') }}</button>
    </form>
    <nav aria-label="{{ __('Popular pages') }}">
        <ul class="flex flex-wrap gap-2">
            @foreach ([
                __('Services') => route('services.index', ['locale' => $locale]),
                __('Portfolio') => route('portfolio.index', ['locale' => $locale]),
                __('Blog') => route('blog.index', ['locale' => $locale]),
                __('Request a Quote') => route('quote', ['locale' => $locale]),
            ] as $label => $url)
                <li><a href="{{ $url }}" class="inline-flex rounded-full border border-white/16 bg-white/6 px-4 py-2 type-label-md text-fg backdrop-blur-[12px] transition-colors hover:border-white/28 hover:bg-white/10">{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>
</x-layouts.error>
