<?php

namespace Database\Factories;

use App\Models\Note;
use App\Models\NoteGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'content' => fake()->paragraph(),
            'note_group_id' => null,
            'is_pinned' => false,
            'pinned_at' => null,
        ];
    }

    public function pinned(): static
    {
        return $this->state(['is_pinned' => true, 'pinned_at' => now()]);
    }

    /**
     * Files the note in the given group (which should belong to the note's owner).
     */
    public function inGroup(NoteGroup $group): static
    {
        return $this->state(['user_id' => $group->user_id, 'note_group_id' => $group->id]);
    }
}
