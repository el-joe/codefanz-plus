{{-- Generic CMS page on the cinematic inner template: title-card hero (its breadcrumb JSON-LD included), then the body. --}}
<x-layouts.public
    :title="$translation->seo_title ?: $translation->title"
    :description="$translation->seo_description ?: (\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($body)), 155) ?: $translation->title)"
    :seoable="$translation->page"
    :alternates="$alternates->mapWithKeys(fn ($alt) => [$alt->locale => route('pages.show', ['locale' => $alt->locale, 'slug' => $alt->slug])])->all()">
    <x-site.page-hero :title="$translation->title" :crumbs="[$translation->title => null]" size="sm" />

    <x-site.section tone="canvas" inner="">
        <article class="flex max-w-3xl flex-col gap-4 type-body-md text-cine-text-soft lg:type-body-lg [&_a]:text-fg-brand [&_a]:underline [&_h2]:mt-6 [&_h2]:type-h4 [&_h2]:text-fg [&_h3]:type-h5 [&_h3]:text-fg [&_ol]:list-decimal [&_ol]:ps-6 [&_strong]:text-fg [&_ul]:list-disc [&_ul]:ps-6">
            {!! app(\App\Services\BodyImages::class)->responsive($body) !!}
        </article>
    </x-site.section>
</x-layouts.public>
