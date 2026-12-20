{{--
    Floating contact launcher, fixed at the bottom-end corner (bottom-left in Arabic), below the cookie banner (z-40)
    and the toast region (z-50), hidden while the cookie banner is open and when printing. WhatsApp (with a prefilled
    greeting) when Settings → Contact has a number, otherwise the project planner. Plain links, no third-party widget.
--}}
@php
    $whatsapp = app(\App\Services\Settings::class)->get('contact', 'whatsapp');
    $whatsappHref = is_string($whatsapp) && $whatsapp !== ''
        ? \App\Services\ContactChannels::whatsappUrl($whatsapp).'?text='.rawurlencode(__('Hello CodeFanz, I would like to discuss a project.'))
        : null;
    $label = $whatsappHref ? __('Chat with us on WhatsApp') : __('Plan your project');
@endphp
<a href="{{ $whatsappHref ?? route('assistant') }}" data-assistant-launcher aria-label="{{ $label }}"
   @if ($whatsappHref) target="_blank" rel="noopener" data-contact-click="whatsapp" @endif
   @class([
       'group fixed end-4 bottom-4 z-30 flex size-14 items-center justify-center rounded-full ring-1 ring-white/16 transition hover:-translate-y-0.5 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-line-focus sm:end-6 sm:bottom-6 print:hidden',
       'bg-[#25d366] text-white shadow-[0_8px_24px_rgb(37_211_102/0.35)] hover:bg-[#1ebe5b]' => $whatsappHref,
       'bg-brand text-fg-on-brand shadow-cine-glow hover:bg-brand-hover hover:shadow-cine-glow-hover' => ! $whatsappHref,
   ])>
    <span @class(['absolute inset-0 rounded-full motion-safe:animate-[launcher-pulse_1.8s_ease-out_1s_2]', 'bg-[#25d366]' => $whatsappHref, 'bg-brand' => ! $whatsappHref]) aria-hidden="true"></span>
    @if ($whatsappHref)
        <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="relative"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.62-.92-2.22-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35ZM12.05 21.5h-.01a9.43 9.43 0 0 1-4.8-1.32l-.35-.2-3.57.93.95-3.48-.22-.36A9.4 9.4 0 0 1 2.6 12.04c0-5.2 4.24-9.44 9.46-9.44 2.52 0 4.9.99 6.68 2.77a9.38 9.38 0 0 1 2.76 6.68c0 5.21-4.24 9.45-9.45 9.45Zm8.04-17.49A11.3 11.3 0 0 0 12.05.7C5.79.7.7 5.78.7 12.04c0 2 .52 3.95 1.52 5.67L.6 23.6l6.04-1.58a11.33 11.33 0 0 0 5.41 1.38h.01c6.26 0 11.35-5.09 11.35-11.35 0-3.03-1.18-5.88-3.32-8.03Z"/></svg>
    @else
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="relative"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3v2h6V3M9 11l1.5 1.5L13 10M9 16h6"/></svg>
    @endif
    <span class="pointer-events-none absolute end-full top-1/2 me-3 -translate-y-1/2 whitespace-nowrap rounded-cine-control border border-cine-hairline-strong bg-cine-surface-2/95 px-3 py-1.5 type-label-sm text-fg opacity-0 shadow-cine-card backdrop-blur-[12px] transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 max-sm:hidden" aria-hidden="true">{{ $label }}</span>
</a>
