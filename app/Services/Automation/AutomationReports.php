<?php

namespace App\Services\Automation;

use App\Enums\AiUsageStatus;
use App\Enums\AiVerdict;
use App\Enums\AutomationDirection;
use App\Enums\AutomationReport;
use App\Enums\AutomationRunStatus;
use App\Enums\KillSwitchKey;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Models\AutomationRun;
use App\Models\Lead;
use App\Models\WatchedProject;
use App\Services\Ai\AiBudget;
use App\Services\KillSwitches;
use App\Services\Operations\HealthCheck;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Read-only reports for n8n (GET /webhooks/n8n/{key}/reports/{report}): a digest of the watched Mostaql projects,
 * platform + watcher + AI model health, AI usage and limits, and leads waiting for a follow-up. Every report carries
 * references and admin links; names and emails only when the endpoint allows personal data. No secrets, no prompts.
 */
class AutomationReports
{
    public function __construct(
        private ProjectWatchSettings $watchSettings,
        private HealthCheck $health,
        private KillSwitches $killSwitches,
        private AiBudget $budget,
    ) {}

    /**
     * @param  array<string, mixed>  $options  validated query parameters
     * @return array<string, mixed>
     */
    public function build(AutomationReport $report, array $options, bool $personalData): array
    {
        return [
            'report' => $report->value,
            'generated_at' => now()->toIso8601String(),
            ...match ($report) {
                AutomationReport::ProjectWatchDigest => $this->projectWatchDigest((int) ($options['hours'] ?? 24), (int) ($options['limit'] ?? 5)),
                AutomationReport::PlatformHealth => $this->platformHealth(),
                AutomationReport::AiUsage => $this->aiUsage((int) ($options['days'] ?? 7)),
                AutomationReport::StaleLeads => $this->staleLeads((int) ($options['days'] ?? 3), (int) ($options['limit'] ?? 10), $personalData),
            },
        ];
    }

    /**
     * Query parameters each report accepts.
     *
     * @return array<string, list<string>>
     */
    public function rules(AutomationReport $report): array
    {
        return match ($report) {
            AutomationReport::ProjectWatchDigest => ['hours' => ['nullable', 'integer', 'min:1', 'max:168'], 'limit' => ['nullable', 'integer', 'min:1', 'max:20']],
            AutomationReport::PlatformHealth => [],
            AutomationReport::AiUsage => ['days' => ['nullable', 'integer', 'min:1', 'max:90']],
            AutomationReport::StaleLeads => ['days' => ['nullable', 'integer', 'min:1', 'max:60'], 'limit' => ['nullable', 'integer', 'min:1', 'max:50']],
        };
    }

    /**
     * Projects collected in the last {hours}: counts by AI verdict and status, the best {limit} by AI then keyword
     * score, the "maybe" queue, the most frequent skills and the watcher state.
     *
     * @return array<string, mixed>
     */
    private function projectWatchDigest(int $hours, int $limit): array
    {
        $from = now()->subHours($hours);
        $window = fn (): Builder => WatchedProject::query()->where('created_at', '>=', $from);
        $projects = $window()->get(['id', 'status', 'ai_verdict', 'keyword_score', 'is_excluded', 'ai_analyzed_at', 'notified_at', 'skills', 'budget_max', 'currency']);

        $byVerdict = ['apply' => 0, 'maybe' => 0, 'skip' => 0, 'not_analyzed' => 0];

        foreach ($projects as $project) {
            $byVerdict[$project->ai_verdict?->value ?? 'not_analyzed']++;
        }

        $skills = $projects->flatMap(fn (WatchedProject $project): array => $project->skillList())
            ->countBy(fn (string $skill): string => Str::lower($skill))
            ->sortDesc()
            ->take(10);

        $ranked = fn (): Builder => $window()->where('is_excluded', false)
            ->orderByRaw('ai_score is null')
            ->orderByDesc('ai_score')
            ->orderByDesc('keyword_score')
            ->orderByDesc('id');

        $budgets = $projects->whereNotNull('budget_max')->where('currency', 'USD')->pluck('budget_max');

        return [
            'window' => ['hours' => $hours, 'from' => $from->toIso8601String(), 'to' => now()->toIso8601String()],
            'totals' => [
                'projects' => $projects->count(),
                'analyzed' => $projects->whereNotNull('ai_analyzed_at')->count(),
                'excluded' => $projects->where('is_excluded', true)->count(),
                'notified' => $projects->whereNotNull('notified_at')->count(),
                'avg_budget_usd' => $budgets->isEmpty() ? null : (int) round($budgets->avg()),
            ],
            'by_verdict' => $byVerdict,
            'by_status' => $projects->countBy(fn (WatchedProject $project): string => $project->status->value)->all(),
            'top' => $ranked()->limit($limit)->get()->map(fn (WatchedProject $project): array => $this->projectSummary($project))->values()->all(),
            'maybe' => $ranked()->where('ai_verdict', AiVerdict::Maybe)->limit($limit)->get()->map(fn (WatchedProject $project): array => $this->projectSummary($project))->values()->all(),
            'top_skills' => $skills->all(),
            'watcher' => $this->watcher(),
            'admin_url' => route('admin.project-watch.index'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function projectSummary(WatchedProject $project): array
    {
        return [
            'id' => $project->id,
            'title' => $project->title,
            'url' => $project->url,
            'budget' => $project->budgetLabel(),
            'bids_count' => $project->bids_count,
            'skills' => array_slice($project->skillList(), 0, 8),
            'status' => $project->status->value,
            'keyword_score' => $project->keyword_score,
            'ai_score' => $project->ai_score,
            'ai_verdict' => $project->ai_verdict?->value,
            'ai_summary' => $project->ai_summary !== null ? Str::limit($project->ai_summary, 400) : null,
            'ai_suggested_bid' => $project->ai_suggested_bid,
            'ai_estimated_days' => $project->ai_estimated_days,
            'published_at' => $project->published_at?->toIso8601String(),
            'admin_url' => route('admin.project-watch.projects.show', $project),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function watcher(): array
    {
        $health = $this->watchSettings->health();
        $last = $health['last_heartbeat_at'] !== null ? Carbon::parse($health['last_heartbeat_at']) : null;

        return [
            'alive' => $this->watchSettings->watcherIsAlive(),
            'stale_after_minutes' => (int) config('codefanz.project_watch.watcher_stale_minutes', 10),
            'last_heartbeat_at' => $health['last_heartbeat_at'],
            'minutes_since_heartbeat' => $last !== null ? (int) floor($last->diffInMinutes(now(), true)) : null,
            'last_ingest_at' => $health['last_ingest_at'],
            'status' => $health['status'],
            'version' => $health['version'],
            'mode' => $health['mode'],
            'interval' => $health['interval'],
            'last_error' => $health['last_error'] !== null ? Str::limit((string) $health['last_error'], 300) : null,
            'last_error_at' => $health['last_error_at'],
            'last_cycle' => $health['last_cycle'],
            'paused' => $this->killSwitches->isActive(KillSwitchKey::ProjectWatchIngest),
        ];
    }

    /**
     * The /health checks (database, cache, queue, scheduler, disk), the watcher heartbeat, the AI failover chain
     * (models cooling down) and the outbound delivery backlog.
     *
     * @return array<string, mixed>
     */
    private function platformHealth(): array
    {
        $app = $this->health->run();
        $models = AiModel::query()->ordered()->get();
        $enabled = $models->where('is_enabled', true);
        $available = $enabled->reject(fn (AiModel $model): bool => $model->isCoolingDown());
        $lastHour = AiUsageLog::query()->where('created_at', '>=', now()->subHour());

        return [
            'app' => ['ok' => $app['ok'], 'checks' => $app['checks']],
            'watcher' => $this->watcher(),
            'ai' => [
                'models_enabled' => $enabled->count(),
                'models_available' => $available->count(),
                'all_cooling_down' => $enabled->isNotEmpty() && $available->isEmpty(),
                'next_available_at' => $available->isEmpty() ? $enabled->min('cooldown_until')?->toIso8601String() : null,
                'calls_last_hour' => (clone $lastHour)->count(),
                'failed_last_hour' => (clone $lastHour)->where('status', AiUsageStatus::Failed)->count(),
                'models' => $enabled->map(fn (AiModel $model): array => [
                    'provider' => $model->provider->value,
                    'model' => $model->model,
                    'label' => $model->displayName(),
                    'priority' => $model->priority,
                    'cooling_down' => $model->isCoolingDown(),
                    'cooldown_until' => $model->cooldown_until?->toIso8601String(),
                    'consecutive_failures' => $model->consecutive_failures,
                    'last_error' => $model->last_error !== null ? Str::limit($model->last_error, 200) : null,
                    'last_success_at' => $model->last_success_at?->toIso8601String(),
                ])->values()->all(),
                'paused' => $this->killSwitches->isActive(KillSwitchKey::AiAutomation),
            ],
            'automation' => [
                'pending_deliveries' => AutomationRun::query()->where('direction', AutomationDirection::Outbound)->where('status', AutomationRunStatus::Pending)->count(),
                'failed_deliveries_24h' => AutomationRun::query()->where('direction', AutomationDirection::Outbound)->where('status', AutomationRunStatus::Failed)->where('created_at', '>=', now()->subDay())->count(),
                'paused' => $this->killSwitches->isActive(KillSwitchKey::AutomationWebhooks),
            ],
        ];
    }

    /**
     * AI calls of the last {days}: totals, failure and fallback rates (a success on a later attempt means the
     * failover chain was needed), per provider / model / feature / day, the most frequent errors and the budget.
     *
     * @return array<string, mixed>
     */
    private function aiUsage(int $days): array
    {
        $from = now()->subDays($days);
        $logs = AiUsageLog::query()->where('created_at', '>=', $from)
            ->get(['feature', 'provider', 'model', 'attempt', 'input_tokens', 'output_tokens', 'estimated_cost_minor', 'latency_ms', 'status', 'error', 'created_at']);

        $succeeded = $logs->where('status', AiUsageStatus::Succeeded);
        $fallbacks = $succeeded->where('attempt', '>', 1)->count();
        $limit = $this->budget->limitMinor();
        $spent = $this->budget->spentMinor();

        return [
            'window' => ['days' => $days, 'from' => $from->toIso8601String(), 'to' => now()->toIso8601String()],
            'totals' => [
                ...$this->usageTotals($logs),
                'fallback_successes' => $fallbacks,
                'fallback_rate' => $succeeded->isEmpty() ? 0.0 : round($fallbacks / $succeeded->count() * 100, 1),
            ],
            'by_provider' => $this->usageGroups($logs, fn (AiUsageLog $log): string => (string) $log->provider),
            'by_model' => $this->usageGroups($logs, fn (AiUsageLog $log): string => $log->provider.'/'.$log->model),
            'by_feature' => $this->usageGroups($logs, fn (AiUsageLog $log): string => $log->feature->value),
            'by_day' => $this->usageGroups($logs, fn (AiUsageLog $log): string => $log->created_at->toDateString()),
            'top_errors' => $logs->where('status', AiUsageStatus::Failed)
                ->countBy(fn (AiUsageLog $log): string => Str::limit((string) $log->error, 120))
                ->sortDesc()->take(5)
                ->map(fn (int $count, string $error): array => ['error' => $error, 'count' => $count])->values()->all(),
            'budget' => [
                'currency' => 'USD',
                'monthly_limit_usd' => round($limit / 100, 2),
                'spent_this_month_usd' => round($spent / 100, 4),
                'used_percent' => $limit > 0 ? round($spent / $limit * 100, 1) : null,
                'exceeded' => $this->budget->isExceeded(),
            ],
            'admin_url' => route('admin.ai-governance'),
        ];
    }

    /**
     * @param  Collection<int, AiUsageLog>  $logs
     * @return array<string, int|float>
     */
    private function usageTotals(Collection $logs): array
    {
        $calls = $logs->count();
        $failed = $logs->where('status', AiUsageStatus::Failed)->count();

        return [
            'calls' => $calls,
            'succeeded' => $calls - $failed,
            'failed' => $failed,
            'failure_rate' => $calls === 0 ? 0.0 : round($failed / $calls * 100, 1),
            'input_tokens' => (int) $logs->sum('input_tokens'),
            'output_tokens' => (int) $logs->sum('output_tokens'),
            'cost_usd' => round((float) $logs->sum('estimated_cost_minor') / 100, 4),
            'avg_latency_ms' => $calls === 0 ? 0 : (int) round((float) $logs->avg('latency_ms')),
        ];
    }

    /**
     * @param  Collection<int, AiUsageLog>  $logs
     * @param  callable(AiUsageLog): string  $key
     * @return array<string, array<string, int|float>>
     */
    private function usageGroups(Collection $logs, callable $key): array
    {
        return $logs->groupBy($key)
            ->map(fn (Collection $group): array => $this->usageTotals($group))
            ->sortByDesc('calls')
            ->all();
    }

    /**
     * Open leads with an overdue follow-up date, and open leads without any activity for {days} days.
     *
     * @return array<string, mixed>
     */
    private function staleLeads(int $days, int $limit, bool $personalData): array
    {
        $cutoff = now()->subDays($days);
        $open = fn (): Builder => Lead::query()->open()->with('assignee:id,name')->withMax('activities', 'created_at');
        // Overdue: a follow-up date that has passed. Stale (not also overdue): no activity since the cutoff.
        $overdue = fn (): Builder => $open()->whereNotNull('follow_up_at')->where('follow_up_at', '<=', now());
        $stale = fn (): Builder => $open()
            ->where(fn (Builder $query) => $query->whereNull('follow_up_at')->orWhere('follow_up_at', '>', now()))
            ->where('created_at', '<=', $cutoff)
            ->whereDoesntHave('activities', fn (Builder $query) => $query->where('created_at', '>', $cutoff));

        return [
            'days' => $days,
            'counts' => [
                'overdue_follow_ups' => $overdue()->count(),
                'stale' => $stale()->count(),
                'open' => Lead::query()->open()->count(),
            ],
            'overdue_follow_ups' => $overdue()->orderBy('follow_up_at')->limit($limit)->get()->map(fn (Lead $lead): array => $this->leadSummary($lead, $personalData))->values()->all(),
            'stale' => $stale()->oldest()->limit($limit)->get()->map(fn (Lead $lead): array => $this->leadSummary($lead, $personalData))->values()->all(),
            'admin_url' => route('admin.leads.index'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadSummary(Lead $lead, bool $personalData): array
    {
        $lastActivity = $lead->activities_max_created_at !== null ? Carbon::parse($lead->activities_max_created_at) : null;
        $since = $lastActivity ?? $lead->created_at;

        return array_filter([
            'reference' => $lead->reference,
            'status' => $lead->status->value,
            'priority' => $lead->priority->value,
            'source' => $lead->source->value,
            'budget_range' => $lead->budget_range?->value,
            'preferred_locale' => $lead->preferred_locale,
            'assignee' => $lead->assignee?->name,
            'created_at' => $lead->created_at?->toIso8601String(),
            'last_activity_at' => $lastActivity?->toIso8601String(),
            'days_without_activity' => $since !== null ? (int) floor($since->diffInDays(now(), true)) : null,
            'follow_up_at' => $lead->follow_up_at?->toIso8601String(),
            'admin_url' => route('admin.leads.show', $lead),
            ...($personalData ? ['name' => $lead->name, 'company' => $lead->company] : []),
        ], fn ($value): bool => $value !== null);
    }
}
