<?php

namespace Database\Factories;

use App\Enums\NoteColor;
use App\Models\NoteGroup;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoteGroup>
 */
class NoteGroupFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'color' => NoteColor::Default,
            'position' => 0,
        ];
    }

    public function color(NoteColor $color): static
    {
        return $this->state(['color' => $color]);
    }
}
