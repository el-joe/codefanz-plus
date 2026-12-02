<?php

namespace App\Actions\ProjectWatch;

use App\Enums\WatchedProjectStatus;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\AuditLogger;

class ChangeWatchedProjectStatus
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(WatchedProject $project, WatchedProjectStatus $status, User $user): WatchedProject
    {
        $before = $project->status;

        if ($before === $status) {
            return $project;
        }

        $project->forceFill(['status' => $status, 'status_changed_by' => $user->getKey()])->save();

        $this->audit->record(operation: 'project_watch.status_changed', auditable: $project, user: $user, before: ['status' => $before->value], after: ['status' => $status->value]);

        return $project;
    }
}
