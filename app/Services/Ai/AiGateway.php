<?php

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Enums\AiFeature;
use App\Enums\AiProviderName;
use App\Enums\AiUnavailableReason;
use App\Enums\AiUsageStatus;
use App\Exceptions\AiProviderException;
use App\Exceptions\AiUnavailable;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Services\KillSwitches;
use App\Services\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The single entry point for AI calls (assistant, Content Studio, SEO suggestions, social copy, Mostaql watch). It enforces the
 * feature's kill switches and on/off setting, the monthly budget (hard stop) and the per-user / per-feature usage caps,
 * then walks the failover chain (Admin → AI providers & models): the feature's preferred model, then every enabled
 * model in priority order, skipping disabled or unconfigured providers, models cooling down and models over their own
 * caps. A rate limit, outage or timeout cools the model down and the next one is tried; the call only fails when every
 * candidate failed. One ai_usage_logs row is written per attempt. Prompts and responses are never logged here.
 */
class AiGateway
{
    public function __construct(
        private Settings $settings,
        private KillSwitches $killSwitches,
        private AiBudget $budget,
        private AiUsageLimits $limits,
        private AiProviders $providers,
        private AiRoutingSettings $routing,
    ) {}

    /**
     * The default provider (Settings → Integrations, else AI_PROVIDER). Used on its own while the model list is empty.
     */
    public function providerName(): AiProviderName
    {
        $configured = $this->settings->get('integrations', 'ai_provider');

        return AiProviderName::tryFrom(is_string($configured) ? $configured : '')
            ?? AiProviderName::tryFrom((string) config('codefanz.ai.default_provider'))
            ?? AiProviderName::FreeLlmApi;
    }

    /**
     * The provider the next call would try first (for display), or a NullAiProvider when none is configured.
     */
    public function provider(): AiProvider
    {
        $candidates = $this->candidates();
        $first = collect($candidates)->first(fn (array $candidate): bool => $this->isAvailable($candidate)) ?? $candidates[0] ?? null;

        return $first['provider'] ?? new NullAiProvider($this->providerName()->value);
    }

    /**
     * Configured candidates in failover order (cooling-down and capped models included; complete() skips those).
     * While no model is registered, the default provider with its configured model is the only candidate.
     *
     * @return list<array{provider: AiProvider, model: AiModel|null}>
     */
    public function candidates(?AiFeature $feature = null, ?int $chosenModelId = null): array
    {
        $repairJson = $this->routing->jsonRepair();

        if (! AiModel::query()->exists()) {
            $name = $this->providerName();
            $model = $this->settings->get('integrations', $name->value.'_model');
            $model = is_string($model) && $model !== '' ? $model : (string) config('codefanz.ai.default_models.'.$name->value);
            $provider = $this->providers->make($name, $model, $name->supportsJsonSchemaByDefault(), $repairJson);

            return $provider->isConfigured() ? [['provider' => $provider, 'model' => null]] : [];
        }

        $configs = $this->providers->all();
        $skipLocal = $feature === AiFeature::ProjectAssistant && ! config('codefanz.assistant.use_local_model');
        $models = AiModel::query()->where('is_enabled', true)->ordered()->get()
            ->filter(fn (AiModel $model): bool => $configs[$model->provider->value]->isConfigured() && ! ($skipLocal && $model->provider === AiProviderName::Ollama));

        $preferred = $chosenModelId ?? ($feature !== null ? $this->routing->feature($feature)['preferred_model_id'] : null);

        if ($preferred !== null) {
            $models = $models->sortBy(fn (AiModel $model): int => $model->id === $preferred ? 0 : 1);
        }

        return $models->values()
            ->map(fn (AiModel $model): array => [
                'provider' => $this->providers->make($model->provider, $model->model, $model->supports_json_schema, $repairJson),
                'model' => $model,
            ])
            ->all();
    }

    /**
     * Why the feature cannot call AI right now, or null when it can. Pass the staff member to include their
     * personal caps; the global budget stays the hard stop for everyone.
     */
    public function unavailableReason(AiFeature $feature, ?int $userId = null): ?AiUnavailableReason
    {
        if (collect($feature->killSwitches())->contains(fn ($key): bool => $this->killSwitches->isActive($key))) {
            return AiUnavailableReason::Disabled;
        }

        if (! $this->routing->isEnabled($feature)) {
            return AiUnavailableReason::FeatureOff;
        }

        $candidates = $this->candidates($feature);

        if ($candidates === []) {
            return AiUnavailableReason::NotConfigured;
        }

        if ($this->budget->isExceeded()) {
            return AiUnavailableReason::BudgetExceeded;
        }

        $limitReason = $this->limits->exceededReason($feature, $userId);

        if ($limitReason !== null) {
            return $limitReason;
        }

        return collect($candidates)->contains(fn (array $candidate): bool => $this->isAvailable($candidate))
            ? null
            : AiUnavailableReason::RateLimited;
    }

    /**
     * @param  array{user_id?: int|null, lead_id?: int|null, chat_session_id?: int|null}  $refs
     * @param  int|null  $modelId  a model picked for this call; it is tried first, the others stay as failover
     *
     * @throws AiUnavailable
     */
    public function complete(AiFeature $feature, AiRequest $request, array $refs = [], ?int $modelId = null): AiResponse
    {
        $reason = $this->unavailableReason($feature, isset($refs['user_id']) ? (int) $refs['user_id'] : null);

        if ($reason !== null) {
            throw new AiUnavailable($reason);
        }

        $request = $this->routing->apply($feature, $request);
        $cacheKey = $modelId === null ? $this->cacheKey($feature, $request) : null;

        if ($cacheKey !== null && is_array($cached = Cache::get($cacheKey))) {
            $response = AiResponse::fromArray($cached);

            return $response->withProvider($response->provider, cached: true);
        }

        $candidates = collect($this->candidates($feature, $modelId))
            ->filter(fn (array $candidate): bool => $this->isAvailable($candidate))
            // Local models share this server's CPU: a web request has time for only one of them.
            ->unless(app()->runningInConsole(), fn (Collection $candidates): Collection => $candidates->unique(
                fn (array $candidate): string => $candidate['provider']->name() === AiProviderName::Ollama->value ? 'local' : spl_object_hash($candidate['provider']),
            ))
            ->take(max(1, (int) config('codefanz.ai.max_attempts')))
            ->values();

        if ($candidates->isEmpty()) {
            throw new AiUnavailable(AiUnavailableReason::RateLimited);
        }

        $lastFailure = null;

        foreach ($candidates as $index => $candidate) {
            $provider = $candidate['provider'];
            $model = $candidate['model'];
            $attempt = $index + 1;
            $startedAt = hrtime(true);
            $attemptRequest = $model?->max_output_tokens !== null ? $request->withMaxTokens(min($request->maxTokens, $model->max_output_tokens)) : $request;

            try {
                $response = $provider->chat($attemptRequest);
            } catch (AiProviderException $exception) {
                $this->log($feature, $provider, $provider->model(), AiUsageStatus::Failed, $startedAt, $refs, $model, $attempt, error: $exception->getMessage());
                $model?->recordFailure($exception);

                Log::warning('AI provider call failed.', [
                    'feature' => $feature->value,
                    'provider' => $provider->name(),
                    'model' => $provider->model(),
                    'attempt' => $attempt,
                    'status' => $exception->statusCode,
                    'rate_limited' => $exception->isRateLimit(),
                    'error' => $exception->getMessage(),
                ]);

                $lastFailure = $exception;

                continue;
            }

            $model?->recordSuccess();
            $this->log($feature, $provider, $response->model, AiUsageStatus::Succeeded, $startedAt, $refs, $model, $attempt, $response->inputTokens, $response->outputTokens);
            $response = $response->withProvider($provider->name());

            if ($cacheKey !== null) {
                Cache::put($cacheKey, $response->toArray(), now()->addMinutes($this->routing->cacheMinutes()));
            }

            return $response;
        }

        throw new AiUnavailable(AiUnavailableReason::Failed, $lastFailure);
    }

    /**
     * @param  array{provider: AiProvider, model: AiModel|null}  $candidate
     */
    private function isAvailable(array $candidate): bool
    {
        $model = $candidate['model'];

        return $model === null || (! $model->isCoolingDown() && ! $model->isOverCaps());
    }

    /**
     * Identical deterministic (low-temperature) requests share a cached answer while the cache is on.
     */
    private function cacheKey(AiFeature $feature, AiRequest $request): ?string
    {
        if ($this->routing->cacheMinutes() === 0 || $request->temperature === null || $request->temperature > (float) config('codefanz.ai.cache_max_temperature')) {
            return null;
        }

        return 'ai.response.'.hash('sha256', (string) json_encode([
            $feature->value, $request->system, $request->messages, $request->schema, $request->schemaName, $request->maxTokens, $request->temperature,
        ]));
    }

    /**
     * @param  array{user_id?: int|null, lead_id?: int|null, chat_session_id?: int|null}  $refs
     */
    private function log(
        AiFeature $feature,
        AiProvider $provider,
        string $model,
        AiUsageStatus $status,
        int|float $startedAt,
        array $refs,
        ?AiModel $aiModel,
        int $attempt,
        int $inputTokens = 0,
        int $outputTokens = 0,
        ?string $error = null,
    ): void {
        $free = (bool) config('codefanz.ai.'.$provider->name().'.free', false);

        AiUsageLog::create([
            'feature' => $feature,
            'provider' => $provider->name(),
            'model' => mb_substr($model, 0, 100),
            'ai_model_id' => $aiModel?->getKey(),
            'attempt' => min(255, $attempt),
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'estimated_cost_minor' => $free ? 0.0 : $this->budget->estimateCostMinor($model, $inputTokens, $outputTokens),
            'currency' => 'USD',
            'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'status' => $status,
            'error' => $error !== null ? mb_substr($error, 0, 500) : null,
            'user_id' => $refs['user_id'] ?? null,
            'lead_id' => $refs['lead_id'] ?? null,
            'chat_session_id' => $refs['chat_session_id'] ?? null,
        ]);
    }
}
