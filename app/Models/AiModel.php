<?php

namespace App\Models;

use App\Enums\AiProviderName;
use App\Exceptions\AiProviderException;
use Database\Factories\AiModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A provider model in the failover chain (Admin → AI providers & models). AiGateway tries enabled models in priority
 * order, skipping those cooling down after a rate limit or outage and those over their own request caps.
 */
#[Fillable([
    'provider', 'model', 'label', 'is_enabled', 'priority', 'supports_json_schema', 'context_window', 'max_output_tokens',
    'rpm_limit', 'daily_limit', 'cooldown_until', 'consecutive_failures', 'last_error', 'last_used_at', 'last_success_at',
])]
class AiModel extends Model
{
    /** @use HasFactory<AiModelFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => AiProviderName::class,
            'is_enabled' => 'boolean',
            'priority' => 'integer',
            'supports_json_schema' => 'boolean',
            'context_window' => 'integer',
            'max_output_tokens' => 'integer',
            'rpm_limit' => 'integer',
            'daily_limit' => 'integer',
            'cooldown_until' => 'datetime',
            'consecutive_failures' => 'integer',
            'last_used_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<AiUsageLog, $this>
     */
    public function usageLogs(): HasMany
    {
        return $this->hasMany(AiUsageLog::class);
    }

    /**
     * @param  Builder<AiModel>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('priority')->orderBy('id');
    }

    public function displayName(): string
    {
        return $this->label ?: $this->model;
    }

    public function isCoolingDown(): bool
    {
        return $this->cooldown_until !== null && $this->cooldown_until->isFuture();
    }

    /**
     * Whether the model has used up its own per-minute or per-day request cap (every attempt counts).
     */
    public function isOverCaps(): bool
    {
        if ($this->rpm_limit !== null && $this->usageLogs()->where('created_at', '>=', now()->subMinute())->count() >= $this->rpm_limit) {
            return true;
        }

        return $this->daily_limit !== null && $this->usageLogs()->where('created_at', '>=', now()->startOfDay())->count() >= $this->daily_limit;
    }

    public function recordSuccess(): void
    {
        $this->forceFill([
            'consecutive_failures' => 0,
            'cooldown_until' => null,
            'last_error' => null,
            'last_used_at' => now(),
            'last_success_at' => now(),
        ])->save();
    }

    /**
     * Rate limits, outages and rejected credentials cool the model down (Retry-After, else exponential backoff); a
     * plain request error only records the error so the next call tries this model again.
     */
    public function recordFailure(AiProviderException $exception): void
    {
        $attributes = ['last_error' => mb_substr($exception->getMessage(), 0, 255), 'last_used_at' => now()];

        if ($exception->shouldCoolDown()) {
            $failures = $this->consecutive_failures + 1;
            $attributes['consecutive_failures'] = $failures;
            $attributes['cooldown_until'] = now()->addSeconds($exception->cooldownSeconds($failures));
        }

        $this->forceFill($attributes)->save();
    }

    public function resetCooldown(): void
    {
        $this->forceFill(['cooldown_until' => null, 'consecutive_failures' => 0])->save();
    }
}
