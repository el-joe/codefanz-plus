{{--
    Cinematic glass card (§4.5): surface at 62% + 20px blur over the section still, hairline, radius 24, indigo icon tile.
    The whole card is one link; hover = indigo-300 border, raised surface, indigo glow, −4px, one light sweep and the
    arrow nudges 4px toward the reading direction. Expects translations loaded.
--}}
@props(['service', 'headingTag' => 'h3'])

@php($translation = $service->exactTranslation(app()->getLocale()))

<li {{ $attributes->merge(['class' => 'group sweep relative flex flex-col items-start gap-4 rounded-cine-card glass-cine p-6 transition duration-240 ease-out hover:-translate-y-1 hover:border-cine-indigo-300/45 hover:bg-cine-surface-2/80 hover:shadow-[0_0_32px_rgb(90_61_245/0.2)]']) }}>
    <span class="flex size-12 items-center justify-center rounded-lg tile-v2 text-icon-brand" aria-hidden="true"><x-ui.icon :name="$service->icon ?? 'code'" :size="24" /></span>
    <{{ $headingTag }} class="type-h5 text-fg">
        <a href="{{ route('services.show', ['slug' => $translation->slug]) }}" class="after:absolute after:inset-0 after:rounded-cine-card focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-line-focus">{{ $translation->title }}</a>
    </{{ $headingTag }}>
    @if ($translation->summary)
        <p class="type-body-sm text-cine-text-soft">{{ $translation->summary }}</p>
    @endif
    <span class="mt-auto inline-flex items-center gap-1.5 type-label-md text-fg-brand" aria-hidden="true">
        {{ __('Explore service') }}
        <x-ui.arrow :size="16" class="transition-transform duration-200 group-hover:translate-x-1 rtl:group-hover:-translate-x-1" />
    </span>
</li>
