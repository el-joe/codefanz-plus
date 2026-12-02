{{-- Figma "Open positions" row: title, department / location / type pills and an "Apply" button; the whole row links to the position. --}}
@php($cardTranslation = $career->exactTranslation(app()->getLocale()))
<li class="group sweep relative flex flex-wrap items-center gap-4 rounded-cine-card border border-cine-hairline bg-cine-surface px-5 py-5 transition duration-240 ease-out hover:-translate-y-1 hover:border-cine-indigo-300/45 hover:bg-cine-surface-2 hover:shadow-[0_0_32px_rgb(90_61_245/0.2)] sm:px-7">
    <div class="flex min-w-0 flex-1 flex-col gap-2">
        <h3 class="type-label-lg text-fg">
            <a href="{{ route('careers.show', ['slug' => $cardTranslation->slug]) }}" class="after:absolute after:inset-0 after:rounded-cine-card group-hover:text-fg-brand focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-line-focus">{{ $cardTranslation->title }}</a>
        </h3>
        <p class="flex flex-wrap gap-1.5">
            @if ($cardTranslation->department)
                <x-ui.badge tone="brand" :dot="false">{{ $cardTranslation->department }}</x-ui.badge>
            @endif
            @if ($cardTranslation->location || $career->is_remote)
                <x-ui.badge :dot="false">{{ collect([$cardTranslation->location, $career->is_remote ? __('Remote') : null])->filter()->implode(' · ') }}</x-ui.badge>
            @endif
            <x-ui.badge :dot="false">{{ $career->employment_type->label() }}</x-ui.badge>
        </p>
        @if ($cardTranslation->summary)
            <p class="type-body-sm text-fg-secondary">{{ $cardTranslation->summary }}</p>
        @endif
    </div>
    <span class="inline-flex items-center gap-2 rounded-cine-control border border-white/16 bg-white/6 px-4 py-2 type-label-md text-fg transition-colors group-hover:border-white/28 group-hover:bg-white/10" aria-hidden="true">
        {{ __('Apply now') }}
        <x-ui.arrow :size="16" class="transition-transform duration-200 group-hover:translate-x-1 rtl:group-hover:-translate-x-1" />
    </span>
</li>
