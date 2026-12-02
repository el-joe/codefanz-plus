<x-site.section :tone="$tone" aria-labelledby="{{ $headingId }}" data-section="about_mission">
    <x-site.section-heading :id="$headingId" align="start" :number="$number ?? null" :eyebrow="$copy['eyebrow']" :heading="$copy['heading']" :subheading="$copy['subheading']" />
</x-site.section>
