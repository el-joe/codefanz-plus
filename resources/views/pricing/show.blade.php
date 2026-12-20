{{--
    Typical prices: "starting from" figures per kind of project, in EGP and USD, plus what every project includes.
    Edit the figures here. Every number is a starting point; the binding price is the one in the written proposal.
--}}
@php
    $packages = [
        [
            'service' => 'web-development',
            'title' => __('Business website'),
            'summary' => __('A fast company website or landing page that turns visitors into enquiries.'),
            'egp' => '25,000', 'usd' => '700', 'weeks' => __('2–4 weeks'),
            'includes' => [__('Up to 8 pages in Arabic and English'), __('Works on phones, tablets and desktops'), __('Contact form, WhatsApp button and Google Maps'), __('Search engine basics and Google Analytics'), __('A dashboard to edit your content')],
        ],
        [
            'service' => 'ecommerce-development',
            'title' => __('Online store'),
            'summary' => __('Sell online with local payment methods, delivery zones and an orders dashboard.'),
            'egp' => '60,000', 'usd' => '1,800', 'weeks' => __('4–8 weeks'),
            'includes' => [__('Product catalogue, cart and checkout'), __('Paymob, Fawry, cards and cash on delivery'), __('Orders, stock and customers dashboard'), __('Shipping zones and coupons'), __('Arabic and English storefront')],
            'popular' => true,
        ],
        [
            'service' => 'mobile-app-development',
            'title' => __('Mobile app'),
            'summary' => __('One Flutter app for iOS and Android, with its own backend and admin dashboard.'),
            'egp' => '120,000', 'usd' => '3,500', 'weeks' => __('8–12 weeks'),
            'includes' => [__('iOS and Android from one codebase'), __('Backend API and admin dashboard'), __('Push notifications and payments'), __('Publishing on the App Store and Google Play'), __('Arabic and English, right to left')],
        ],
        [
            'service' => 'saas-development',
            'title' => __('Web platform or SaaS'),
            'summary' => __('Custom systems: portals, marketplaces, ERP modules and subscription products.'),
            'egp' => '150,000', 'usd' => '4,500', 'weeks' => __('8–14 weeks'),
            'includes' => [__('Your workflows, roles and permissions'), __('Subscriptions, invoices and online payments'), __('Reports and exports'), __('APIs and integrations with your tools'), __('Automated tests and a written handover')],
        ],
    ];
    $promises = [
        ['shield', __('3 months of free bug fixes'), __('Anything that doesn’t work as agreed in the first three months after launch is fixed at no cost.')],
        ['code', __('You own the code'), __('Source code, designs and accounts are handed over to you once the project is paid.')],
        ['credit-card', __('Payment by milestones'), __('Usually 30% to start, 40% at the halfway demo and 30% at launch — never everything up front.')],
        ['file-text', __('A fixed price in writing'), __('After a short call you get a written scope, timeline and price before any work starts.')],
    ];
    $alternates = \App\Models\Language::active()->keys()->mapWithKeys(fn ($code) => [$code => route('pricing', ['locale' => $code])])->all();
    $whatsapp = app(\App\Services\Settings::class)->get('contact', 'whatsapp');
@endphp

<x-layouts.public
    :title="__('Software development prices in Egypt and the Gulf')"
    :description="__('Typical starting prices for websites, online stores, mobile apps and SaaS platforms, in EGP and USD, with timelines, a 3-month warranty and milestone payments.')"
    :alternates="$alternates">
    <x-site.page-hero :eyebrow="__('Pricing')" :title="__('Clear prices before you start')"
                      :lead="__('Typical starting prices for the projects we build most. Your exact price depends on the scope, and you get it in writing, free, before any commitment.')"
                      :crumbs="[__('Pricing') => null]" size="sm" />

    <x-site.section tone="canvas" aria-labelledby="pricing-packages">
        <h2 id="pricing-packages" class="sr-only">{{ __('Typical prices') }}</h2>
        <ul data-reveal-stagger class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($packages as $package)
                <li @class([
                    'relative flex flex-col gap-5 rounded-cine-card border bg-cine-night p-6 shadow-cine-card',
                    'border-cine-indigo-300/60 shadow-[0_0_32px_rgb(90_61_245/0.25)]' => $package['popular'] ?? false,
                    'border-cine-hairline' => ! ($package['popular'] ?? false),
                ])>
                    @if ($package['popular'] ?? false)
                        <x-ui.badge tone="brand" class="absolute -top-3 start-6">{{ __('Most requested') }}</x-ui.badge>
                    @endif
                    <div class="flex flex-col gap-2">
                        <h3 class="type-h5 text-fg">{{ $package['title'] }}</h3>
                        <p class="type-body-sm text-fg-secondary">{{ $package['summary'] }}</p>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="type-label-sm text-fg-tertiary">{{ __('Starting from') }}</span>
                        <p class="type-h4 text-fg" dir="ltr"><span class="sr-only">{{ __('Egyptian pounds') }}</span>EGP {{ $package['egp'] }}</p>
                        <p class="type-body-sm text-fg-secondary">{{ __('or :price for clients outside Egypt', ['price' => '$'.$package['usd']]) }}</p>
                        <p class="type-body-sm text-cine-teal">{{ __('Typical timeline: :weeks', ['weeks' => $package['weeks']]) }}</p>
                    </div>
                    <ul class="flex flex-1 flex-col gap-2.5 border-t border-cine-hairline pt-5 type-body-sm text-fg">
                        @foreach ($package['includes'] as $line)
                            <li class="flex items-start gap-2.5">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mt-0.5 shrink-0 text-cine-teal"><path d="m5 12 5 5L20 7"/></svg>
                                <span>{{ $line }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <x-ui.button :href="route('quote', ['service' => $package['service'], 'ref' => $package['title']])" :variant="($package['popular'] ?? false) ? 'primary' : 'secondary'" class="w-full" arrow>{{ __('Get a fixed quote') }}</x-ui.button>
                </li>
            @endforeach
        </ul>

        <div class="mt-8 flex flex-col gap-4 rounded-cine-card border border-cine-hairline bg-cine-surface/60 p-6 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-col gap-1">
                <h3 class="type-label-lg text-fg">{{ __('Maintenance and support plans') }}</h3>
                <p class="type-body-sm text-fg-secondary">{{ __('Security updates, backups, monitoring, bug fixes and a few hours of changes every month — from EGP 4,000 (or $120) a month.') }}</p>
            </div>
            <x-ui.button :href="route('quote', ['service' => 'maintenance-support', 'ref' => __('Maintenance and support plans')])" variant="secondary" class="shrink-0" arrow>{{ __('Ask about a plan') }}</x-ui.button>
        </div>
    </x-site.section>

    <x-site.section tone="surface" aria-labelledby="pricing-promises">
        <x-site.section-heading id="pricing-promises" align="start" :eyebrow="__('Included in every project')" :heading="__('No surprises after you sign')" />
        <ul class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($promises as [$icon, $title, $text])
                <li class="flex flex-col gap-3 rounded-cine-card border border-cine-hairline bg-cine-surface p-5">
                    <span class="flex size-11 items-center justify-center rounded-lg tile-v2 text-icon-brand" aria-hidden="true"><x-ui.icon :name="$icon" :size="22" /></span>
                    <h3 class="type-label-lg text-fg">{{ $title }}</h3>
                    <p class="type-body-sm text-fg-secondary">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
        <p class="mt-8 type-body-sm text-fg-secondary">{{ __('Prices are starting points for a typical scope and exclude third-party costs such as hosting, domains, app store accounts and payment gateway fees. The binding price is the one in your written proposal.') }}</p>
    </x-site.section>

    <x-site.cta-band :title="__('Want an exact price for your idea?')" :lead="__('Tell us what you need in two minutes and get a free, written estimate within one business day.')" :action="__('Get a fixed quote')" :href="route('quote')" />
</x-layouts.public>
