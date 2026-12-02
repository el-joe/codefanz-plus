<?php

namespace Database\Factories;

use App\Enums\WatchedProjectStatus;
use App\Models\WatchedProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WatchedProject>
 */
class WatchedProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $id = fake()->unique()->numberBetween(1_000_000, 9_999_999);

        return [
            'source' => 'mostaql',
            'external_id' => $id,
            'url' => 'https://mostaql.com/project/'.$id.'-'.fake()->slug(3),
            'title' => fake()->sentence(6),
            'brief' => fake()->paragraph(),
            'description' => fake()->paragraphs(2, true),
            'client_name' => fake()->firstName().' '.fake()->randomLetter().'.',
            'category' => 'برمجة، تطوير المواقع والتطبيقات',
            'published_at' => now()->subMinutes(fake()->numberBetween(1, 120)),
            'bids_count' => fake()->numberBetween(0, 30),
            'budget_min' => 250,
            'budget_max' => 500,
            'currency' => 'USD',
            'duration' => '10 أيام',
            'skills' => ['Laravel', 'PHP'],
            'status' => WatchedProjectStatus::New,
            'keyword_score' => 0,
        ];
    }

    public function analyzed(string $verdict = 'apply', int $score = 85): static
    {
        return $this->state(fn (): array => [
            'ai_score' => $score,
            'ai_verdict' => $verdict,
            'ai_summary' => 'مشروع مناسب لخبراتنا.',
            'ai_reasons' => ['Laravel'],
            'ai_risks' => [],
            'ai_suggested_bid' => 400,
            'ai_estimated_days' => 10,
            'ai_model' => 'test-model',
            'ai_analyzed_at' => now(),
            'proposal' => 'مرحباً، يسعدني العمل على مشروعك.',
            'proposal_locale' => 'ar',
        ]);
    }
}
