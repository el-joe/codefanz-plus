<?php

namespace App\Services\Ai;

use App\Enums\AiProviderName;

/**
 * One provider's effective connection settings (saved settings over config defaults). The API key is decrypted
 * here and must never be rendered or logged.
 */
final readonly class AiProviderConfig
{
    public function __construct(
        public AiProviderName $name,
        public bool $enabled,
        public string $baseUrl,
        public ?string $apiKey,
        public int $timeoutSeconds,
        public string $tokenParameter = 'max_tokens',
        public bool $free = false,
    ) {}

    public function hasApiKey(): bool
    {
        return is_string($this->apiKey) && $this->apiKey !== '';
    }

    /**
     * Enabled, with a base URL and, where the provider needs one, a saved key.
     */
    public function isConfigured(): bool
    {
        return $this->enabled && $this->baseUrl !== '' && (! $this->name->requiresApiKey() || $this->hasApiKey());
    }
}
