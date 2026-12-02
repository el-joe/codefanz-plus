{{-- `image` (optional): one of the decorative ComfyUI empty-state illustrations in public/images/admin/dashboard (empty-<image>.avif / .webp). --}}
@props(['title', 'description' => null, 'image' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-2 px-6 py-12 text-center']) }}>
    @if ($image)
        <picture class="mb-2 block size-20 overflow-hidden rounded-full bg-ink-950 ring-1 ring-line">
            <source type="image/avif" srcset="{{ asset('images/admin/dashboard/empty-'.$image.'.avif') }}">
            <img src="{{ asset('images/admin/dashboard/empty-'.$image.'.webp') }}" alt="" width="80" height="80" loading="lazy" decoding="async" class="size-full object-cover">
        </picture>
    @endif
    <p class="text-base font-semibold text-fg">{{ $title }}</p>
    @if ($description)
        <p class="max-w-md text-sm text-fg-secondary">{{ $description }}</p>
    @endif
    {{ $slot }}
</div>
