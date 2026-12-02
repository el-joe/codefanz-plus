{{--
    Cinematic "Our Story" (Figma 115:18971): copy beside the `section-process` still (light platforms receding through
    fog, `-rtl` mirror in Arabic) in a 520×400 frame with a hairline, vignette and card shadow. The v1/v2 floating stat
    cards were removed in the cinematic frame (§2.9); published statistics stay on the homepage stats band.
--}}
<x-site.section :tone="$tone" inner="grid gap-12 lg:grid-cols-[minmax(0,1fr)_32.5rem] lg:items-center lg:gap-20" aria-labelledby="{{ $headingId }}" data-section="about_story">
    <div class="flex flex-col gap-5">
        <x-site.section-heading :id="$headingId" align="start" :number="$number ?? null" :eyebrow="$copy['eyebrow']" :heading="$copy['heading']" :subheading="$copy['subheading']" />
    </div>
    <div data-reveal class="relative aspect-[13/10] overflow-hidden rounded-cine-card border border-cine-hairline bg-cine-night shadow-cine-card">
        <x-site.image name="section-process" sizes="(min-width: 1024px) 520px, 100vw" focal="50% 50%" described class="absolute inset-0 size-full object-cover" />
        <div class="pointer-events-none absolute inset-0 vignette-cine" aria-hidden="true"></div>
    </div>
</x-site.section>
