{{--
    Figma "Section Header" (cinematic §4.3): film-slate eyebrow (`01 — OUR SERVICES`, teal), H2 (56/60, 34/38 on mobile;
    Arabic metrics with 0 tracking) and an optional lead. `number` prefixes the eyebrow; in Arabic the digits stay Latin
    and sit at the inline start (<span dir="ltr">). align = start (default on the cinematic home) | center (960px column,
    the quiet interludes: testimonials, FAQ). Empty subtitles are not rendered. Blur-fades in on scroll (reveal.js).
--}}
@props(['eyebrow' => null, 'heading', 'subheading' => null, 'id' => null, 'align' => 'center', 'headingTag' => 'h2', 'number' => null])

<div data-reveal {{ $attributes->class(['flex flex-col gap-3', 'mx-auto max-w-[60rem] items-center text-center' => $align === 'center', 'min-w-0 flex-1 items-start text-start' => $align !== 'center']) }}>
    @if ($eyebrow || $number)
        <p class="type-slate text-cine-teal">
            @if ($number)
                <span dir="ltr">{{ $number }}</span>{{ $eyebrow ? ' — ' : '' }}
            @endif
            {{ $eyebrow }}
        </p>
    @endif
    <{{ $headingTag }} @if ($id) id="{{ $id }}" @endif @class(['type-cine-h2-mobile text-fg lg:type-cine-h2', 'max-w-[60rem]', 'text-balance' => $align === 'center'])>{{ $heading }}</{{ $headingTag }}>
    @if (filled($subheading))
        <p class="max-w-[60rem] type-body-lg text-fg-secondary lg:type-lead">{{ $subheading }}</p>
    @endif
</div>
