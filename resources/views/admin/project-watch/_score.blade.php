{{-- Score ring: the AI fit score when analysed, else the keyword score. --}}
@php
    $value = $project->ai_score ?? $project->keyword_score;
    $isAi = $project->ai_score !== null;
    $tone = match (true) {
        $project->is_excluded => 'border-line-strong text-fg-tertiary',
        $value >= 75 => 'border-success text-fg-success bg-success-subtle',
        $value >= 50 => 'border-brand text-fg-brand bg-brand-subtle',
        $value >= 20 => 'border-warning text-fg-warning bg-warning-subtle',
        default => 'border-line-strong text-fg-secondary',
    };
@endphp
<span class="flex size-14 shrink-0 flex-col items-center justify-center rounded-full border-2 text-lg leading-none font-semibold {{ $tone }}" title="{{ $isAi ? __('AI fit score') : __('Keyword score') }}">
    <span class="sr-only">{{ $isAi ? __('AI fit score') : __('Keyword score') }}:</span>{{ $value }}
    <span class="mt-0.5 text-[10px] font-semibold uppercase">{{ $isAi ? __('AI') : __('KW') }}</span>
</span>
