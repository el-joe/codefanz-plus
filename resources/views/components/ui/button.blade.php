{{--
    Figma "Button": SM 32 / MD 40 / LG 48 high, radius-md. `arrow` appends the trailing arrow (mirrored in RTL).
    Cinematic (public site only, `site:` variant, §4.6): radius 12; primary = indigo with the glow, on hover the lighter
    indigo, a 2px lift, the amber glint and one light sweep; secondary = glass (white 6%, 16% hairline, 12px blur);
    the arrow nudges 4px toward the inline end. Admin and portal keep the v1 look.
--}}
@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'submit', 'arrow' => false])

@php
    $base = 'group/button inline-flex items-center justify-center gap-2 rounded-md transition-colors focus-visible:outline-2 disabled:cursor-not-allowed disabled:border-transparent disabled:bg-disabled disabled:text-fg-disabled site:rounded-cine-control site:transition site:duration-200 site:ease-out site:[--sweep-duration:700ms]';
    $sizes = [
        'sm' => 'px-3 py-1.5 type-label-md',
        'md' => 'px-4 py-2.5 type-label-md',
        'lg' => 'px-6 py-3 type-label-lg',
    ];
    $variants = [
        'primary' => 'bg-brand text-fg-on-brand hover:bg-brand-hover site:sweep site:shadow-cine-glow site:hover:-translate-y-0.5 site:hover:shadow-cine-glow-hover site:active:bg-cine-indigo-press site:active:translate-y-0 site:disabled:translate-y-0 site:disabled:opacity-40 site:disabled:shadow-none',
        'secondary' => 'border border-line-strong bg-surface text-fg hover:border-line-brand hover:bg-subtle site:sweep site:border-white/16 site:bg-white/6 site:backdrop-blur-[12px] site:hover:border-white/28 site:hover:bg-white/10 site:active:bg-white/4',
        'ghost' => 'text-fg-brand hover:bg-brand-subtle',
        'danger' => 'bg-danger text-fg-on-brand hover:bg-danger-hover',
    ];
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}@if ($arrow)<x-ui.arrow :size="$size === 'sm' ? 16 : 20" class="site:transition-transform site:duration-200 site:group-hover/button:translate-x-1 site:rtl:group-hover/button:-translate-x-1" />@endif</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}@if ($arrow)<x-ui.arrow :size="$size === 'sm' ? 16 : 20" class="site:transition-transform site:duration-200 site:group-hover/button:translate-x-1 site:rtl:group-hover/button:-translate-x-1" />@endif</button>
@endif
