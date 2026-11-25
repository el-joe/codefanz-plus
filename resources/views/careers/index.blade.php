@php($email = app(\App\Services\Settings::class)->get('contact', 'email') ?: 'hello@codefanz.com')

<x-layouts.public
    :title="__('Careers at CodeFanz: open roles and how we work')"
    :description="__('Join a team of engineers and designers who care about craft, clarity and continuous learning.')"
    :alternates="\App\Models\Language::active()->keys()->mapWithKeys(fn ($code) => [$code => route('careers.index', ['locale' => $code])])->all()">
    <x-site.page-hero :eyebrow="__('Careers')" :title="__('Build products people rely on')"
                      :lead="__('Join a team of engineers and designers who care about craft, clarity and continuous learning.')"
                      :crumbs="[__('Careers') => null]" image="careers" />

    @if ($perks)
        @php($icons = ['globe', 'trending-up', 'shield', 'sparkles', 'users', 'heart-pulse', 'graduation-cap', 'layers'])
        <x-site.section tone="surface" inner="flex flex-col gap-10" aria-labelledby="careers-perks" data-section="careers_perks">
            <x-site.section-heading id="careers-perks" align="start" number="01" :eyebrow="$perks['eyebrow'] ?? __('Why CodeFanz')" :heading="$perks['heading']" :subheading="$perks['subheading'] ?? null" />
            <ul data-reveal-stagger class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($perks['items'] as $perk)
                    <li class="flex flex-col gap-2 rounded-cine-card border border-cine-hairline bg-cine-surface p-6">
                        <span class="mb-2 flex size-11 items-center justify-center rounded-lg tile-v2 text-icon-brand" aria-hidden="true"><x-ui.icon :name="$icons[$loop->index % count($icons)]" /></span>
                        <h3 class="type-label-lg text-fg">{{ $perk['title'] }}</h3>
                        @if (filled($perk['text'] ?? null))
                            <p class="type-body-sm text-fg-secondary">{{ $perk['text'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-site.section>
    @endif

    <x-site.section tone="canvas" inner="flex flex-col gap-6" aria-labelledby="open-positions">
        <x-site.section-heading id="open-positions" align="start" :number="$perks ? '02' : '01'" :eyebrow="__('Join us')" :heading="__('Open positions')" />
        @if ($careers->isEmpty())
            <x-ui.empty-state class="rounded-cine-card border border-dashed border-cine-hairline-strong bg-cine-surface" :title="__('No open positions right now')" :description="__('We are always happy to hear from talented people. Send us your CV and we will keep it on file.')" />
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($careers as $career)
                    @include('careers._card', ['career' => $career])
                @endforeach
            </ul>
        @endif
        <p class="type-body-sm text-fg-secondary">
            {{ __('CVs are sent by email so you can attach files.') }}
            <a href="{{ route('contact', ['topic' => 'careers']) }}" class="type-label-md text-fg-brand hover:underline">{{ __('Have a question about working with us? Send us a message.') }}</a>
        </p>
    </x-site.section>

    <x-site.cta-band tone="canvas" :title="__('Don’t see a role that fits?')" :lead="__('Send us your CV and portfolio — we review every application.')"
                     :action="__('Send your CV')" :href="'mailto:'.$email.'?subject='.rawurlencode(__('Open application'))" />

</x-layouts.public>
