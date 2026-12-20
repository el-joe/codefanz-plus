{{--
    Cinematic poster card (§4.5 Card/Project): a 410×560 poster (350×460 on mobile) that is entirely one link. Layers:
    cover still > poster scrim > copy at the foot (badges, title, summary, tech chips, "View case study"). Hover: image
    scale 1.04 over 500ms, brighter hairline, −4px, deeper shadow and one light sweep; keyboard focus rings the card.
    Expects $project loaded with PortfolioController::cardRelations(). Without an uploaded cover it uses the cinematic
    still for its industry/type (SiteImages::projectCover, stable and meaningful, never by id).
--}}
@php
    $cardTranslation = $project->exactTranslation(app()->getLocale());
    $cardCover = $project->coverImage();
    $headingTag = $headingTag ?? 'h3';
    $cardCoverSizes = '(min-width: 1024px) 410px, (min-width: 768px) 50vw, 100vw';
    $cardImageClass = 'size-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.04] motion-reduce:transition-none motion-reduce:group-hover:scale-100';
@endphp

<li class="group sweep relative isolate flex aspect-[35/46] flex-col justify-end overflow-hidden rounded-[1.25rem] border border-white/10 bg-cine-surface shadow-cine-card transition duration-240 ease-out hover:-translate-y-1 hover:border-white/22 hover:shadow-cine-card-hover has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-3 has-[a:focus-visible]:outline-cine-indigo-300 lg:aspect-[41/56] lg:rounded-cine-card">
    <div class="absolute inset-0 -z-10">
        @if ($cardCover)
            <x-media.picture :media="$cardCover" :sizes="$cardCoverSizes" :class="$cardImageClass" />
        @else
            <x-site.image :name="\App\Services\SiteImages::projectCover($project)" :sizes="$cardCoverSizes" :class="$cardImageClass" />
        @endif
        <div class="absolute inset-0 scrim-poster" aria-hidden="true"></div>
    </div>
    <div class="flex flex-col items-start gap-3 p-6 lg:p-7">
        <p class="flex flex-wrap items-center gap-2">
            <x-ui.badge tone="brand" :dot="false">{{ $project->type->label() }}</x-ui.badge>
            @if ($project->live_url)
                <x-ui.badge tone="success">{{ __('Live') }}</x-ui.badge>
            @endif
            @if ($industryName = $project->industry?->exactTranslation(app()->getLocale())?->name)
                <span class="type-body-xs text-fg-secondary">{{ $industryName }}</span>
            @endif
        </p>
        <{{ $headingTag }} class="type-card-title text-fg">
            <a href="{{ route('portfolio.show', ['slug' => $cardTranslation->slug]) }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $cardTranslation->title }}</a>
        </{{ $headingTag }}>
        @if ($cardTranslation->summary)
            <p class="line-clamp-3 type-body-sm text-fg-secondary">{{ $cardTranslation->summary }}</p>
        @endif
        @if ($project->technologies->isNotEmpty())
            <ul class="flex flex-wrap gap-1.5" aria-label="{{ __('Technologies') }}">
                @foreach ($project->technologies->take(4) as $technology)
                    <li class="rounded-full bg-white/8 px-2.5 py-[3px] type-body-xs text-fg-secondary" dir="auto">{{ $technology->translation()?->name ?? $technology->key }}</li>
                @endforeach
            </ul>
        @endif
        <span class="inline-flex items-center gap-1.5 pt-1 type-label-md text-fg-brand" aria-hidden="true">
            {{ __('View case study') }}
            <x-ui.arrow :size="16" class="transition-transform duration-200 group-hover:translate-x-1 rtl:group-hover:-translate-x-1" />
        </span>
    </div>
</li>
