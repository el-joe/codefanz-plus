<?php

namespace App\Services\Ai;

use App\Enums\AiProviderName;
use App\Exceptions\AiProviderException;
use App\Models\AiModel;

/**
 * Talks to a provider's model list: "Test connection" (latency + how many chat models it offers) and "Sync models",
 * which adds the models the registry does not know yet, disabled and at the end of the chain, for an admin to review.
 */
class AiModelCatalog
{
    public function __construct(private AiProviders $providers) {}

    /**
     * @return list<array{id: string, label: string|null, context_window: int|null}>
     *
     * @throws AiProviderException
     */
    public function available(AiProviderName $name): array
    {
        $config = $this->providers->config($name);

        if ($config->baseUrl === '' || ($name->requiresApiKey() && ! $config->hasApiKey())) {
            throw new AiProviderException('Save the base URL and API key first');
        }

        $adapter = $this->providers->make($name, 'model-list');

        return $adapter instanceof HttpAiProvider ? $adapter->listModels() : [];
    }

    /**
     * @return array{ok: bool, latency_ms: int, models: int, error: string|null}
     */
    public function test(AiProviderName $name): array
    {
        $startedAt = hrtime(true);

        try {
            $models = count($this->available($name));
            $error = null;
        } catch (AiProviderException $exception) {
            $models = 0;
            $error = $exception->getMessage();
        }

        return [
            'ok' => $error === null,
            'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'models' => $models,
            'error' => $error,
        ];
    }

    /**
     * @return list<string> the model ids added
     *
     * @throws AiProviderException
     */
    public function sync(AiProviderName $name): array
    {
        $known = AiModel::query()->where('provider', $name)->pluck('model')->all();
        $priority = (int) AiModel::query()->max('priority');
        $added = [];

        foreach ($this->available($name) as $model) {
            if (in_array($model['id'], $known, true) || in_array($model['id'], $added, true)) {
                continue;
            }

            $priority += 10;

            AiModel::query()->create([
                'provider' => $name,
                'model' => $model['id'],
                'label' => $model['label'],
                'is_enabled' => false,
                'priority' => $priority,
                'supports_json_schema' => $name->supportsJsonSchemaByDefault(),
                'context_window' => $model['context_window'],
            ]);

            $added[] = $model['id'];
        }

        return $added;
    }
}
