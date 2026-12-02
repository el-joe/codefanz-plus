<?php

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Enums\AiProviderName;
use App\Models\User;
use App\Services\Settings;

/**
 * Per-provider settings (Admin → AI providers & models): the enabled switch, base URL and timeout live in the settings
 * group "ai_providers"; API keys stay encrypted in the "integrations" group (`<provider>_api_key`). Builds the adapter
 * for a provider + model.
 */
class AiProviders
{
    public const GROUP = 'ai_providers';

    public const KEY_GROUP = 'integrations';

    public function __construct(private Settings $settings) {}

    public function config(AiProviderName $name): AiProviderConfig
    {
        $stored = (array) $this->settings->get(self::GROUP, $name->value, []);
        $defaults = (array) config('codefanz.ai.'.$name->value);
        $key = $this->settings->get(self::KEY_GROUP, $this->keySetting($name));
        $baseUrl = is_string($stored['base_url'] ?? null) && $stored['base_url'] !== '' ? $stored['base_url'] : (string) ($defaults['base_url'] ?? '');
        $timeout = is_numeric($stored['timeout'] ?? null) ? (int) $stored['timeout'] : (int) ($defaults['timeout_seconds'] ?? config('codefanz.ai.timeout_seconds'));

        return new AiProviderConfig(
            name: $name,
            enabled: (bool) ($stored['enabled'] ?? true),
            baseUrl: rtrim($baseUrl, '/'),
            apiKey: is_string($key) && $key !== '' ? $key : null,
            timeoutSeconds: max(1, $timeout),
            tokenParameter: (string) ($defaults['token_parameter'] ?? 'max_tokens'),
            free: (bool) ($defaults['free'] ?? false),
        );
    }

    /**
     * @return array<string, AiProviderConfig>
     */
    public function all(): array
    {
        return collect(AiProviderName::cases())->mapWithKeys(fn (AiProviderName $name): array => [$name->value => $this->config($name)])->all();
    }

    /**
     * The values an admin may change (never the key): what is stored, without defaults.
     *
     * @return array{enabled: bool, base_url: string|null, timeout: int|null}
     */
    public function stored(AiProviderName $name): array
    {
        $stored = (array) $this->settings->get(self::GROUP, $name->value, []);

        return [
            'enabled' => (bool) ($stored['enabled'] ?? true),
            'base_url' => is_string($stored['base_url'] ?? null) ? $stored['base_url'] : null,
            'timeout' => is_numeric($stored['timeout'] ?? null) ? (int) $stored['timeout'] : null,
        ];
    }

    /**
     * @param  array{enabled: bool, base_url: string|null, timeout: int|null}  $values
     */
    public function save(AiProviderName $name, array $values, ?User $user = null): void
    {
        $this->settings->set(self::GROUP, $name->value, [
            'enabled' => $values['enabled'],
            'base_url' => filled($values['base_url']) ? rtrim((string) $values['base_url'], '/') : null,
            'timeout' => $values['timeout'],
        ], user: $user);
    }

    public function saveApiKey(AiProviderName $name, string $key, ?User $user = null): void
    {
        $this->settings->set(self::KEY_GROUP, $this->keySetting($name), $key, encrypted: true, user: $user);
    }

    public function forgetApiKey(AiProviderName $name): void
    {
        $this->settings->forget(self::KEY_GROUP, $this->keySetting($name));
    }

    public function maskedApiKey(AiProviderName $name): ?string
    {
        return $this->settings->masked(self::KEY_GROUP, $this->keySetting($name));
    }

    public function keySetting(AiProviderName $name): string
    {
        return $name->value.'_api_key';
    }

    public function make(AiProviderName $name, string $model, bool $supportsJsonSchema = true, bool $repairJson = true): AiProvider
    {
        $config = $this->config($name);

        return match ($name) {
            AiProviderName::OpenAi => new OpenAiProvider($config, $model, $supportsJsonSchema, $repairJson),
            AiProviderName::Anthropic => new AnthropicProvider($config, $model, $supportsJsonSchema, $repairJson),
            AiProviderName::FreeLlmApi, AiProviderName::Ollama => new OpenAiCompatibleProvider($config, $model, $supportsJsonSchema, $repairJson),
        };
    }
}
