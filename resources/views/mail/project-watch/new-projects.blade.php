@php
    $align = $dir === 'rtl' ? 'right' : 'left';
    $verdictColors = ['apply' => '#15803d', 'maybe' => '#b45309', 'skip' => '#6b7280'];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('New Mostaql projects') }}</title>
</head>
<body dir="{{ $dir }}" style="margin:0;padding:0;background:#f4f5f7;font-family:Tahoma,'Segoe UI',Arial,sans-serif;color:#111827;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;" dir="{{ $dir }}">
                <tr>
                    <td style="padding:0 4px 16px;text-align:{{ $align }};">
                        <p style="margin:0;font-size:13px;color:#6b7280;">{{ config('app.name') }} · {{ __('Mostaql watch') }}</p>
                        <h1 style="margin:4px 0 0;font-size:20px;line-height:1.4;color:#111827;">
                            {{ trans_choice('{1} A new project on Mostaql|[2,*] :count new projects on Mostaql', $projects->count(), ['count' => $projects->count()]) }}
                        </h1>
                        @if ($isTest)
                            <p style="margin:8px 0 0;font-size:13px;color:#b45309;">{{ __('This is a test email from the Mostaql watch settings page.') }}</p>
                        @endif
                    </td>
                </tr>
                @foreach ($projects as $project)
                    <tr>
                        <td style="padding:0 0 16px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #e5e7eb;border-radius:10px;" dir="{{ $dir }}">
                                <tr>
                                    <td style="padding:20px;text-align:{{ $align }};">
                                        <h2 style="margin:0 0 8px;font-size:17px;line-height:1.5;">
                                            <a href="{{ $project->url }}" dir="auto" style="color:#1d4ed8;text-decoration:none;">{{ $project->title }}</a>
                                        </h2>
                                        <p style="margin:0 0 12px;font-size:13px;color:#4b5563;line-height:1.7;">
                                            {{ __('Budget') }}: <strong dir="ltr">{{ $project->budgetLabel() ?? __('Not stated') }}</strong>
                                            @if ($project->duration) · {{ __('Duration') }}: <span dir="auto">{{ $project->duration }}</span>@endif
                                            @if ($project->bids_count !== null) · {{ trans_choice(':count bid|:count bids', $project->bids_count, ['count' => $project->bids_count]) }}@endif
                                            @if ($project->published_at) · {{ $project->published_at->diffForHumans() }}@endif
                                            @if ($project->client_name) · <span dir="auto">{{ $project->client_name }}</span>@endif
                                        </p>
                                        <p style="margin:0 0 12px;font-size:13px;color:#374151;">
                                            {{ __('Keyword score') }}: <strong>{{ $project->keyword_score }}/100</strong>
                                            @if (($project->keyword_matches['matched'] ?? []) !== [])
                                                · <span dir="auto">{{ implode('، ', $project->keyword_matches['matched']) }}</span>
                                            @endif
                                        </p>
                                        @if ($project->skillList() !== [])
                                            <p style="margin:0 0 12px;font-size:12px;color:#6b7280;" dir="auto">{{ implode(' · ', $project->skillList()) }}</p>
                                        @endif
                                        <div dir="auto" style="margin:0 0 14px;padding:12px;background:#f9fafb;border-radius:8px;font-size:14px;line-height:1.8;color:#374151;white-space:pre-line;">{{ \Illuminate\Support\Str::limit($project->bodyText(), 700) }}</div>

                                        @if ($project->ai_verdict)
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px;border:1px solid #e5e7eb;border-radius:8px;" dir="{{ $dir }}">
                                                <tr>
                                                    <td style="padding:12px;text-align:{{ $align }};">
                                                        <p style="margin:0 0 6px;font-size:14px;">
                                                            <strong>{{ __('AI analysis') }}:</strong>
                                                            <span style="display:inline-block;padding:2px 10px;border-radius:999px;background:{{ $verdictColors[$project->ai_verdict->value] }};color:#ffffff;font-size:12px;">{{ $project->ai_verdict->label() }}</span>
                                                            · {{ __('Fit :score/100', ['score' => $project->ai_score]) }}
                                                            @if ($project->ai_suggested_bid) · {{ __('Suggested bid') }}: <strong dir="ltr">${{ number_format($project->ai_suggested_bid) }}</strong>@endif
                                                            @if ($project->ai_estimated_days) · {{ trans_choice(':count day|:count days', $project->ai_estimated_days, ['count' => $project->ai_estimated_days]) }}@endif
                                                        </p>
                                                        @if ($project->ai_summary)
                                                            <p dir="auto" style="margin:0 0 6px;font-size:13px;line-height:1.8;color:#374151;">{{ $project->ai_summary }}</p>
                                                        @endif
                                                        @if (($project->ai_reasons ?? []) !== [])
                                                            <ul dir="auto" style="margin:0 0 6px;padding-inline-start:20px;font-size:13px;line-height:1.7;color:#374151;">
                                                                @foreach ($project->ai_reasons as $reason)<li>{{ $reason }}</li>@endforeach
                                                            </ul>
                                                        @endif
                                                        @if (($project->ai_risks ?? []) !== [])
                                                            <p style="margin:0;font-size:12px;color:#b45309;" dir="auto">{{ __('Risks') }}: {{ implode(' · ', $project->ai_risks) }}</p>
                                                        @endif
                                                    </td>
                                                </tr>
                                            </table>
                                        @endif

                                        @if (filled($project->proposal))
                                            <p style="margin:0 0 6px;font-size:13px;font-weight:bold;">{{ __('Proposal draft (review before sending)') }}</p>
                                            <div dir="{{ $project->proposal_locale === 'en' ? 'ltr' : 'rtl' }}" style="margin:0 0 14px;padding:12px;border:1px dashed #d1d5db;border-radius:8px;font-size:14px;line-height:1.8;white-space:pre-line;text-align:{{ $project->proposal_locale === 'en' ? 'left' : 'right' }};">{{ $project->proposal }}</div>
                                        @endif

                                        <p style="margin:0;font-size:14px;">
                                            <a href="{{ $project->url }}" style="display:inline-block;margin-block-end:6px;padding:8px 14px;background:#1d4ed8;color:#ffffff;border-radius:6px;text-decoration:none;">{{ __('Open on Mostaql') }}</a>
                                            @if ($project->exists)
                                                &nbsp;<a href="{{ route('admin.project-watch.projects.show', $project) }}" style="display:inline-block;padding:8px 14px;border:1px solid #1d4ed8;color:#1d4ed8;border-radius:6px;text-decoration:none;">{{ __('Open in admin') }}</a>
                                            @endif
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endforeach
                <tr>
                    <td style="padding:4px;text-align:{{ $align }};font-size:12px;color:#9ca3af;line-height:1.7;">
                        {{ __('You receive this because your address is listed on Mostaql watch → Settings. Proposals are drafts: nothing is sent to Mostaql automatically.') }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
