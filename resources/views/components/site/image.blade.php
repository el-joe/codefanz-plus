{{--
    Static site image (App\Services\SiteImages): <picture> with AVIF first, then WebP; a JPEG (v2) or WebP (cinematic)
    <img> fallback; intrinsic width/height (no layout shift); lazy + async decoding by default; `eager` = LCP image
    (eager, fetchpriority high). Decorative by default (alt=""); `described` uses the localized alt text from the image map.
    Cinematic images also get their focal point as object-position (override with `focal`) and, on RTL pages, the `-rtl`
    mirror when one exists (`rtl` = false keeps the original). `mobile` = another image served below the lg breakpoint
    (art direction, e.g. the portrait home hero), with `mobile-sizes`.
--}}
@props(['name', 'sizes' => '100vw', 'eager' => false, 'described' => false, 'rtl' => true, 'focal' => null, 'mobile' => null, 'mobileSizes' => '100vw'])

@php
    $images = \App\Services\SiteImages::class;
    $name = $rtl ? $images::localized($name) : $name;
    $definition = $images::definition($name);
    $fallback = $images::fallback($name);
    $position = $focal ?? ($images::isCinematic($name) ? $images::focal($name) : null);
    $mobileName = $mobile ? ($rtl ? $images::localized($mobile) : $mobile) : null;
@endphp

<picture>
    @if ($mobileName)
        @php($mobileDefinition = $images::definition($mobileName))
        <source media="{{ $images::HERO_MOBILE_MEDIA }}" type="image/avif" srcset="{{ $images::srcset($mobileName, 'avif') }}" sizes="{{ $mobileSizes }}" width="{{ $mobileDefinition['width'] }}" height="{{ $mobileDefinition['height'] }}">
        <source media="{{ $images::HERO_MOBILE_MEDIA }}" type="image/webp" srcset="{{ $images::srcset($mobileName, 'webp') }}" sizes="{{ $mobileSizes }}" width="{{ $mobileDefinition['width'] }}" height="{{ $mobileDefinition['height'] }}">
    @endif
    <source type="image/avif" srcset="{{ $images::srcset($name, 'avif') }}" sizes="{{ $sizes }}">
    <source type="image/webp" srcset="{{ $images::srcset($name, 'webp') }}" sizes="{{ $sizes }}">
    <img src="{{ $images::url($name, $fallback['width'], $fallback['format']) }}" width="{{ $definition['width'] }}" height="{{ $definition['height'] }}"
         alt="{{ $described ? $images::alt($name) : '' }}" decoding="{{ $eager ? 'sync' : 'async' }}" loading="{{ $eager ? 'eager' : 'lazy' }}" @if ($eager) fetchpriority="high" @endif
         @if ($position) style="object-position: {{ $position }}" @endif
         {{ $attributes }}>
</picture>
