<?php

namespace App\Jobs;

use App\Actions\ProjectWatch\AnalyzeWatchedProject;
use App\Enums\AiVerdict;
use App\Enums\KillSwitchKey;
use App\Enums\ProjectWatchNotifyMode;
use App\Events\WatchedProjectDiscovered;
use App\Exceptions\AiUnavailable;
use App\Mail\NewWatchedProjects;
use App\Models\WatchedProject;
use App\Services\KillSwitches;
use App\Services\ProjectWatch\FirebasePush;
use App\Services\ProjectWatch\KeywordScorer;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * New Mostaql projects from one watcher delivery: keyword score, AI analysis (when enabled and the keyword score
 * reaches the AI threshold; an unavailable AI only drops the AI section), the notification decision from the mode
 * on the settings page, one email for the whole delivery (or one per project when batching is off), a Firebase push per project and the n8n
 * event "project_watch.new_project" for every project. Safe to retry: analysed and notified projects are skipped.
 */
class ProcessNewWatchedProjects implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 1500;

    /**
     * No further AI analysis starts after this, so a large delivery on a slow local model still sends its emails
     * before the job times out. Skipped projects can be analysed from their page.
     */
    private const AI_TIME_BUDGET_SECONDS = 540;

    /**
     * @param  list<int>  $projectIds
     */
    public function __construct(public array $projectIds) {}

    public function handle(KeywordScorer $scorer, AnalyzeWatchedProject $analyze, ProjectWatchSettings $settings, KillSwitches $killSwitches, FirebasePush $push): void
    {
        /** @var Collection<int, WatchedProject> $projects */
        $projects = WatchedProject::query()->whereIn('id', $this->projectIds)->orderBy('published_at')->orderBy('id')->get();
        $toNotify = new Collection;
        $aiDeadline = now()->addSeconds(self::AI_TIME_BUDGET_SECONDS);

        foreach ($projects as $project) {
            $keywords = $scorer->apply($project);

            if ($settings->aiEnabled() && now()->isBefore($aiDeadline) && $project->ai_analyzed_at === null && ! $project->is_excluded && $keywords['score'] >= $settings->aiThreshold()) {
                try {
                    $analyze->handle($project);
                } catch (AiUnavailable) {
                    // The email still goes out, without the AI section.
                }
            }

            $notify = $this->shouldNotify($project, $keywords['matches'], $settings->notifyMode());

            if ($notify && ! $project->isNotified()) {
                $toNotify->push($project);
            }

            WatchedProjectDiscovered::dispatch($project, $notify);
        }

        $recipients = $settings->recipients();
        $pushReady = $push->isConfigured() && $push->devices() !== [];

        if ($toNotify->isEmpty() || ($recipients === [] && ! $pushReady) || $killSwitches->isActive(KillSwitchKey::ProjectWatchIngest)) {
            return;
        }

        if ($recipients !== []) {
            $groups = $settings->batchEmails() ? [$toNotify] : $toNotify->map(fn (WatchedProject $project): Collection => new Collection([$project]))->all();

            foreach ($groups as $group) {
                Mail::to($recipients)->queue((new NewWatchedProjects($group->values()))->locale($settings->emailLocale()));
            }
        }

        WatchedProject::query()->whereIn('id', $toNotify->pluck('id'))->update(['notified_at' => now()]);

        // After notified_at is saved, so a retry never repeats the email or the push.
        if ($pushReady) {
            $push->notifyProjects($toNotify->toBase());
        }
    }

    public static function shouldNotify(WatchedProject $project, bool $keywordsMatch, ProjectWatchNotifyMode $mode): bool
    {
        return match ($mode) {
            ProjectWatchNotifyMode::All => true,
            ProjectWatchNotifyMode::Keywords => $keywordsMatch,
            // Without an AI verdict (AI off, below threshold or unavailable) fall back to the keyword match.
            ProjectWatchNotifyMode::Ai => $project->ai_verdict !== null
                ? in_array($project->ai_verdict, [AiVerdict::Apply, AiVerdict::Maybe], true)
                : $keywordsMatch,
        };
    }
}
