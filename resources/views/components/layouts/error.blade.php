{{--
    Error page shell with the public look. It must render without the database or a session (500, 503):
    languages come from config, no Settings/menus/Language queries, no CSRF token.
    Each error view calls ErrorPageLocale::apply() first, so its translated strings use the right language.
--}}
@props(['code', 'title', 'message' => null, 'tone' => 'brand', 'footer' => true, 'image' => null])
{{--
    Cinematic error shot (docs/DESIGN_CINEMATIC_SCREENS.md §4.10, Figma 115:19165 / 115:19182): a letterboxed full-viewport
    still (`error-404` for 4xx, `error-500` for 5xx; static files, no database) offset toward the inline end behind a
    seam fade, the error scrim, vignette and scanlines. Start-aligned copy (max 640): slate `ERROR 404`, the gradient code,
    title, body, then the page's slot (actions, search, reference, quick links). Below lg the still sits on top and the
    copy follows under a top-down scrim. `tone` is kept for callers; every code uses the cinematic display gradient.
--}}

@php
    $languages = collect(config('codefanz.languages'))->keyBy('code');
    $locale = app()->getLocale();
    $direction = $languages[$locale]['direction'] ?? 'ltr';
    $home = route('home', ['locale' => $locale]);
    $image ??= (int) $code >= 500 ? 'error-500' : 'error-404';
    // Static navigation (Figma navbar order): route() only, never the menu tables.
    $nav = [
        __('Services') => route('services.index', ['locale' => $locale]),
        __('Portfolio') => route('portfolio.index', ['locale' => $locale]),
        __('Products') => route('products.index', ['locale' => $locale]),
        __('Technologies') => route('technologies.index', ['locale' => $locale]),
        __('Blog') => route('blog.index', ['locale' => $locale]),
        __('About') => route('about', ['locale' => $locale]),
    ];
    $footerColumns = [
        __('Company') => [__('About Us') => route('about', ['locale' => $locale]), __('Portfolio') => route('portfolio.index', ['locale' => $locale]), __('Careers') => route('careers.index', ['locale' => $locale]), __('Contact') => route('contact', ['locale' => $locale])],
        __('Resources') => [__('Blog') => route('blog.index', ['locale' => $locale]), __('Products') => route('products.index', ['locale' => $locale]), __('Technologies') => route('technologies.index', ['locale' => $locale]), __('FAQ') => route('faq.index', ['locale' => $locale])],
    ];
    $shortNames = ['ar' => 'عربي'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}" class="dark" data-theme="cinematic">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · CodeFanz</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen flex-col bg-cine-void text-fg" data-site>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2">{{ __('Skip to content') }}</a>

    {{-- The header lives in the top letterbox bar (80px, 64 on mobile), transparent over void: error pages load no JavaScript. --}}
    <header class="absolute inset-x-0 top-0 z-30">
        <div class="container-page flex h-16 items-center gap-4 lg:h-20">
            <a href="{{ $home }}" class="shrink-0 rounded-md" aria-label="{{ __('CodeFanz home') }}"><x-ui.logo :size="34" class="lg:hidden" /><x-ui.logo :size="40" class="max-lg:hidden" /></a>
            <nav class="hidden flex-1 justify-center xl:flex" aria-label="{{ __('Main navigation') }}">
                <ul class="flex items-center gap-x-7">
                    @foreach ($nav as $label => $url)
                        <li><a href="{{ $url }}" class="rounded-sm py-2 type-label-md whitespace-nowrap text-fg transition-colors hover:text-fg-brand">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>
            <div class="ms-auto flex items-center gap-2 lg:gap-3 xl:ms-0">
                @foreach ($languages as $languageCode => $language)
                    @continue($languageCode === $locale)
                    <a href="{{ route('home', ['locale' => $languageCode]) }}" hreflang="{{ $languageCode }}" lang="{{ $languageCode }}" class="inline-flex min-h-10 min-w-10 items-center justify-center gap-1.5 rounded-cine-control px-3.5 py-2 type-label-md text-fg hover:bg-white/6">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 text-icon-primary"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        <span class="max-sm:sr-only">{{ $shortNames[$languageCode] ?? $language['native_name'] }}</span>
                    </a>
                @endforeach
                <x-ui.button :href="route('login')" variant="ghost" class="whitespace-nowrap max-lg:hidden">{{ __('Client Portal') }}</x-ui.button>
                <x-ui.button :href="route('quote', ['locale' => $locale])" class="whitespace-nowrap max-md:hidden" arrow>{{ __('Start Your Project') }}</x-ui.button>
            </div>
        </div>
    </header>

    <main id="main" class="relative isolate flex flex-1 flex-col overflow-hidden bg-cine-void lg:min-h-[47.5rem]">
        {{-- Still: mobile = a 26rem shot under the header bar; desktop = offset toward the inline end between the bars. --}}
        <div class="absolute inset-x-0 top-16 -z-10 h-[26rem] overflow-hidden lg:top-20 lg:bottom-14 lg:h-auto" aria-hidden="true">
            <div class="absolute inset-0 lg:start-[25%] lg:w-[83%]">
                <x-site.image :name="$image" sizes="(min-width: 64rem) 83vw, 100vw" eager class="cine-kenburns size-full object-cover" />
                <div class="absolute inset-y-0 start-0 w-90 seam-fade-cine max-lg:hidden"></div>
            </div>
            <div class="absolute inset-0 vignette-cine"></div>
            <div class="absolute inset-0 scrim-error"></div>
        </div>
        {{-- Letterbox bars (80/56 desktop, 64/24 mobile) with their inner hairlines. --}}
        <div class="pointer-events-none absolute inset-x-0 top-0 z-10 h-16 bg-cine-void lg:h-20" aria-hidden="true"><span class="absolute inset-x-0 bottom-0 h-px bg-white/10"></span></div>
        <div class="pointer-events-none absolute inset-x-0 bottom-0 z-10 h-6 bg-cine-void lg:h-14" aria-hidden="true"><span class="absolute inset-x-0 top-0 h-px bg-white/10"></span></div>

        <div class="container-page relative z-20 flex flex-1 items-end pt-[19rem] pb-16 lg:items-center lg:pt-32 lg:pb-26">
            <div class="cine-rise flex w-full max-w-[40rem] flex-col items-start gap-5">
                <p class="flex items-center gap-3 type-slate text-cine-teal">
                    <span class="flare-cine w-8 shrink-0 lg:w-12" aria-hidden="true"></span>
                    {{ __('Error') }} <span dir="ltr">{{ $code }}</span>
                </p>
                {{-- Latin digits: the display gradient keeps its left-to-right direction in Arabic (text-gradient-v2 never flips). --}}
                <p class="type-error-code text-gradient-v2 pb-2" aria-hidden="true" dir="ltr">{{ $code }}</p>
                <h1 class="type-cine-h2-mobile text-balance text-fg lg:type-cine-h2">{{ $title }}</h1>
                @if ($message)
                    <p class="max-w-[35rem] type-body-lg text-cine-text-soft lg:type-lead">{{ $message }}</p>
                @endif
                {{ $slot }}
            </div>
        </div>
    </main>

    @if ($footer)
        <footer class="relative isolate overflow-hidden border-t border-cine-hairline bg-cine-void text-fg">
            <div class="absolute inset-0 -z-10" aria-hidden="true">
                <x-site.image name="footer-texture" sizes="100vw" class="size-full object-cover" />
                <div class="absolute inset-0 scrim-footer"></div>
            </div>
            <div class="container-page flex flex-col gap-12 pt-14 pb-8 lg:pt-16">
                <div class="flex flex-col gap-10 lg:flex-row lg:justify-between lg:gap-16">
                    <div class="flex flex-col gap-5 lg:w-[21.25rem] lg:shrink-0">
                        <x-ui.logo :size="40" class="self-start" />
                        <p class="type-body-sm text-fg-secondary">{{ __('Turning ideas into powerful digital products — web, mobile, SaaS and AI solutions for growing businesses.') }}</p>
                    </div>
                    <div class="grid grid-cols-2 gap-x-8 gap-y-10 sm:grid-cols-3 lg:flex lg:gap-16">
                        @foreach ($footerColumns as $heading => $links)
                            <nav aria-labelledby="error-footer-{{ $loop->index }}" class="flex flex-col gap-3">
                                <h2 id="error-footer-{{ $loop->index }}" class="type-label-md text-fg">{{ $heading }}</h2>
                                <ul class="flex flex-col gap-3 type-body-sm">
                                    @foreach ($links as $label => $url)
                                        <li><a href="{{ $url }}" class="text-fg-secondary transition-colors hover:text-fg">{{ $label }}</a></li>
                                    @endforeach
                                </ul>
                            </nav>
                        @endforeach
                    </div>
                </div>
                <div class="border-t border-cine-hairline-strong pt-6">
                    <p class="type-body-sm text-fg-tertiary">© {{ now()->year }} {{ __('CodeFanz. All rights reserved.') }}</p>
                </div>
            </div>
        </footer>
    @endif
</body>
</html>
