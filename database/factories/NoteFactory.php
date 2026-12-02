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
            'is_pinned' => false,
            'pinned_at' => null,
        ];
    }

    public function pinned(): static
    {
        return $this->state(['is_pinned' => true, 'pinned_at' => now()]);
    }

    /**
     * Files the note in the given groups, in the order given (they should all belong to the first group's owner).
     */
    public function inGroup(NoteGroup $group, NoteGroup ...$moreGroups): static
    {
        return $this->state(['user_id' => $group->user_id])
            ->afterCreating(fn (Note $note) => $note->groups()->attach([$group->id, ...array_map(fn (NoteGroup $other): int => $other->id, $moreGroups)]));
    }
}
