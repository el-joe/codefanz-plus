<?php

namespace App\Jobs;

use App\Actions\ProjectWatch\GenerateWatchedProjectProposal;
use App\Models\User;
use App\Models\WatchedProject;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * "Generate draft" from the project page, in the background (see AnalyzeProjectWithAi).
 */
class DraftProjectProposalWithAi implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1500;

    public int $uniqueFor = 1800;

    public function __construct(
        public WatchedProject $project,
        public User $user,
        public string $locale,
        public ?string $facts = null,
        public ?string $price = null,
        public ?int $modelId = null,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->project->getKey();
    }

    public function handle(GenerateWatchedProjectProposal $generate): void
    {
        try {
            $generate->handle($this->project, $this->user, $this->locale, $this->facts, $this->price, $this->modelId);
            $this->project->forceFill(['ai_error' => null])->save();
        } catch (ValidationException $exception) {
            $this->project->forceFill(['ai_error' => mb_substr($exception->getMessage(), 0, 255)])->save();
        } finally {
            Cache::forget(AnalyzeProjectWithAi::pendingKey($this->project));
        }
    }

    public function failed(): void
    {
        Cache::forget(AnalyzeProjectWithAi::pendingKey($this->project));
    }
}
