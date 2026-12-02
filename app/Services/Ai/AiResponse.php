<?php

namespace App\Services\Ai;

final readonly class AiResponse
{
    /**
     * @param  array<string, mixed>|null  $json  decoded structured output when a schema was requested
     * @param  string  $provider  provider that answered (after failover), e.g. "freellmapi"
     * @param  bool  $cached  served from the response cache without a provider call
     */
    public function __construct(
        public string $text,
        public ?array $json,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
        public string $provider = '',
        public bool $cached = false,
    ) {}

    public function withProvider(string $provider, bool $cached = false): self
    {
        return new self($this->text, $this->json, $this->inputTokens, $this->outputTokens, $this->model, $provider, $cached);
    }

    /**
     * @return array{text: string, json: array<string, mixed>|null, input_tokens: int, output_tokens: int, model: string, provider: string}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'json' => $this->json,
            'input_tokens' => $this->inputTokens,
            'output_tokens' => $this->outputTokens,
            'model' => $this->model,
            'provider' => $this->provider,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            text: (string) ($data['text'] ?? ''),
            json: is_array($data['json'] ?? null) ? $data['json'] : null,
            inputTokens: (int) ($data['input_tokens'] ?? 0),
            outputTokens: (int) ($data['output_tokens'] ?? 0),
            model: (string) ($data['model'] ?? ''),
            provider: (string) ($data['provider'] ?? ''),
        );
    }
}
