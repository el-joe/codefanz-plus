@php
    $flagTypes = collect(\App\Enums\GuardrailFlagType::cases())->keyBy('value');
    $matches = (array) ($project->keyword_matches ?? []);
    $details = collect([
        $project->title,
        $project->url,
        __('Budget').': '.($project->budgetLabel() ?? __('Not stated')),
        __('Duration').': '.($project->duration ?? '—'),
        __('Published').': '.($project->published_at?->toDateTimeString() ?? '—'),
        __('Bids').': '.($project->bids_count ?? '—'),
        __('Client').': '.($project->client_name ?? '—'),
        __('Category').': '.($project->category ?? '—'),
        $project->skillList() !== [] ? __('Skills').': '.implode(', ', $project->skillList()) : null,
        filled($project->bodyText()) ? "\n".$project->bodyText() : null,
    ])->filter()->implode("\n");
@endphp

<x-layouts.admin :title="$project->title" :crumb="__('Mostaql watch')">
    @include('admin.project-watch._nav')

    @if ($aiPending)
        <x-ui.alert tone="info" :title="__('The AI is working on this project')" data-ai-pending>{{ __('A local model can take a few minutes, longer if it is busy with another project. Reload the page to see the result.') }}</x-ui.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div class="flex flex-col gap-6">
            <x-ui.card>
                <div class="flex items-start gap-4">
                    @include('admin.project-watch._score', ['project' => $project])
                    <div class="flex min-w-0 flex-1 flex-col gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-ui.badge :tone="$project->status->tone()" data-project-status>{{ $project->status->label() }}</x-ui.badge>
                            @if ($project->ai_verdict)
                                <x-ui.badge :tone="$project->ai_verdict->tone()" :dot="false">{{ __('AI: :verdict', ['verdict' => $project->ai_verdict->label()]) }}</x-ui.badge>
                            @endif
                            @if ($project->notified_at)
                                <x-ui.badge tone="info" :dot="false">{{ __('Emailed :time', ['time' => $project->notified_at->diffForHumans()]) }}</x-ui.badge>
                            @endif
                        </div>
                        <h2 class="text-lg font-semibold text-fg" dir="auto">{{ $project->title }}</h2>
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Budget') }}</dt><dd class="text-fg" dir="ltr">{{ $project->budgetLabel() ?? __('Not stated') }}</dd></div>
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Duration') }}</dt><dd class="text-fg" dir="auto">{{ $project->duration ?? '—' }}</dd></div>
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Published') }}</dt><dd class="text-fg">{{ $project->published_at?->diffForHumans() ?? '—' }}</dd></div>
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Bids') }}</dt><dd class="text-fg">{{ $project->bids_count ?? '—' }}</dd></div>
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Client') }}</dt><dd class="text-fg" dir="auto">{{ $project->client_name ?? '—' }}</dd></div>
                            <div class="flex gap-2"><dt class="text-fg-tertiary">{{ __('Category') }}</dt><dd class="text-fg" dir="auto">{{ $project->category ?? '—' }}</dd></div>
                        </dl>
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ $project->url }}" target="_blank" rel="noopener noreferrer nofollow" class="text-sm font-semibold text-fg-brand hover:underline">{{ __('Open on Mostaql') }}</a>
                            <button type="button" data-copy="{{ $details }}" data-copied-label="{{ __('Copied') }}" data-copy-details class="rounded-md border border-line px-2 py-1 text-xs font-semibold text-fg hover:bg-subtle">{{ __('Copy all details') }}</button>
                        </div>
                    </div>
                </div>
                @if ($project->skillList() !== [])
                    <div class="mt-4 flex flex-wrap gap-1.5">
                        @foreach ($project->skillList() as $skill)
                            <span class="rounded-full border border-line px-2.5 py-0.5 text-xs font-semibold text-fg" dir="auto">{{ $skill }}</span>
                        @endforeach
                    </div>
                @endif
                @if (filled($project->bodyText()))
                    <div class="mt-4 whitespace-pre-line rounded-md bg-subtle p-4 text-sm text-fg-secondary" dir="auto">{{ $project->bodyText() }}</div>
                @endif
                <p class="mt-3 text-xs text-fg-tertiary">{{ __('Collected :time by the Mostaql watcher. Listing text is shown as plain text.', ['time' => $project->created_at?->diffForHumans()]) }}</p>
            </x-ui.card>

            <x-ui.card :title="__('Proposal draft')" id="proposal">
                <x-ui.alert tone="info" class="mb-4">{{ __('Drafts are never submitted automatically. Review, edit and copy the text, then send it on Mostaql yourself.') }}</x-ui.alert>

                @if ($project->proposal_flags)
                    <x-ui.alert tone="warning" :title="__('Check before sending')" class="mb-4">
                        <ul class="list-disc ps-5">
                            @foreach ($project->proposal_flags as $flag)
                                <li>{{ $flagTypes[$flag['type']]?->label() ?? $flag['type'] }}: <span dir="auto">“{{ $flag['excerpt'] }}”</span> — {{ $flagTypes[$flag['type']]?->hint() }}</li>
                            @endforeach
                        </ul>
                    </x-ui.alert>
                @endif

                @if (filled($project->proposal))
                    <div class="mb-2 flex justify-end">
                        <button type="button" data-copy="{{ $project->proposal }}" data-copied-label="{{ __('Copied') }}" class="rounded-md border border-line px-2 py-1 text-xs font-semibold text-fg hover:bg-subtle">{{ __('Copy text') }}</button>
                    </div>
                @endif

                @can('project_watch.manage')
                    <form method="POST" action="{{ route('admin.project-watch.projects.proposal.update', $project) }}" class="flex flex-col gap-2" data-proposal-form>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="proposal_locale" value="{{ $project->proposal_locale ?? 'ar' }}">
                        <label for="proposal-body" class="sr-only">{{ __('Proposal text') }}</label>
                        <textarea id="proposal-body" name="proposal" rows="12" maxlength="10000" dir="{{ ($project->proposal_locale ?? 'ar') === 'ar' ? 'rtl' : 'ltr' }}" placeholder="{{ __('No proposal draft yet. Run the AI analysis or generate one below.') }}" class="rounded-md border border-line-strong bg-surface px-3 py-2 text-sm text-fg">{{ old('proposal', $project->proposal) }}</textarea>
                        @error('proposal')<p class="text-sm text-fg-danger">{{ $message }}</p>@enderror
                        <div><x-ui.button variant="secondary" size="sm">{{ __('Save draft') }}</x-ui.button></div>
                    </form>

                    <form method="POST" action="{{ route('admin.project-watch.projects.proposal.generate', $project) }}" class="mt-6 flex flex-col gap-4 rounded-lg border border-line p-4">
                        @csrf
                        <h3 class="text-sm font-semibold text-fg">{{ filled($project->proposal) ? __('Regenerate with AI') : __('Draft a proposal with AI') }}</h3>
                        @error('ai')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                        @if ($aiReason)
                            <x-ui.alert tone="warning">{{ __('AI is unavailable: :reason', ['reason' => $aiReason->label()]) }}</x-ui.alert>
                        @endif
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.select name="locale" :label="__('Language')" :options="$locales" :value="$project->proposal_locale ?? 'ar'" />
                            <x-ui.input name="price" :label="__('Price or rate to quote')" maxlength="100" :helper="__('Leave empty: the draft will not mention any price.')" />
                        </div>
                        @include('admin._textarea', ['name' => 'facts', 'id' => 'facts', 'label' => __('Facts about our experience'), 'value' => '', 'rows' => 3, 'max' => 2000, 'help' => __('Only these facts may be mentioned. Empty: the skills brief from the settings is used. Unsupported claims are flagged.')])
                        <x-ui.select name="model_id" id="proposal-model" :label="__('AI model')" :options="$modelOptions" value="" />
                        <div><x-ui.button :disabled="$aiReason !== null || $aiPending">{{ __('Generate draft') }}</x-ui.button></div>
                    </form>
                @else
                    <div class="whitespace-pre-line text-sm text-fg" dir="{{ ($project->proposal_locale ?? 'ar') === 'ar' ? 'rtl' : 'ltr' }}">{{ $project->proposal ?? __('No proposal draft yet.') }}</div>
                @endcan
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-6">
            <x-ui.card :title="__('AI analysis')" data-ai-analysis>
                @if ($project->ai_analyzed_at)
                    <div class="flex items-center gap-3">
                        <p class="text-3xl font-semibold text-fg">{{ $project->ai_score }}<span class="text-base text-fg-tertiary"> / 100</span></p>
                        <x-ui.badge :tone="$project->ai_verdict?->tone() ?? 'neutral'">{{ $project->ai_verdict?->label() }}</x-ui.badge>
                    </div>
                    @if ($project->ai_summary)<p class="mt-2 text-sm text-fg-secondary" dir="auto">{{ $project->ai_summary }}</p>@endif
                    @if (($project->ai_reasons ?? []) !== [])
                        <h3 class="mt-3 text-xs font-semibold text-fg-tertiary">{{ __('Reasons') }}</h3>
                        <ul class="mt-1 list-disc ps-5 text-sm text-fg" dir="auto">@foreach ($project->ai_reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                    @endif
                    @if (($project->ai_risks ?? []) !== [])
                        <h3 class="mt-3 text-xs font-semibold text-fg-tertiary">{{ __('Risks') }}</h3>
                        <ul class="mt-1 list-disc ps-5 text-sm text-fg-warning" dir="auto">@foreach ($project->ai_risks as $risk)<li>{{ $risk }}</li>@endforeach</ul>
                    @endif
                    <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                        <div><dt class="text-xs text-fg-tertiary">{{ __('Suggested bid') }}</dt><dd class="font-semibold text-fg" dir="ltr">{{ $project->ai_suggested_bid ? '$'.number_format($project->ai_suggested_bid) : '—' }}</dd></div>
                        <div><dt class="text-xs text-fg-tertiary">{{ __('Estimate') }}</dt><dd class="font-semibold text-fg">{{ $project->ai_estimated_days ? trans_choice(':count day|:count days', $project->ai_estimated_days, ['count' => $project->ai_estimated_days]) : '—' }}</dd></div>
                    </dl>
                    <p class="mt-2 text-xs text-fg-tertiary">{{ $project->ai_model }} · {{ $project->ai_analyzed_at->diffForHumans() }}</p>
                @else
                    <p class="text-sm text-fg-secondary">{{ __('Not analysed by AI yet.') }}</p>
                @endif
                @if ($project->ai_error)
                    <p class="mt-2 text-xs text-fg-warning">{{ __('Last attempt failed: :error', ['error' => $project->ai_error]) }}</p>
                @endif
                @can('project_watch.manage')
                    <form method="POST" action="{{ route('admin.project-watch.projects.analyze', $project) }}" class="mt-3 flex flex-col items-start gap-3">
                        @csrf
                        <x-ui.select name="model_id" id="analysis-model" :label="__('AI model')" :options="$modelOptions" value="" />
                        <x-ui.button variant="secondary" size="sm" :disabled="$aiReason !== null || $aiPending">{{ $project->ai_analyzed_at ? __('Analyse again') : __('Analyse with AI') }}</x-ui.button>
                    </form>
                    @if ($aiReason)<p class="mt-2 text-xs text-fg-warning">{{ $aiReason->label() }}</p>@endif
                @endcan
            </x-ui.card>

            <x-ui.card :title="__('Keyword score: :score / 100', ['score' => $project->keyword_score])">
                <ul class="flex flex-col gap-1 text-sm">
                    <li class="text-fg">{{ __('Matched') }}: <span dir="auto">{{ implode('، ', (array) ($matches['matched'] ?? [])) ?: '—' }}</span></li>
                    @if (($matches['excluded_by'] ?? []) !== [])
                        <li class="text-fg-danger">{{ __('Excluded by') }}: <span dir="auto">{{ implode('، ', $matches['excluded_by']) }}</span></li>
                    @endif
                    @if ($matches['below_budget'] ?? false)
                        <li class="text-fg-warning">{{ __('Budget below your minimum') }}</li>
                    @endif
                </ul>
                <p class="mt-3 text-xs text-fg-tertiary">{{ __('Sum of the weights of your include keywords found in the title, text and skills (max 100). Keywords are edited on the Settings tab.') }}</p>
            </x-ui.card>

            @can('project_watch.manage')
                <x-ui.card :title="__('Status')">
                    <form method="POST" action="{{ route('admin.project-watch.projects.status', $project) }}" class="flex flex-col gap-3">
                        @csrf
                        <x-ui.select name="status" :label="__('Pipeline status')" :options="$statuses" :value="$project->status->value" />
                        <x-ui.button variant="secondary" size="sm">{{ __('Update status') }}</x-ui.button>
                    </form>
                </x-ui.card>

                <x-ui.card :title="__('CRM')">
                    @if ($project->lead)
                        <p class="text-sm text-fg">{{ __('Converted to lead') }} <a href="{{ route('admin.leads.show', $project->lead) }}" class="font-semibold text-fg-brand hover:underline">{{ $project->lead->reference }}</a></p>
                    @elseif ($canConvert)
                        <form method="POST" action="{{ route('admin.project-watch.projects.convert', $project) }}" class="flex flex-col gap-3">
                            @csrf
                            <x-ui.input name="name" :label="__('Client name')" :value="$project->client_name ?? __('Client on Mostaql')" required maxlength="120" />
                            <x-ui.input name="email" type="email" :label="__('Client email')" :value="$placeholderEmail" required dir="ltr" :helper="__('Mostaql does not share client emails. The .invalid placeholder never receives mail; replace it when you have the real address.')" />
                            <x-ui.input name="company" :label="__('Company')" maxlength="160" />
                            <x-ui.select name="preferred_locale" :label="__('Language')" :options="$locales" value="ar" />
                            <x-ui.button size="sm">{{ __('Convert to lead') }}</x-ui.button>
                        </form>
                    @else
                        <p class="text-sm text-fg-secondary">{{ __('Converting to a lead needs the leads.manage permission.') }}</p>
                    @endif
                </x-ui.card>
            @endcan
        </div>
    </div>
</x-layouts.admin>
