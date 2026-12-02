<?php

namespace App\Enums;

/**
 * AI providers the platform can talk to (Admin → AI providers & models). FreeLLMAPI and Ollama speak the OpenAI
 * Chat Completions dialect and reuse its adapter.
 */
enum AiProviderName: string
{
    case FreeLlmApi = 'freellmapi';
    case Ollama = 'ollama';
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';

    public function label(): string
    {
        return match ($this) {
            self::FreeLlmApi => 'FreeLLMAPI',
            self::Ollama => 'Ollama',
            self::OpenAi => 'OpenAI',
            self::Anthropic => 'Anthropic',
        };
    }

    /**
     * Whether calls need a saved API key (Ollama runs locally without one).
     */
    public function requiresApiKey(): bool
    {
        return $this !== self::Ollama;
    }

    /**
     * Whether its models honour strict json_schema structured output out of the box. FreeLLMAPI routes to many
     * upstreams and Ollama models vary, so they get json_object plus the schema in the prompt unless a model says so.
     */
    public function supportsJsonSchemaByDefault(): bool
    {
        return in_array($this, [self::OpenAi, self::Anthropic], true);
    }

    public function isOpenAiCompatible(): bool
    {
        return $this !== self::Anthropic;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $provider): array => [$provider->value => $provider->label()])->all();
    }
}
