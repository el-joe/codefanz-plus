<?php

namespace App\Services\Ai;

use App\Exceptions\AiProviderException;

/**
 * Anthropic Messages API adapter (structured output through output_config.format json_schema, or the schema in the
 * system prompt for models flagged without structured-output support).
 */
class AnthropicProvider extends HttpAiProvider
{
    public function chat(AiRequest $request): AiResponse
    {
        $strictSchema = $request->schema !== null && $this->supportsJsonSchema;

        $outputConfig = array_filter([
            'effort' => config('codefanz.ai.anthropic.effort') ?: null,
            'format' => $strictSchema ? ['type' => 'json_schema', 'schema' => $request->schema] : null,
        ]);

        $body = array_filter([
            'model' => $this->model,
            'max_tokens' => $request->maxTokens,
            'system' => $request->schema !== null && ! $strictSchema ? $this->systemWithSchema($request) : $request->system,
            'messages' => array_map(fn (array $message): array => ['role' => $message['role'], 'content' => $message['content']], $request->messages),
            'output_config' => $outputConfig ?: null,
            'temperature' => $request->temperature,
        ], fn ($value): bool => $value !== null);

        $response = $this->post($this->config->baseUrl.'/v1/messages', $this->headers(), $body);

        if ($response->json('stop_reason') === 'refusal') {
            throw new AiProviderException('The model refused the request');
        }

        $text = collect((array) $response->json('content', []))
            ->filter(fn ($block): bool => is_array($block) && ($block['type'] ?? null) === 'text')
            ->pluck('text')
            ->implode('');

        if ($text === '') {
            throw new AiProviderException('Unexpected response shape');
        }

        return new AiResponse(
            text: $text,
            json: $request->schema !== null ? $this->decodeJson($text) : null,
            inputTokens: (int) $response->json('usage.input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            model: (string) ($response->json('model') ?: $this->model),
            provider: $this->name(),
        );
    }

    public function listModels(): array
    {
        return collect((array) $this->get($this->config->baseUrl.'/v1/models?limit=100', $this->headers())->json('data', []))
            ->filter(fn ($model): bool => is_array($model) && is_string($model['id'] ?? null))
            ->map(fn (array $model): array => [
                'id' => mb_substr($model['id'], 0, 100),
                'label' => is_string($model['display_name'] ?? null) ? mb_substr($model['display_name'], 0, 100) : null,
                'context_window' => null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'x-api-key' => (string) $this->config->apiKey,
            'anthropic-version' => (string) config('codefanz.ai.anthropic.version'),
        ];
    }
}
