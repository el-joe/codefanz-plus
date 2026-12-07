<?php

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Shared HTTP plumbing for provider adapters: per-provider base URL, key and timeout, and retries with exponential
 * backoff on 5xx and connection errors only. Rate limits (429) and timeouts are not retried on the same model:
 * AiGateway cools the model down and fails over to the next one.
 */
abstract class HttpAiProvider implements AiProvider
{
    public function __construct(
        protected AiProviderConfig $config,
        protected string $model,
        protected bool $supportsJsonSchema = true,
        protected bool $repairJson = true,
    ) {}

    public function name(): string
    {
        return $this->config->name->value;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return $this->config->isConfigured() && $this->model !== '';
    }

    /**
     * Models the provider offers for chat (embedding-only models are left out).
     *
     * @return list<array{id: string, label: string|null, context_window: int|null}>
     *
     * @throws AiProviderException
     */
    abstract public function listModels(): array;

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     */
    protected function post(string $url, array $headers, array $body): Response
    {
        try {
            return $this->client($headers)->post($url, $body)->throw();
        } catch (RequestException $exception) {
            throw AiProviderException::fromResponse($exception->response, $exception);
        } catch (ConnectionException $exception) {
            throw AiProviderException::connectionFailed($exception);
        }
    }

    /**
     * A single GET without retries (model lists, connection tests).
     *
     * @param  array<string, string>  $headers
     */
    protected function get(string $url, array $headers = []): Response
    {
        try {
            return Http::acceptJson()
                ->withHeaders($headers)
                ->timeout(min(30, $this->config->timeoutSeconds))
                ->connectTimeout((int) config('codefanz.ai.connect_timeout_seconds'))
                ->get($url)
                ->throw();
        } catch (RequestException $exception) {
            throw AiProviderException::fromResponse($exception->response, $exception);
        } catch (ConnectionException $exception) {
            throw AiProviderException::connectionFailed($exception);
        }
    }

    protected function timeoutSeconds(): int
    {
        return $this->config->timeoutSeconds;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function client(array $headers): PendingRequest
    {
        $base = (int) config('codefanz.ai.retry_base_ms');

        return Http::acceptJson()
            ->asJson()
            ->withHeaders($headers)
            ->timeout($this->timeoutSeconds())
            ->connectTimeout((int) config('codefanz.ai.connect_timeout_seconds'))
            ->retry(
                (int) config('codefanz.ai.retries') + 1,
                fn (int $attempt): int => $base * (2 ** ($attempt - 1)),
                fn (Throwable $exception): bool => self::isRetryable($exception),
            );
    }

    public static function isRetryable(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            // A timeout already cost the full timeout: fail over instead of waiting again.
            return ! str_contains(strtolower($exception->getMessage()), 'timed out');
        }

        return $exception instanceof RequestException && $exception->response->serverError();
    }

    /**
     * The system prompt for models without strict structured output: the schema is spelled out and the answer is
     * requested as a bare JSON object (sent with response_format json_object where supported).
     */
    protected function systemWithSchema(AiRequest $request): string
    {
        return $request->system."\n\n"
            .'Respond with exactly one JSON object and nothing else: no Markdown fences, no text before or after it. '
            .'It must match this JSON schema, with every property present:'."\n"
            .json_encode($request->schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJson(string $text): array
    {
        // Some models wrap JSON in a Markdown fence even when asked not to.
        $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text)));
        $decoded = json_decode($text, true);

        if (! is_array($decoded) && $this->repairJson) {
            $decoded = self::extractJsonObject($text);
        }

        if (! is_array($decoded)) {
            throw new AiProviderException('Invalid JSON in the structured response');
        }

        return $decoded;
    }

    /**
     * JSON repair: the first fenced block, else the first balanced {...} object found in the text.
     *
     * @return array<string, mixed>|null
     */
    public static function extractJsonObject(string $text): ?array
    {
        if (preg_match('/```(?:json)?\s*(\{.*?\})\s*```/is', $text, $fenced) === 1) {
            $decoded = json_decode($fenced[1], true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $start = strpos($text, '{');

        while ($start !== false) {
            $depth = 0;
            $inString = false;
            $escaped = false;

            for ($i = $start, $length = strlen($text); $i < $length; $i++) {
                $char = $text[$i];

                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($char === '\\') {
                        $escaped = true;
                    } elseif ($char === '"') {
                        $inString = false;
                    }

                    continue;
                }

                if ($char === '"') {
                    $inString = true;
                } elseif ($char === '{') {
                    $depth++;
                } elseif ($char === '}' && --$depth === 0) {
                    $decoded = json_decode(substr($text, $start, $i - $start + 1), true);

                    if (is_array($decoded)) {
                        return $decoded;
                    }

                    break;
                }
            }

            $start = strpos($text, '{', $start + 1);
        }

        return null;
    }
}
