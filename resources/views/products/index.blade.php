@php
    $locale = app()->getLocale();
    $reasons = [
        ['trending-up', __('Launch faster'), __('Start from a working core instead of a blank page.')],
        ['palette', __('Customized to you'), __('Workflows, branding and integrations.')],
        ['shield', __('Supported & updated'), __('Maintained by the team that builds it.')],
    ];
@endphp

<x-layouts.public
    :title="__('Software we build and run')"
    :description="__('SaaS products built by CodeFanz on the same foundations as our client work.')"
    :alternates="\App\Models\Language::active()->keys()->mapWithKeys(fn ($code) => [$code => route('products.index', ['locale' => $code])])->all()">
    <x-site.page-hero :eyebrow="__('Software products')" :title="__('Software we build and run')"
                      :lead="__('SaaS products built by CodeFanz on the same foundations as our client work.')"
                      :crumbs="[__('Products') => null]" size="sm" />

    <x-site.section tone="canvas" inner="" aria-label="{{ __('Products') }}">
        @if ($products->isEmpty())
            <x-ui.empty-state :title="__('Our products are being updated')" :description="__('Please check back soon or contact us to discuss your project.')" />
        @else
            <ul data-reveal-stagger class="grid grid-cols-1 gap-6 md:grid-cols-2">
                @foreach ($products as $product)
                    <x-site.product-card :product="$product" heading-tag="h2" />
                @endforeach
            </ul>
        @endif
    </x-site.section>

    <x-site.section tone="surface" aria-labelledby="why-product">
        <x-site.section-heading id="why-product" align="start" number="01" :eyebrow="__('Why a product')" :heading="__('Faster than custom, more flexible than off-the-shelf')" />
        <ul data-reveal-stagger class="grid grid-cols-1 gap-6 sm:grid-cols-3">
            @foreach ($reasons as [$icon, $title, $text])
                <li class="flex flex-col items-start gap-3 rounded-cine-card border border-cine-hairline bg-cine-surface p-6">
                    <span class="flex size-12 items-center justify-center rounded-lg tile-v2 text-icon-brand" aria-hidden="true"><x-ui.icon :name="$icon" :size="22" /></span>
                    <h3 class="type-h5 text-fg">{{ $title }}</h3>
                    <p class="type-body-sm text-fg-secondary">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </x-site.section>

    <x-site.cta-band :title="__('Not sure which product fits?')" :lead="__('Talk to our team — we’ll recommend a product or a custom build.')" :action="__('Contact sales')" />
</x-layouts.public>
