<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Models\WatchedProject;

/**
 * Mostaql watch: project_watch.view to read the inbox, project_watch.manage for every change.
 */
class WatchedProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ProjectWatchView->value);
    }

    public function view(User $user, WatchedProject $watchedProject): bool
    {
        return $user->can(Permission::ProjectWatchView->value);
    }

    public function update(User $user, WatchedProject $watchedProject): bool
    {
        return $user->can(Permission::ProjectWatchManage->value);
    }
}
