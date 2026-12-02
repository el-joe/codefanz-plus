@php
    $tileItems = [
        ['label' => __('Collected today'), 'value' => $tiles['today']],
        ['label' => __('Not opened yet'), 'value' => $tiles['new']],
        ['label' => __('AI says apply (7 days)'), 'value' => $tiles['apply']],
        ['label' => __('Applied this month'), 'value' => $tiles['applied']],
    ];
@endphp

<x-layouts.admin :title="__('Mostaql watch')" :crumb="__('Growth')">
    @include('admin.project-watch._nav')

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($tileItems as $tile)
            <x-ui.card>
                <p class="text-sm text-fg-secondary">{{ $tile['label'] }}</p>
                <p class="mt-3 text-3xl font-semibold text-fg">{{ number_format($tile['value']) }}</p>
            </x-ui.card>
        @endforeach
    </div>

    <x-ui.card>
        <div class="flex flex-wrap items-center gap-3 text-sm" data-watcher-health>
            <x-ui.badge :tone="$alive ? 'success' : 'warning'">{{ $alive ? __('Watcher online') : __('Watcher offline') }}</x-ui.badge>
            <span class="text-fg-secondary">
                {{ __('Last seen: :time', ['time' => $health['last_heartbeat_at'] ? \Illuminate\Support\Carbon::parse($health['last_heartbeat_at'])->diffForHumans() : __('never')]) }}
                · {{ __('Last new project: :time', ['time' => $health['last_ingest_at'] ? \Illuminate\Support\Carbon::parse($health['last_ingest_at'])->diffForHumans() : __('never')]) }}
            </span>
            @if ($health['status'] && $health['status'] !== 'ok')
                <span class="text-fg-warning" dir="auto">{{ $health['last_error'] }}</span>
            @endif
            @can('project_watch.manage')
                <a href="{{ route('admin.project-watch.settings') }}" class="ms-auto font-semibold text-fg-brand hover:underline">{{ __('Watcher & notification settings') }}</a>
            @endcan
        </div>
    </x-ui.card>

    <form method="GET" class="flex flex-wrap items-end gap-3" data-auto-submit>
        <div class="w-56"><x-ui.input name="q" type="search" :label="__('Search')" :value="$filters['q'] ?? null" maxlength="100" /></div>
        <div class="w-44"><x-ui.select name="status" :label="__('Status')" :options="\App\Enums\WatchedProjectStatus::options()" :value="$filters['status'] ?? null" :placeholder="__('All except ignored')" /></div>
        <div class="w-40"><x-ui.select name="verdict" :label="__('AI verdict')" :options="\App\Enums\AiVerdict::options()" :value="$filters['verdict'] ?? null" :placeholder="__('Any')" /></div>
        <div class="w-32"><x-ui.input name="min_score" type="number" min="0" max="100" :label="__('Min. score')" :value="$filters['min_score'] ?? null" /></div>
        <x-ui.button variant="secondary" size="sm">{{ __('Filter') }}</x-ui.button>
    </form>

    <div class="flex flex-col gap-4">
        @forelse ($projects as $project)
            <x-ui.card data-watched-project="{{ $project->id }}">
                <div class="flex items-start gap-4">
                    @include('admin.project-watch._score', ['project' => $project])
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.badge :tone="$project->status->tone()">{{ $project->status->label() }}</x-ui.badge>
                            @if ($project->ai_verdict)
                                <x-ui.badge :tone="$project->ai_verdict->tone()" :dot="false">{{ __('AI: :verdict', ['verdict' => $project->ai_verdict->label()]) }}</x-ui.badge>
                            @endif
                            @if ($project->keyword_score > 0)
                                <x-ui.badge tone="accent" :dot="false">{{ __('Keywords :score', ['score' => $project->keyword_score]) }}</x-ui.badge>
                            @endif
                            @if ($project->is_excluded)
                                <x-ui.badge :dot="false">{{ __('Excluded keyword') }}</x-ui.badge>
                            @endif
                            @if ($project->notified_at)
                                <x-ui.badge tone="info" :dot="false">{{ __('Emailed') }}</x-ui.badge>
                            @endif
                        </div>
                        <a href="{{ route('admin.project-watch.projects.show', $project) }}" class="text-base font-semibold text-fg hover:text-fg-brand" dir="auto">{{ $project->title }}</a>
                        <p class="text-xs text-fg-tertiary">
                            <span dir="ltr">{{ $project->budgetLabel() ?? __('Budget not stated') }}</span>
                            · {{ ($project->published_at ?? $project->created_at)?->diffForHumans() }}
                            @if ($project->bids_count !== null) · {{ trans_choice(':count bid|:count bids', $project->bids_count, ['count' => $project->bids_count]) }} @endif
                            @if ($project->client_name) · <span dir="auto">{{ $project->client_name }}</span> @endif
                        </p>
                        @if ($project->ai_summary)
                            <p class="rounded-md bg-subtle px-3 py-2 text-sm text-fg-secondary" dir="auto">{{ $project->ai_summary }}</p>
                        @elseif ($project->brief)
                            <p class="line-clamp-2 text-sm text-fg-secondary" dir="auto">{{ $project->brief }}</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <a href="{{ route('admin.project-watch.projects.show', $project) }}" class="font-semibold text-fg-brand hover:underline">{{ __('Details & proposal') }}</a>
                            <a href="{{ $project->url }}" target="_blank" rel="noopener noreferrer nofollow" class="font-semibold text-fg-brand hover:underline">{{ __('Open on Mostaql') }}</a>
                        </div>
                    </div>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card>
                <x-ui.empty-state :title="__('No projects yet')" :description="__('Projects appear here as soon as the Mostaql watcher delivers them. Set it up on the Settings tab.')" />
            </x-ui.card>
        @endforelse

        {{ $projects->links() }}
    </div>
</x-layouts.admin>
