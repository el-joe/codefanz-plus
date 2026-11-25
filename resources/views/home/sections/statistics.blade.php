{{--
    Cinematic stats band (§4.7): void + the decorative band-stats still (lazy) under the stats scrim, hairlines top and
    bottom, a start hairline per column. Numbers use the 2-stop light display gradient and count up from 0 when they
    enter the viewport (cinematic.js; the final value is in the HTML and shown as-is without JavaScript or with
    reduced motion). Latin digits in both languages.
--}}
<section class="relative isolate overflow-hidden border-y border-cine-hairline bg-cine-void py-16 lg:py-26" aria-labelledby="{{ $headingId }}" data-section="statistics">
    <div class="absolute inset-0 -z-10" aria-hidden="true">
        <x-site.image name="band-stats" sizes="100vw" class="size-full object-cover" />
        <div class="absolute inset-0 scrim-stats"></div>
    </div>
    <div class="container-page">
        <h2 id="{{ $headingId }}" class="sr-only">{{ $copy['heading'] }}</h2>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-10 {{ [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5'][min(4, max(1, $data->count()))] }}">
            @foreach ($data as $statistic)
                @php
                    $translation = $statistic->exactTranslation(app()->getLocale());
                    $formatted = $statistic->formattedValue();
                    $decimals = str_contains($formatted, '.') ? strlen(substr($formatted, strpos($formatted, '.') + 1)) : 0;
                @endphp
                <div class="flex flex-col-reverse items-start gap-2 border-s border-white/10 ps-5 lg:items-center lg:ps-7 lg:text-center">
                    <dt class="type-stat-label text-fg-secondary">{{ $translation->label }}</dt>
                    <dd class="type-stat"><span dir="ltr" class="text-gradient-cine-light"><span data-count-to="{{ (float) $statistic->value }}" data-count-decimals="{{ $decimals }}">{{ $formatted }}</span>{{ $translation->suffix }}</span></dd>
                </div>
            @endforeach
        </dl>
    </div>
</section>
