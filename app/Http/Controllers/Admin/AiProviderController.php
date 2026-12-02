<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AiFeature;
use App\Enums\AiProviderName;
use App\Exceptions\AiProviderException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveAiModelRequest;
use App\Http\Requests\Admin\UpdateAiProviderRequest;
use App\Http\Requests\Admin\UpdateAiRoutingRequest;
use App\Models\AiModel;
use App\Services\Ai\AiModelCatalog;
use App\Services\Ai\AiProviders;
use App\Services\Ai\AiRoutingSettings;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * AI providers & models (settings.manage): provider connections (switch, base URL, timeout, encrypted key, connection
 * test, model sync), the failover chain AiGateway walks (order, switches, structured-output flag, caps, cooldowns) and
 * smart usage per feature (switch, preferred model, temperature, output limit) plus the response cache and JSON repair.
 * Every change is audited; keys are write-only.
 */
class AiProviderController extends Controller
{
    public function index(AiProviders $providers, AiRoutingSettings $routing): View
    {
        $models = AiModel::query()->ordered()->get();

        return view('admin.ai-providers.index', [
            'providers' => collect(AiProviderName::cases())->map(fn (AiProviderName $name): array => [
                'name' => $name,
                'config' => $providers->config($name),
                'stored' => $providers->stored($name),
                'maskedKey' => $providers->maskedApiKey($name),
                'models' => $models->where('provider', $name)->count(),
            ]),
            'models' => $models,
            'features' => collect(AiFeature::cases())->map(fn (AiFeature $feature): array => ['feature' => $feature, 'settings' => $routing->feature($feature)]),
            'global' => $routing->global(),
            'test' => session('ai_provider_test'),
        ]);
    }

    public function updateProvider(UpdateAiProviderRequest $request, string $provider, AiProviders $providers, AuditLogger $audit): RedirectResponse
    {
        $name = AiProviderName::from($provider);
        $before = $providers->stored($name);
        $after = $request->providerSettings();
        $providers->save($name, $after, $request->user());

        if ($request->boolean('clear_api_key')) {
            $providers->forgetApiKey($name);
            $after['api_key'] = null;
        } elseif ($request->filled('api_key')) {
            $providers->saveApiKey($name, (string) $request->validated('api_key'), $request->user());
            $after['api_key'] = '[secret updated]';
        }

        $audit->record(operation: 'ai.provider_updated', user: $request->user(), before: ['provider' => $name->value, ...$before], after: ['provider' => $name->value, ...$after]);

        return to_route('admin.ai-providers.index')->with('toast', __(':provider saved.', ['provider' => $name->label()]));
    }

    public function testProvider(Request $request, string $provider, AiModelCatalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $name = AiProviderName::from($provider);
        $result = $catalog->test($name);

        $audit->record(operation: 'ai.provider_tested', user: $request->user(), after: ['provider' => $name->value, ...$result], result: $result['ok'] ? 'success' : 'failure');

        return to_route('admin.ai-providers.index')
            ->with('ai_provider_test', ['provider' => $name->value, ...$result])
            ->with('toast', $result['ok']
                ? __(':provider answered in :ms ms.', ['provider' => $name->label(), 'ms' => $result['latency_ms']])
                : __(':provider connection failed: :error', ['provider' => $name->label(), 'error' => $result['error']]));
    }

    public function syncModels(Request $request, string $provider, AiModelCatalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $name = AiProviderName::from($provider);

        try {
            $added = $catalog->sync($name);
        } catch (AiProviderException $exception) {
            $audit->record(operation: 'ai.models_synced', user: $request->user(), after: ['provider' => $name->value, 'error' => $exception->getMessage()], result: 'failure');

            return to_route('admin.ai-providers.index')->with('toast', __(':provider connection failed: :error', ['provider' => $name->label(), 'error' => $exception->getMessage()]));
        }

        $audit->record(operation: 'ai.models_synced', user: $request->user(), after: ['provider' => $name->value, 'added' => $added]);

        return to_route('admin.ai-providers.index')->with('toast', $added === []
            ? __('No new models from :provider.', ['provider' => $name->label()])
            : trans_choice(':count new model added (disabled until you enable it).|:count new models added (disabled until you enable them).', count($added), ['count' => count($added)]));
    }

    public function storeModel(SaveAiModelRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $data['priority'] ??= (int) AiModel::query()->max('priority') + 10;

        $model = AiModel::query()->create($data);

        $audit->record(operation: 'ai.model_created', auditable: $model, user: $request->user(), after: $this->auditable($model));

        return to_route('admin.ai-providers.index')->with('toast', __(':model added.', ['model' => $model->displayName()]));
    }

    public function updateModel(SaveAiModelRequest $request, AiModel $aiModel, AuditLogger $audit): RedirectResponse
    {
        $before = $this->auditable($aiModel);
        $data = $request->validated();
        $data['priority'] ??= $aiModel->priority;
        $aiModel->fill($data)->save();

        $audit->record(operation: 'ai.model_updated', auditable: $aiModel, user: $request->user(), before: $before, after: $this->auditable($aiModel));

        return to_route('admin.ai-providers.index')->with('toast', __(':model saved.', ['model' => $aiModel->displayName()]));
    }

    /**
     * Swap the model with its neighbour in the chain, then renumber priorities 10, 20, 30…
     */
    public function moveModel(Request $request, AiModel $aiModel, AuditLogger $audit): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];

        DB::transaction(function () use ($aiModel, $direction): void {
            $ids = AiModel::query()->ordered()->lockForUpdate()->pluck('id')->all();
            $index = array_search($aiModel->id, $ids, true);
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if ($index === false || ! isset($ids[$target])) {
                return;
            }

            [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

            foreach ($ids as $position => $id) {
                AiModel::query()->whereKey($id)->update(['priority' => ($position + 1) * 10]);
            }
        });

        $audit->record(operation: 'ai.model_moved', auditable: $aiModel, user: $request->user(), after: ['direction' => $direction]);

        return to_route('admin.ai-providers.index');
    }

    public function resetCooldown(Request $request, AiModel $aiModel, AuditLogger $audit): RedirectResponse
    {
        $aiModel->resetCooldown();

        $audit->record(operation: 'ai.model_cooldown_reset', auditable: $aiModel, user: $request->user());

        return to_route('admin.ai-providers.index')->with('toast', __(':model is available again.', ['model' => $aiModel->displayName()]));
    }

    public function destroyModel(Request $request, AiModel $aiModel, AuditLogger $audit): RedirectResponse
    {
        $before = $this->auditable($aiModel);
        $aiModel->delete();

        $audit->record(operation: 'ai.model_deleted', user: $request->user(), before: $before);

        return to_route('admin.ai-providers.index')->with('toast', __(':model removed.', ['model' => $before['model']]));
    }

    public function updateRouting(UpdateAiRoutingRequest $request, AiRoutingSettings $routing, AuditLogger $audit): RedirectResponse
    {
        $before = ['global' => $routing->global()];
        $after = ['global' => ['cache_minutes' => (int) $request->validated('cache_minutes'), 'json_repair' => $request->boolean('json_repair')]];

        foreach (AiFeature::cases() as $feature) {
            $before[$feature->value] = $routing->feature($feature);
            $after[$feature->value] = $request->featureSettings($feature);
            $routing->saveFeature($feature, $after[$feature->value], $request->user());
        }

        $routing->saveGlobal($after['global'], $request->user());

        $audit->record(operation: 'ai.routing_updated', user: $request->user(), before: $before, after: $after);

        return to_route('admin.ai-providers.index')->with('toast', __('Smart usage settings saved.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function auditable(AiModel $model): array
    {
        return [
            'provider' => $model->provider->value,
            ...$model->only(['model', 'label', 'is_enabled', 'priority', 'supports_json_schema', 'context_window', 'max_output_tokens', 'rpm_limit', 'daily_limit']),
        ];
    }
}
