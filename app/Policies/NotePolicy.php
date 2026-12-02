<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Note;
use App\Models\User;

/**
 * Notes are private: anyone in the admin area keeps their own, and only the owner reads or changes a note.
 * Controllers also resolve notes through the owner's relation, so other people's notes answer 404
 * (even for super admins, whom Gate::before would otherwise let through).
 */
class NotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::AdminAccess->value);
    }

    public function view(User $user, Note $note): bool
    {
        return $this->owns($user, $note);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::AdminAccess->value);
    }

    public function update(User $user, Note $note): bool
    {
        return $this->owns($user, $note);
    }

    public function delete(User $user, Note $note): bool
    {
        return $this->owns($user, $note);
    }

    public function restore(User $user, Note $note): bool
    {
        return $this->owns($user, $note);
    }

    private function owns(User $user, Note $note): bool
    {
        return $note->user_id === $user->id;
    }
}
