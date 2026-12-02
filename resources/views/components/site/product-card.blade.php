{{--
    Cinematic "Card/Product" (§4.5): solid surface, radius 24, padding 32; a 236px cover (180 on mobile, radius 16) that
    fades into the surface, then the icon tile, name + tagline (availability badge unless generally available), three key
    features with teal checks and the demo (contact form, topic=demo) / learn-more actions. The cover is the uploaded one
    when `localizedCover.variants` is loaded, otherwise the cinematic product still (SiteImages::productCover). Expects translations loaded.
--}}
@props(['product', 'headingTag' => 'h3'])

@php
    $translation = $product->exactTranslation(app()->getLocale());
    $url = route('products.show', ['slug' => $translation->slug]);
    $cover = $product->relationLoaded('localizedCover') ? $product->coverImage() : null;
    $coverSizes = '(min-width: 1024px) 562px, calc(100vw - 6.5rem)';
@endphp

<li {{ $attributes->merge(['class' => 'group flex flex-col items-start gap-5 rounded-cine-card border border-cine-hairline bg-cine-surface p-6 transition duration-240 ease-out hover:-translate-y-1 hover:border-cine-indigo-300/45 hover:shadow-cine-card-hover sm:p-8']) }}>
    <div class="relative h-45 w-full overflow-hidden rounded-cine-media border border-cine-hairline bg-cine-void lg:h-59">
        @if ($cover)
            <x-media.picture :media="$cover" :sizes="$coverSizes" class="size-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.04] motion-reduce:transition-none" />
        @else
            <x-site.image :name="\App\Services\SiteImages::productCover($product)" :sizes="$coverSizes" class="size-full object-cover transition-transform duration-500 ease-out group-hover:scale-[1.04] motion-reduce:transition-none" />
        @endif
        <div class="absolute inset-x-0 bottom-0 h-1/3 bg-linear-to-t from-cine-surface/80 to-transparent" aria-hidden="true"></div>
    </div>
    <div class="flex w-full items-center gap-4">
        <span class="flex size-14 shrink-0 items-center justify-center rounded-lg tile-v2-product text-fg-on-brand" aria-hidden="true"><x-ui.icon :name="$product->icon ?? 'layers'" :size="28" /></span>
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <{{ $headingTag }} class="flex flex-wrap items-center gap-x-2 gap-y-1 type-h4 text-fg">
                <a href="{{ $url }}" class="hover:text-fg-brand">{{ $translation->name }}</a>
                @if ($product->availability !== \App\Enums\ProductAvailability::Available)
                    <x-ui.badge :tone="$product->availability->tone()">{{ $product->availability->label() }}</x-ui.badge>
                @endif
            </{{ $headingTag }}>
            @if ($translation->tagline)
                <p class="type-body-sm text-fg-secondary">{{ $translation->tagline }}</p>
            @endif
        </div>
    </div>
    @if ($features = array_slice($translation->filledFeatures(), 0, 3))
        <ul class="flex flex-col gap-2.5">
            @foreach ($features as $feature)
                <li class="flex items-start gap-2.5 type-body-md text-fg">
                    <x-ui.check-circle class="mt-[3px]" />
                    {{ $feature['title'] }}
                </li>
            @endforeach
        </ul>
    @endif
    <div class="mt-auto flex flex-wrap items-center gap-3">
        @if ($product->demo_enabled)
            <x-ui.button :href="route('contact', ['topic' => 'demo', 'ref' => $translation->name])">{{ __('Request a demo') }}</x-ui.button>
        @endif
        <x-ui.button :href="$url" variant="ghost" arrow>{{ __('Learn more') }}<span class="sr-only"> — {{ $translation->name }}</span></x-ui.button>
    </div>
</li>
