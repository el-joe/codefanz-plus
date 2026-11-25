{{--
    Cinematic inner page hero (docs/DESIGN_CINEMATIC_SCREENS.md §4.8, Figma 115:18453 / 115:18521). The page opens on a
    shot whose top letterbox bar (80px, 64 on mobile) holds the transparent header, so the hero tucks under it with a
    negative top margin. Copy sits at the foot of the shot (72px bottom padding): breadcrumb, flare + slate eyebrow,
    display h1 (72/72, AR 60/88; 48/48 on mobile), lead in text-soft and the optional actions (default slot, marked
    [data-hero-actions] so the floating assistant launcher steps aside while it is on screen on mobile).

    Variants:
    - still (`image` = a SiteImages name): full-bleed AVIF still with its `-rtl` / `-ltr` mirror per direction, focal
      point as object-position, one Ken Burns drift, vignette and the start-side page scrim (top-down below lg). Eager
      and fetchpriority high (it is the LCP image).
    - case (`media` = an uploaded Media cover, or `image` with `offset`): the key art is offset toward the inline end
      (start 44%, 89% wide) with a 360px seam fade on its start edge; 800 tall (project detail).
    - title card (no image): void with an indigo leak top-start, a teal leak bottom-end and a faint radial grid.
    size = sm (520) | md (560) | lg (600, default) | xl (620) | case (800): desktop heights from §4.8.
    $crumbs = [label => url|null] after "Home". `before` = a slot above the slate (badges, icon tile).
    align = start (default) | center (title-card Blog hero: centred copy and search; the breadcrumb stays for assistive
    technology only, as in Figma 115:18859).
--}}
@props(['eyebrow' => null, 'title', 'lead' => null, 'crumbs' => [], 'image' => null, 'media' => null, 'offset' => false, 'size' => 'lg', 'focal' => null, 'headingId' => null, 'align' => 'start'])

@php
    $image = is_string($image) && $image !== '' ? $image : null;
    $hasStill = $media !== null || $image !== null;
    $offset = $offset || $media !== null;
    $heights = [
        'sm' => 'lg:min-h-[32.5rem]',
        'md' => 'lg:min-h-[35rem]',
        'lg' => 'lg:min-h-[37.5rem]',
        'xl' => 'lg:min-h-[38.75rem]',
        'case' => 'lg:min-h-[50rem]',
    ];
    $hasActions = isset($slot) && trim((string) $slot) !== '';
    $centered = $align === 'center' && ! $hasStill;
@endphp

<section data-page-hero @class([
    'relative isolate -mt-16 flex flex-col overflow-hidden border-b border-cine-hairline bg-cine-void lg:-mt-20',
    $heights[$size] ?? $heights['lg'],
    'min-h-[30rem]' => $hasStill,
])>
    {{-- Top letterbox bar (holds the header) with its inner hairline. --}}
    <div class="pointer-events-none absolute inset-x-0 top-0 z-10 h-16 bg-cine-void lg:h-20" aria-hidden="true"><span class="absolute inset-x-0 bottom-0 h-px bg-white/10"></span></div>

    @if ($hasStill)
        <div class="absolute inset-x-0 top-16 bottom-0 -z-10 overflow-hidden lg:top-20" aria-hidden="true">
            <div @class(['absolute inset-0', 'lg:start-[44%] lg:w-[89%]' => $offset])>
                @if ($media)
                    <x-media.picture :media="$media" :sizes="'(min-width: 64rem) 89vw, 100vw'" eager alt="" class="cine-kenburns size-full! max-w-none object-cover" />
                @else
                    <x-site.image :name="$image" :focal="$focal" :sizes="$offset ? '(min-width: 64rem) 89vw, 100vw' : '100vw'" eager class="cine-kenburns size-full object-cover" />
                @endif
                @if ($offset)
                    <div class="absolute inset-y-0 start-0 w-90 seam-fade-cine max-lg:hidden"></div>
                @endif
            </div>
            <div class="absolute inset-0 vignette-cine"></div>
            <div class="absolute inset-0 scrim-page"></div>
        </div>
    @else
        <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
            <div class="absolute inset-0 top-16 bg-grid-v2 opacity-70 lg:top-20"></div>
            <div class="absolute -start-48 -top-40 h-[36rem] w-[52rem] max-w-[140%] rounded-full bg-[radial-gradient(closest-side,rgb(90_61_245/0.24),transparent)]"></div>
            <div class="absolute -end-40 -bottom-56 h-[30rem] w-[44rem] max-w-[120%] rounded-full bg-[radial-gradient(closest-side,rgb(26_213_200/0.12),transparent)]"></div>
        </div>
    @endif

    <div @class([
        'container-page relative z-20 flex flex-1 flex-col justify-end gap-5 pt-28 pb-12 lg:gap-6 lg:pt-36 lg:pb-18',
        'items-center text-center' => $centered,
    ])>
        <nav aria-label="{{ __('Breadcrumb') }}" @class(['sr-only' => $centered])>
            <ol class="flex flex-wrap items-center gap-2 type-body-sm text-cine-text-muted">
                <li><a href="{{ route('home') }}" class="rounded-sm transition-colors hover:text-fg">{{ __('Home') }}</a></li>
                @foreach ($crumbs as $label => $url)
                    <li class="flex min-w-0 items-center gap-2">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 rtl:-scale-x-100"><path d="m9 6 6 6-6 6"/></svg>
                        @if ($url)
                            <a href="{{ $url }}" class="rounded-sm transition-colors hover:text-fg">{{ $label }}</a>
                        @else
                            <span aria-current="page" class="truncate text-fg">{{ $label }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
        <div @class(['cine-rise flex max-w-[62.5rem] flex-col gap-5 lg:gap-6', $centered ? 'items-center' : 'items-start'])>
            {{ $before ?? '' }}
            @if ($eyebrow)
                <p class="flex items-center gap-3 type-slate text-cine-teal">
                    <span class="flare-cine w-8 shrink-0 lg:w-12" aria-hidden="true"></span>
                    {{ $eyebrow }}
                    @if ($centered)
                        <span class="flare-cine w-8 shrink-0 -scale-x-100 lg:w-12" aria-hidden="true"></span>
                    @endif
                </p>
            @endif
            <h1 @if ($headingId) id="{{ $headingId }}" @endif @class(['text-balance text-fg type-cine-display-m', $size === 'case' ? 'lg:type-cine-display-case' : 'lg:type-cine-display-l'])>{{ $title }}</h1>
            @if (filled($lead))
                <p class="max-w-[38.75rem] type-body-lg text-cine-text-soft lg:type-lead">{{ $lead }}</p>
            @endif
            @if ($hasActions)
                <div data-hero-actions @class(['w-full', 'flex justify-center' => $centered])>{{ $slot }}</div>
            @endif
        </div>
    </div>
</section>
@php($structuredData = app(\App\Services\Seo\StructuredData::class))
{{ $structuredData->script($structuredData->breadcrumbs([__('Home') => route('home'), ...$crumbs])) }}
