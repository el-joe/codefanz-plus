{{--
    Cinematic home hero (docs/DESIGN_CINEMATIC_SCREENS.md §4.2, Figma 115:17510 / 115:17960). A letterboxed full-bleed
    still: desktop `hero-home` (`-rtl` in Arabic) rendered 123.5% wide and shifted toward the inline end so the monolith
    sits at ~76% (24% in RTL) behind a start-side scrim; below lg the portrait `hero-home-mobile` with an "image window"
    between the lead and the CTAs. The top letterbox bar holds the header. Copy: film-slate eyebrow (flare + amber live
    dot), the cinema headline with the display gradient, lead, CTAs, a title-card rule and the trust row.
    Motion (CSS only, skipped under reduced motion): bars open, copy rises 200ms later, one 20s Ken Burns drift.
--}}
@php($images = \App\Services\SiteImages::class)
<section class="relative isolate flex min-h-svh overflow-hidden bg-cine-void lg:h-svh lg:max-h-[60rem] lg:min-h-[47.5rem]" aria-labelledby="{{ $headingId }}" data-section="hero">
    <div class="absolute inset-x-0 top-16 bottom-6 -z-10 overflow-hidden lg:top-20 lg:bottom-14">
        <div class="absolute inset-0 lg:start-[2.8%] lg:w-[123.5%]">
            <x-site.image name="hero-home" mobile="hero-home-mobile" :sizes="$images::HERO_SIZES" :mobile-sizes="$images::HERO_MOBILE_SIZES" :focal="false" eager described
                          class="cine-kenburns size-full object-cover object-[50%_62%] lg:object-center" />
        </div>
        <div class="absolute inset-0 vignette-cine" aria-hidden="true"></div>
        <div class="absolute inset-0 scrim-hero-mobile lg:scrim-hero" aria-hidden="true"></div>
        <div class="absolute -start-40 top-0 h-[32.5rem] w-[45rem] max-w-full rounded-full bg-[radial-gradient(closest-side,rgb(90_61_245/0.22),transparent)] max-lg:hidden" aria-hidden="true"></div>
    </div>

    {{-- Letterbox bars: oversized by 6vh and translated to their end state (80/56 desktop, 64/24 mobile); see .cine-bar-*. --}}
    <div class="cine-bar-top pointer-events-none absolute inset-x-0 top-0 z-10 h-[calc(4rem+6vh)] bg-cine-void lg:h-[calc(5rem+6vh)]" aria-hidden="true"><span class="absolute inset-x-0 bottom-0 h-px bg-white/10"></span></div>
    <div class="cine-bar-bottom pointer-events-none absolute inset-x-0 bottom-0 z-10 h-[calc(1.5rem+6vh)] bg-cine-void lg:h-[calc(3.5rem+6vh)]" aria-hidden="true"><span class="absolute inset-x-0 top-0 h-px bg-white/10"></span></div>

    <div class="container-page relative z-20 flex items-center pt-26 pb-16 lg:pt-28 lg:pb-20">
        <div class="cine-rise flex w-full max-w-[51.25rem] flex-col items-start gap-6 lg:gap-8">
            @if ($copy['eyebrow'])
                <p class="flex items-center gap-3 type-slate text-cine-teal">
                    <span class="flare-cine w-8 shrink-0 lg:w-12" aria-hidden="true"></span>
                    <span class="size-1.5 shrink-0 rounded-full bg-cine-amber" aria-hidden="true"></span>
                    {{ $copy['eyebrow'] }}
                </p>
            @endif
            <h1 id="{{ $headingId }}" class="type-cine-display-m text-balance text-fg lg:type-cinema lg:text-wrap">
                @if ($copy['is_default_heading'])
                    {{ __('Turning Ideas Into') }} <span class="text-gradient-cine box-decoration-clone">{{ __('Powerful Digital Products') }}</span>
                @else
                    {{ $copy['heading'] }}
                @endif
            </h1>
            @if ($copy['subheading'])
                <p class="max-w-[37.5rem] type-body-lg text-cine-text-soft lg:type-lead">{{ $copy['subheading'] }}</p>
            @endif

            {{-- Mobile "image window": the crystal shows through between the lead and the CTAs (shorter on short screens). --}}
            <div class="h-[18.75rem] shrink-0 [@media(max-height:43.75rem)]:h-50 lg:hidden" aria-hidden="true"></div>

            <div data-hero-actions class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:gap-4">
                <x-ui.button :href="$section->ctaUrl() ?? $contactHref" size="lg" class="lg:h-14 lg:px-7" arrow>{{ $copy['cta_label'] }}</x-ui.button>
                <x-ui.button :href="route('portfolio.index')" variant="secondary" size="lg" class="lg:h-14 lg:px-7">{{ __('Explore Our Work') }}</x-ui.button>
            </div>
            @if ($copy['points'] !== [])
                <div class="flex w-full flex-col gap-6 lg:gap-8">
                    <hr class="w-full max-w-[37.5rem] border-white/10 max-lg:hidden">
                    <ul class="flex flex-col gap-2.5 type-body-sm text-cine-text-soft sm:flex-row sm:flex-wrap sm:gap-x-8 sm:gap-y-2">
                        @foreach ($copy['points'] as $point)
                            <li class="flex items-center gap-2"><x-ui.check-circle :size="18" />{{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</section>
