<?php

namespace App\Services\Ai;

use App\Enums\AiFeature;
use App\Models\User;
use App\Services\Settings;

/**
 * Smart-usage settings (Admin → AI providers & models), stored in the settings group "ai_routing": per feature an
 * on/off switch, a preferred model tried first, a temperature and an output-token limit; globally the response cache
 * and JSON repair. Blank values fall back to the caller's request and config defaults.
 */
class AiRoutingSettings
{
    public const GROUP = 'ai_routing';

    public function __construct(private Settings $settings) {}

    /**
     * @return array{enabled: bool, preferred_model_id: int|null, temperature: float|null, max_tokens: int|null}
     */
    public function feature(AiFeature $feature): array
    {
        $stored = (array) $this->settings->get(self::GROUP, 'feature.'.$feature->value, []);

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'preferred_model_id' => is_numeric($stored['preferred_model_id'] ?? null) ? (int) $stored['preferred_model_id'] : null,
            'temperature' => is_numeric($stored['temperature'] ?? null) ? (float) $stored['temperature'] : null,
            'max_tokens' => is_numeric($stored['max_tokens'] ?? null) ? (int) $stored['max_tokens'] : null,
        ];
    }

    /**
     * @param  array{enabled: bool, preferred_model_id: int|null, temperature: float|null, max_tokens: int|null}  $values
     */
    public function saveFeature(AiFeature $feature, array $values, ?User $user = null): void
    {
        $this->settings->set(self::GROUP, 'feature.'.$feature->value, $values, user: $user);
    }

    public function isEnabled(AiFeature $feature): bool
    {
        return $this->feature($feature)['enabled'];
    }

    /**
     * Minutes identical low-temperature requests are answered from cache; 0 turns the cache off.
     */
    public function cacheMinutes(): int
    {
        $value = $this->settings->get(self::GROUP, 'cache_minutes');

        return max(0, is_numeric($value) ? (int) $value : (int) config('codefanz.ai.cache_minutes'));
    }

    public function jsonRepair(): bool
    {
        $value = $this->settings->get(self::GROUP, 'json_repair');

        return is_bool($value) ? $value : (bool) config('codefanz.ai.json_repair');
    }

    /**
     * @return array{cache_minutes: int, json_repair: bool}
     */
    public function global(): array
    {
        return ['cache_minutes' => $this->cacheMinutes(), 'json_repair' => $this->jsonRepair()];
    }

    /**
     * @param  array{cache_minutes: int, json_repair: bool}  $values
     */
    public function saveGlobal(array $values, ?User $user = null): void
    {
        $this->settings->set(self::GROUP, 'cache_minutes', $values['cache_minutes'], user: $user);
        $this->settings->set(self::GROUP, 'json_repair', $values['json_repair'], user: $user);
    }

    /**
     * The feature's temperature and output limit applied over what the caller asked for.
     */
    public function apply(AiFeature $feature, AiRequest $request): AiRequest
    {
        $settings = $this->feature($feature);

        if ($settings['temperature'] !== null) {
            $request = $request->withTemperature($settings['temperature']);
        }

        if ($settings['max_tokens'] !== null) {
            $request = $request->withMaxTokens($settings['max_tokens']);
        }

        return $request;
    }
}
