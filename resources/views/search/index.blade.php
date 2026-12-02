<x-layouts.public
    :title="$term !== '' ? __('Search results for “:term”', ['term' => $term]) : __('Search')"
    :description="__('Search CodeFanz services, projects, products, articles and pages.')"
    robots="noindex"
    :alternates="\App\Models\Language::active()->keys()->mapWithKeys(fn ($code) => [$code => route('search', ['locale' => $code])])->all()">
    <x-site.page-hero :title="__('Search')" :crumbs="[__('Search') => null]" size="sm">
        <form method="GET" action="{{ route('search') }}" role="search" class="flex h-12 w-full max-w-xl items-center gap-2 rounded-cine-control border border-white/14 bg-cine-surface ps-4 pe-1.5 transition-[border-color,box-shadow] hover:border-white/24 focus-within:border-cine-indigo-300 focus-within:shadow-[0_0_0_3px_#05060d,0_0_0_5px_#9c8cff,0_0_16px_5px_rgb(90_61_245/0.45)]">
            <label for="site-search" class="sr-only">{{ __('Search the site') }}</label>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-icon-secondary"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input id="site-search" type="search" name="q" value="{{ $term }}" maxlength="80" required minlength="2" placeholder="{{ __('Search the site…') }}" data-field-bare class="w-full bg-transparent type-body-md text-fg placeholder:text-cine-placeholder focus:outline-none">
            <button type="submit" class="rounded-lg px-4 py-1.5 type-label-md text-fg-brand hover:bg-white/6">{{ __('Search') }}</button>
        </form>
    </x-site.page-hero>

    <x-site.section tone="canvas" inner="flex flex-col gap-10 [&>*]:max-w-4xl" aria-live="polite">
        @if ($term === '')
            <p class="type-body-md text-fg-secondary">{{ __('Type at least two characters to search.') }}</p>
        @elseif ($groups === [])
            <x-ui.empty-state class="rounded-cine-card border border-dashed border-cine-hairline-strong" :title="__('No results for “:term”', ['term' => $term])" :description="__('Try another word, or contact us and we will point you in the right direction.')" />
        @else
            @foreach ($groups as $heading => $results)
                <section aria-labelledby="results-{{ $loop->index }}" class="flex flex-col gap-4">
                    <h2 id="results-{{ $loop->index }}" class="type-h4 text-fg">{{ $heading }}</h2>
                    <ul class="flex flex-col gap-3">
                        @foreach ($results as $result)
                            <li class="group sweep relative flex items-center gap-4 rounded-cine-media border border-cine-hairline bg-cine-surface px-5 py-4 transition duration-240 hover:border-cine-indigo-300/45 hover:bg-cine-surface-2">
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <a href="{{ $result['url'] }}" class="type-label-lg text-fg after:absolute after:inset-0 after:rounded-cine-media group-hover:text-fg-brand focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-line-focus">{{ $result['title'] }}</a>
                                    @if ($result['summary'])
                                        <p class="type-body-sm text-fg-secondary">{{ $result['summary'] }}</p>
                                    @endif
                                </div>
                                <x-ui.arrow class="text-icon-secondary transition-transform group-hover:translate-x-1 group-hover:text-icon-brand rtl:group-hover:-translate-x-1" />
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
    </x-site.section>
</x-layouts.public>
