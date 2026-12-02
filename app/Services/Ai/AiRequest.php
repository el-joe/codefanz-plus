<?php

namespace App\Services\Ai;

/**
 * A provider-neutral chat request. Untrusted content (visitor messages, scraped text) belongs in $messages,
 * never in $system.
 */
final readonly class AiRequest
{
    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages
     * @param  array<string, mixed>|null  $schema  JSON schema for structured output (strict: every property required)
     * @param  float|null  $temperature  null = the provider's default
     */
    public function __construct(
        public string $system,
        public array $messages,
        public ?array $schema = null,
        public string $schemaName = 'response',
        public int $maxTokens = 2000,
        public ?float $temperature = null,
    ) {}

    public function withMaxTokens(int $maxTokens): self
    {
        return new self($this->system, $this->messages, $this->schema, $this->schemaName, max(1, $maxTokens), $this->temperature);
    }

    public function withTemperature(?float $temperature): self
    {
        return new self($this->system, $this->messages, $this->schema, $this->schemaName, $this->maxTokens, $temperature);
    }
}
