<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\NoteGroup;
use App\Models\User;

/**
 * Note groups are private like notes: anyone in the admin area keeps their own, and only the owner changes one.
 * The {noteGroup} binding also resolves through the owner's relation, so other people's groups answer 404
 * (even for super admins, whom Gate::before would otherwise let through).
 */
class NoteGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::AdminAccess->value);
    }

    public function view(User $user, NoteGroup $noteGroup): bool
    {
        return $this->owns($user, $noteGroup);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::AdminAccess->value);
    }

    public function update(User $user, NoteGroup $noteGroup): bool
    {
        return $this->owns($user, $noteGroup);
    }

    public function delete(User $user, NoteGroup $noteGroup): bool
    {
        return $this->owns($user, $noteGroup);
    }

    private function owns(User $user, NoteGroup $noteGroup): bool
    {
        return $noteGroup->user_id === $user->id;
    }
}
