{{ trans_choice('{1} A new project on Mostaql|[2,*] :count new projects on Mostaql', $projects->count(), ['count' => $projects->count()]) }}
@if ($isTest)
{{ __('This is a test email from the Mostaql watch settings page.') }}
@endif
@foreach ($projects as $project)

==== {{ $project->title }}
{{ $project->url }}
{{ __('Budget') }}: {{ $project->budgetLabel() ?? __('Not stated') }}@if ($project->bids_count !== null) · {{ trans_choice(':count bid|:count bids', $project->bids_count, ['count' => $project->bids_count]) }}@endif

{{ __('Keyword score') }}: {{ $project->keyword_score }}/100
@if ($project->ai_verdict)
{{ __('AI analysis') }}: {{ $project->ai_verdict->label() }} · {{ __('Fit :score/100', ['score' => $project->ai_score]) }}@if ($project->ai_suggested_bid) · {{ __('Suggested bid') }}: ${{ $project->ai_suggested_bid }}@endif

{{ $project->ai_summary }}
@endif

{{ \Illuminate\Support\Str::limit($project->bodyText(), 700) }}
@if (filled($project->proposal))

{{ __('Proposal draft (review before sending)') }}:
{{ $project->proposal }}
@endif
@if ($project->exists)
{{ __('Open in admin') }}: {{ route('admin.project-watch.projects.show', $project) }}
@endif
@endforeach
