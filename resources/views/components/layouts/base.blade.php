@props(['title' => null, 'entry' => null, 'themeable' => false, 'site' => false])

@php
    $locale = app()->getLocale();
    $direction = \App\Models\Language::active()[$locale]['direction'] ?? 'ltr';
    // The " · CodeFanz" suffix is added only when the title does not name the brand already and stays within the
    // ~60 characters search results show.
    $documentTitle = filled($title)
        ? (str_contains($title, 'CodeFanz') || mb_strlen($title) > 49 ? $title : $title.' · CodeFanz')
        : 'CodeFanz';
@endphp
<!DOCTYPE html>
{{-- The public website is always the dark cinematic theme (docs/DESIGN_CINEMATIC_SCREENS.md); admin/portal keep their toggle. --}}
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ $direction }}"@if ($site) class="dark" data-theme="cinematic"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (\Illuminate\Support\Facades\Vite::cspNonce())
        <meta name="csp-nonce" content="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    @endif
    <title>{{ $documentTitle }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @if ($entry === 'resources/js/admin.js')
        {{-- Lets iPhone add the admin to the Home Screen, where iOS allows web push (Mostaql watch). --}}
        <link rel="manifest" href="{{ asset('admin.webmanifest') }}">
    @endif
    @isset($meta) {{ $meta }} @endisset
    @if ($themeable)
        {{-- Light is the designed default; dark only when the user chose it with the theme toggle (admin, portal). --}}
        <meta name="codefanz-themeable" content="1">
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            try { if (localStorage.getItem('codefanz-theme') === 'dark') document.documentElement.classList.add('dark'); } catch (e) {}
        </script>
    @endif
    @fonts
    @vite(['resources/css/app.css', $entry ?? 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas text-fg"{!! $site ? ' data-site' : '' !!}>
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2">{{ __('Skip to content') }}</a>

    {{ $slot }}

    <div data-toast-region aria-live="polite" class="pointer-events-none fixed bottom-4 end-4 z-50 flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2"></div>
    @if (session('toast'))
        <span hidden data-flash="{{ session('toast') }}"></span>
    @endif

    <dialog data-confirm-dialog class="m-auto w-full max-w-md rounded-2xl bg-surface-raised p-6 text-fg shadow-xl backdrop:bg-ink-950/50">
        <p data-confirm-message class="text-base font-semibold"></p>
        <div class="mt-6 flex justify-end gap-3">
            <form method="dialog"><x-ui.button variant="secondary">{{ __('Cancel') }}</x-ui.button></form>
            <x-ui.button variant="danger" type="button" data-confirm-accept data-default-label="{{ __('Confirm') }}">{{ __('Confirm') }}</x-ui.button>
        </div>
    </dialog>
</body>
</html>
