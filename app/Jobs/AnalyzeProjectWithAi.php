<?php

namespace App\Jobs;

use App\Actions\ProjectWatch\AnalyzeWatchedProject;
use App\Exceptions\AiUnavailable;
use App\Models\User;
use App\Models\WatchedProject;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * "Analyse with AI" from the project page, in the background: a local model needs minutes and may have to wait its
 * turn. A failure is shown on the project page (ai_error).
 */
class AnalyzeProjectWithAi implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1500;

    public int $uniqueFor = 1800;

    public function __construct(public WatchedProject $project, public User $user, public ?int $modelId = null) {}

    public function uniqueId(): string
    {
        return (string) $this->project->getKey();
    }

    /**
     * Set while the project page should say the AI is still working.
     */
    public static function pendingKey(WatchedProject $project): string
    {
        return 'project_watch.ai_pending.'.$project->getKey();
    }

    public function handle(AnalyzeWatchedProject $analyze): void
    {
        try {
            $analyze->handle($this->project, $this->user, $this->modelId);
        } catch (AiUnavailable) {
            // The action already stored the reason on the project.
        } finally {
            Cache::forget(self::pendingKey($this->project));
        }
    }

    public function failed(): void
    {
        Cache::forget(self::pendingKey($this->project));
    }
}
