{{--
    Cinematic CTA band (§4.7): 1280 wide, radius 28 (24 on mobile), the decorative band-cta still (horizon at 50% 80%,
    lazy) under the CTA scrim (start side, mirrored in RTL; top-down on mobile), hairline and indigo band glow. Title,
    lead in text-soft, the primary action and, when a WhatsApp number is configured, a glass "Chat on WhatsApp" button.
    Defaults to the Request a Quote form.
--}}
@props(['title' => null, 'lead' => null, 'action' => null, 'href' => null, 'tone' => 'canvas'])

@php
    $whatsapp = app(\App\Services\Settings::class)->get('contact', 'whatsapp');
@endphp

<x-site.section :tone="$tone" inner="" {{ $attributes }}>
    <div data-reveal class="relative isolate flex flex-col gap-8 overflow-hidden rounded-cine-card border border-white/10 bg-cine-void px-6 py-12 shadow-cine-band sm:p-12 lg:flex-row lg:items-center lg:justify-between lg:rounded-cine-band lg:px-16 lg:py-26">
        <div class="absolute inset-0 -z-10" aria-hidden="true">
            <x-site.image name="band-cta" sizes="(min-width: 80rem) 1280px, 100vw" class="size-full object-cover" />
            <div class="absolute inset-0 scrim-cta"></div>
        </div>
        <div class="flex min-w-0 flex-1 flex-col gap-4 lg:max-w-[38rem]">
            <h2 class="type-cine-h2-mobile text-balance text-fg lg:type-cine-h2">{{ $title ?? __('Have an idea? Let’s build it together.') }}</h2>
            <p class="type-body-lg text-cine-text-soft lg:type-lead">{{ $lead ?? __('Get a free preliminary estimate within 48 hours. No payment required.') }}</p>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row lg:shrink-0">
            <x-ui.button :href="$href ?? route('quote')" size="lg" arrow>{{ $action ?? __('Start Your Project') }}</x-ui.button>
            @if ($whatsapp)
                <x-ui.button :href="\App\Services\ContactChannels::whatsappUrl($whatsapp)" variant="secondary" size="lg" target="_blank" rel="noopener noreferrer">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0"><path d="m4 20 1.3-4A8.5 8.5 0 1 1 8.1 19z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 .8A3.5 3.5 0 0 1 10.7 11.5l.8-1-1-2z"/></svg>
                    {{ __('Chat on WhatsApp') }}
                </x-ui.button>
            @endif
        </div>
    </div>
</x-site.section>
