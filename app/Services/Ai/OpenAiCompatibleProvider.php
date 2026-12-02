<?php

namespace App\Services\Ai;

use App\Enums\AiProviderName;
use App\Exceptions\AiProviderException;

/**
 * OpenAI Chat Completions dialect, shared by OpenAI, FreeLLMAPI and Ollama (/v1). Structured output uses
 * response_format json_schema (strict) when the model supports it; otherwise json_object with the schema spelled out
 * in the system prompt, and the answer is decoded (and repaired) the same way.
 */
class OpenAiCompatibleProvider extends HttpAiProvider
{
    /**
     * Model ids from /models that are not chat models (embeddings, audio, images, moderation, legacy completions).
     */
    private const NON_CHAT = '/embed|whisper|tts|dall-e|moderation|davinci|babbage|transcribe|image|realtime|audio|search|rerank/i';

    public function chat(AiRequest $request): AiResponse
    {
        $system = $request->schema !== null && ! $this->supportsJsonSchema ? $this->systemWithSchema($request) : $request->system;

        $body = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ...array_map(fn (array $message): array => ['role' => $message['role'], 'content' => $message['content']], $request->messages),
            ],
            $this->config->tokenParameter => $request->maxTokens,
        ];

        if ($request->temperature !== null) {
            $body['temperature'] = $request->temperature;
        }

        if ($request->schema !== null) {
            $body['response_format'] = $this->supportsJsonSchema
                ? ['type' => 'json_schema', 'json_schema' => ['name' => $request->schemaName, 'strict' => true, 'schema' => $request->schema]]
                : ['type' => 'json_object'];
        }

        $response = $this->post($this->config->baseUrl.'/chat/completions', $this->headers(), $body);

        $message = $response->json('choices.0.message');

        if (! is_array($message)) {
            throw new AiProviderException('Unexpected response shape');
        }

        if (filled($message['refusal'] ?? null)) {
            throw new AiProviderException('The model refused the request');
        }

        $text = (string) ($message['content'] ?? '');

        return new AiResponse(
            text: $text,
            json: $request->schema !== null ? $this->decodeJson($text) : null,
            inputTokens: (int) $response->json('usage.prompt_tokens', 0),
            outputTokens: (int) $response->json('usage.completion_tokens', 0),
            model: (string) ($response->json('model') ?: $this->model),
            provider: $this->name(),
        );
    }

    public function listModels(): array
    {
        if ($this->config->name === AiProviderName::Ollama) {
            return $this->ollamaModels();
        }

        return collect((array) $this->get($this->config->baseUrl.'/models', $this->headers())->json('data', []))
            ->filter(fn ($model): bool => is_array($model) && is_string($model['id'] ?? null) && preg_match(self::NON_CHAT, $model['id']) !== 1)
            ->map(fn (array $model): array => [
                'id' => mb_substr($model['id'], 0, 100),
                'label' => null,
                'context_window' => is_numeric($model['context_length'] ?? $model['context_window'] ?? null) ? (int) ($model['context_length'] ?? $model['context_window']) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Ollama's native /api/tags (next to /v1) says which models only embed.
     *
     * @return list<array{id: string, label: string|null, context_window: int|null}>
     */
    private function ollamaModels(): array
    {
        $host = (string) preg_replace('#/v1$#', '', $this->config->baseUrl);

        return collect((array) $this->get($host.'/api/tags', $this->headers())->json('models', []))
            ->filter(function ($model): bool {
                if (! is_array($model) || ! is_string($model['name'] ?? null)) {
                    return false;
                }

                $capabilities = (array) ($model['capabilities'] ?? []);
                $family = strtolower((string) ($model['details']['family'] ?? ''));

                if ($capabilities !== []) {
                    return in_array('completion', $capabilities, true) || ! in_array('embedding', $capabilities, true);
                }

                return ! str_contains(strtolower($model['name']), 'embed') && ! str_contains($family, 'bert');
            })
            ->map(fn (array $model): array => [
                'id' => mb_substr($model['name'], 0, 100),
                'label' => null,
                'context_window' => is_numeric($model['details']['context_length'] ?? null) ? (int) $model['details']['context_length'] : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return $this->config->hasApiKey() ? ['Authorization' => 'Bearer '.$this->config->apiKey] : [];
    }
}
