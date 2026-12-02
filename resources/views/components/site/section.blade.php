{{--
    Public page band (Figma section rhythm): full-width background, 1280px content (80px gutters, 20px on mobile),
    128px vertical padding (56px on mobile). tone: canvas | surface | subtle | none. Extra attributes land on <section>.
    Cinematic: canvas = void, surface/subtle = night. `backdrop` = a cinematic still (its `-rtl` mirror in Arabic) at the
    top of the band behind the section + blend scrims (§4.4), `backdrop-height` its height classes; on desktop it drifts
    with a 0.15× parallax (cinematic.js, disabled under reduced motion). Below lg the still is 380px tall and wider than
    the screen, offset toward the inline end.
--}}
@props(['tone' => 'surface', 'inner' => 'flex flex-col gap-12', 'backdrop' => null, 'backdropHeight' => 'h-[23.75rem] lg:h-160'])

@php
    $tones = ['canvas' => 'bg-cine-void', 'surface' => 'bg-cine-night', 'subtle' => 'bg-cine-night', 'none' => ''];
@endphp

{{-- A backdrop band is always void: its scrims fade the still into void, so a night band would show a seam. --}}
<section {{ $attributes->merge(['class' => 'section-y '.($backdrop ? 'relative isolate overflow-hidden bg-cine-void' : ($tones[$tone] ?? $tones['surface']))]) }}>
    @if ($backdrop)
        <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 overflow-hidden {{ $backdropHeight }}">
            <div data-parallax class="absolute inset-x-0 -inset-y-16 max-lg:w-[calc(100%+15rem)]">
                <x-site.image :name="$backdrop" sizes="(min-width: 64rem) 100vw, calc(100vw + 15rem)" described class="size-full object-cover" />
            </div>
            <div class="absolute inset-0 scrim-section" aria-hidden="true"></div>
        </div>
    @endif
    <div class="container-page {{ $inner }}">
        {{ $slot }}
    </div>
</section>
