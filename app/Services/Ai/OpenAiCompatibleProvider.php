<?php

namespace App\Services\Ai;

use App\Enums\AiProviderName;
use App\Exceptions\AiProviderException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * OpenAI Chat Completions dialect, shared by OpenAI, FreeLLMAPI and Ollama (/v1). Structured output uses
 * response_format json_schema (strict) when the model supports it; otherwise json_object with the schema spelled out
 * in the system prompt, and the answer is decoded (and repaired) the same way.
 *
 * Ollama runs on this server's CPU, so its requests differ: reasoning is off, unknown (nullable) fields need not be
 * written, and only one generation runs at a time.
 */
class OpenAiCompatibleProvider extends HttpAiProvider
{
    /**
     * Model ids from /models that are not chat models (embeddings, audio, images, moderation, legacy completions).
     */
    private const NON_CHAT = '/embed|whisper|tts|dall-e|moderation|davinci|babbage|transcribe|image|realtime|audio|search|rerank/i';

    public function chat(AiRequest $request): AiResponse
    {
        return $this->config->name === AiProviderName::Ollama
            ? $this->whenLocalModelIsFree(fn (): AiResponse => $this->send($request))
            : $this->send($request);
    }

    private function send(AiRequest $request): AiResponse
    {
        $isOllama = $this->config->name === AiProviderName::Ollama;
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

        if ($isOllama) {
            $body['reasoning_effort'] = 'none';
        }

        if ($request->schema !== null) {
            $schema = $isOllama ? $this->withOptionalNullables($request->schema) : $request->schema;
            $body['response_format'] = $this->supportsJsonSchema
                ? ['type' => 'json_schema', 'json_schema' => ['name' => $request->schemaName, 'strict' => true, 'schema' => $schema]]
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

    /**
     * A web request to the local model must answer before the web server gives up on it.
     */
    protected function timeoutSeconds(): int
    {
        return $this->config->name === AiProviderName::Ollama && ! app()->runningInConsole()
            ? min($this->config->timeoutSeconds, (int) config('codefanz.ai.ollama.web_timeout_seconds'))
            : $this->config->timeoutSeconds;
    }

    /**
     * Queued and console work waits its turn; a web request gives up quickly so waiting visitors do not tie up every
     * PHP worker (the gateway then fails over, and the assistant falls back to its questionnaire).
     *
     * @param  Closure(): AiResponse  $send
     */
    private function whenLocalModelIsFree(Closure $send): AiResponse
    {
        $wait = app()->runningInConsole() ? $this->config->timeoutSeconds : (int) config('codefanz.ai.ollama.web_wait_seconds');

        try {
            return Cache::lock('ai.ollama.generating', $this->config->timeoutSeconds + 30)->block($wait, $send);
        } catch (LockTimeoutException $exception) {
            throw new AiProviderException('The local model is busy', previous: $exception);
        }
    }

    /**
     * The same schema with nullable properties left out of "required".
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function withOptionalNullables(array $schema): array
    {
        if (is_array($schema['properties'] ?? null)) {
            $schema['properties'] = array_map(fn (array $property): array => $this->withOptionalNullables($property), $schema['properties']);
            $schema['required'] = array_values(array_filter(
                $schema['required'] ?? [],
                fn (string $name): bool => ! in_array('null', (array) ($schema['properties'][$name]['type'] ?? []), true),
            ));
        }

        return $schema;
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
