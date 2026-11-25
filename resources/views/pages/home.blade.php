{{--
    Homepage built from the managed sections (Admin → Homepage). Each block: section, copy (translated or default) and data.
    Bands alternate void / night by position, so hiding or reordering sections keeps the rhythm. Titled sections get a
    film-slate number (01 — OUR SERVICES …) in display order; the hero, stats band and CTA band are not numbered.
    When the hero opens the page its letterbox holds the header (no <main> offset).
--}}
@php
    $contactHref = route('quote');
    $hero = $blocks->first(fn ($block) => $block['section']->type === \App\Enums\PageSectionType::Hero);
    $unnumbered = [\App\Enums\PageSectionType::Hero, \App\Enums\PageSectionType::Statistics, \App\Enums\PageSectionType::Cta];
    $sectionNumber = 0;
    $images = \App\Services\SiteImages::class;
@endphp

<x-layouts.public
    :title="$hero['copy']['heading'] ?? __('Turning Ideas Into Powerful Digital Products')"
    :description="mb_strlen($hero['copy']['subheading'] ?? '') > 0 && mb_strlen($hero['copy']['subheading']) <= 160 ? $hero['copy']['subheading'] : __('CodeFanz designs, builds and scales web platforms, mobile apps, SaaS products and AI-powered automation.')"
    :alternates="\App\Models\Language::active()->keys()->mapWithKeys(fn ($code) => [$code => route('home', ['locale' => $code])])->all()"
    :letterbox="($blocks->first()['section'] ?? null)?->type === \App\Enums\PageSectionType::Hero">
    @if ($hero)
        <x-slot:head>
            {{-- LCP: preload the hero still for this viewport and direction (AVIF; browsers without AVIF skip the hint and use the <picture> WebP). --}}
            <link rel="preload" as="image" type="image/avif" fetchpriority="high" media="{{ $images::HERO_MOBILE_MEDIA }}"
                  imagesrcset="{{ $images::srcset('hero-home-mobile', 'avif') }}" imagesizes="{{ $images::HERO_MOBILE_SIZES }}">
            <link rel="preload" as="image" type="image/avif" fetchpriority="high" media="(min-width: 64rem)"
                  imagesrcset="{{ $images::srcset($images::localized('hero-home'), 'avif') }}" imagesizes="{{ $images::HERO_SIZES }}">
        </x-slot:head>
    @endif
    @foreach ($blocks as $block)
        @php($number = in_array($block['section']->type, $unnumbered, true) ? null : str_pad((string) ++$sectionNumber, 2, '0', STR_PAD_LEFT))
        @include('home.sections.'.$block['section']->type->value, [
            'section' => $block['section'],
            'copy' => $block['copy'],
            'data' => $block['data'],
            'contactHref' => $contactHref,
            'headingId' => 'section-'.$block['section']->type->value,
            'tone' => $loop->odd ? 'canvas' : 'surface',
            'number' => $number,
        ])
    @endforeach
</x-layouts.public>
