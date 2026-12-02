<?php

namespace Database\Factories;

use App\Enums\AiProviderName;
use App\Models\AiModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiModel>
 */
class AiModelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => AiProviderName::OpenAi,
            'model' => fake()->unique()->bothify('model-##??'),
            'label' => null,
            'is_enabled' => true,
            'priority' => fake()->numberBetween(1, 50),
            'supports_json_schema' => true,
            'consecutive_failures' => 0,
        ];
    }

    public function provider(AiProviderName $provider, string $model): static
    {
        return $this->state([
            'provider' => $provider,
            'model' => $model,
            'supports_json_schema' => $provider->supportsJsonSchemaByDefault(),
        ]);
    }

    public function disabled(): static
    {
        return $this->state(['is_enabled' => false]);
    }

    public function coolingDown(int $seconds = 300): static
    {
        return $this->state(['cooldown_until' => now()->addSeconds($seconds), 'consecutive_failures' => 1, 'last_error' => 'HTTP 429']);
    }
}
