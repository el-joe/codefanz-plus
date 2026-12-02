<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * A provider call failed. Messages are short and safe to store ("HTTP 503", "Invalid JSON"): never a prompt or response
 * body. The status code, Retry-After and error type let AiGateway decide whether to cool the model down and fail over.
 */
class AiProviderException extends RuntimeException
{
    /**
     * Error types/codes providers use for rate limits and exhausted quotas (OpenAI, Anthropic, FreeLLMAPI).
     *
     * @var list<string>
     */
    private const RATE_LIMIT_TYPES = ['rate_limit_error', 'rate_limit_exceeded', 'insufficient_quota', 'quota_exceeded', 'overloaded_error', 'too_many_requests'];

    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly ?int $retryAfter = null,
        public readonly ?string $errorType = null,
        public readonly bool $rateLimited = false,
        public readonly bool $connectionFailed = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * Build from an error response. Only the status and a sanitized error type are kept in the message; the provider's
     * free-text message is inspected for rate-limit wording but never stored.
     */
    public static function fromResponse(Response $response, ?Throwable $previous = null): self
    {
        $status = $response->status();
        $error = $response->json('error');
        $type = is_array($error) ? ($error['type'] ?? $error['code'] ?? null) : null;
        $type = is_string($type) && preg_match('/^[A-Za-z0-9_.\-]{1,60}$/', $type) === 1 ? $type : null;
        $text = is_array($error) ? (string) ($error['message'] ?? '') : (is_string($error) ? $error : '');

        $rateLimited = $status === 429
            || ($type !== null && in_array(strtolower($type), self::RATE_LIMIT_TYPES, true))
            || preg_match('/rate[ _-]?limit|quota|too many requests|limit (exceeded|reached)/i', $text) === 1;

        return new self(
            'HTTP '.$status.($type !== null ? ' ('.$type.')' : ''),
            statusCode: $status,
            retryAfter: self::parseRetryAfter($response->header('Retry-After')),
            errorType: $type,
            rateLimited: $rateLimited,
            previous: $previous,
        );
    }

    public static function connectionFailed(?Throwable $previous = null): self
    {
        return new self('Connection failed or timed out', connectionFailed: true, previous: $previous);
    }

    /**
     * Seconds to wait from a Retry-After header (delta seconds or an HTTP date), null when absent or unreadable.
     */
    public static function parseRetryAfter(?string $value): ?int
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return max(0, (int) ceil((float) $value));
        }

        $timestamp = strtotime($value);

        return $timestamp !== false ? max(0, $timestamp - time()) : null;
    }

    public function isRateLimit(): bool
    {
        return $this->rateLimited;
    }

    /**
     * Failures that say nothing about this particular request: rate limits, server errors, timeouts and connection errors.
     */
    public function isTransient(): bool
    {
        return $this->rateLimited
            || $this->connectionFailed
            || ($this->statusCode !== null && ($this->statusCode >= 500 || in_array($this->statusCode, [408, 409], true)));
    }

    /**
     * Whether the model should rest before it is tried again: transient failures, plus credentials or a model the
     * provider rejects (401/402/403/404), which will not fix themselves within one call. A plain request error (400,
     * 422, invalid JSON) only moves on to the next model.
     */
    public function shouldCoolDown(): bool
    {
        return $this->isTransient()
            || ($this->statusCode !== null && in_array($this->statusCode, [401, 402, 403, 404], true));
    }

    /**
     * Cooldown length: Retry-After when the provider sent one (capped at a day), otherwise 60s × 2^(failures-1), capped
     * at an hour.
     */
    public function cooldownSeconds(int $consecutiveFailures): int
    {
        if ($this->retryAfter !== null && $this->retryAfter > 0) {
            return min($this->retryAfter, 86_400);
        }

        return min(3600, 60 * (2 ** min(10, max(0, $consecutiveFailures - 1))));
    }
}
