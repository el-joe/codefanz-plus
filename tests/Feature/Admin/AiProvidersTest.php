<?php

use App\Enums\AiFeature;
use App\Enums\AiProviderName;
use App\Enums\Role;
use App\Models\AiModel;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiProviders;
use App\Services\Ai\AiRoutingSettings;
use App\Services\Settings;
use Database\Seeders\AiModelSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->role(Role::Administrator)->withConfirmedTwoFactor()->create();
});

test('guests are sent to sign in and staff without settings.manage are forbidden', function () {
    $this->get(route('admin.ai-providers.index'))->assertRedirect(route('login'));

    foreach ([Role::ContentManager, Role::SalesManager] as $role) {
        $user = User::factory()->role($role)->withConfirmedTwoFactor()->create();
        $this->actingAs($user)->get(route('admin.ai-providers.index'))->assertForbidden();
        $this->actingAs($user)->put(route('admin.ai-providers.providers.update', 'freellmapi'), ['is_enabled' => '1', 'api_key' => 'sk-x'])->assertForbidden();
        $this->actingAs($user)->put(route('admin.ai-providers.routing.update'), ['cache_minutes' => 5])->assertForbidden();
    }

    expect(app(Settings::class)->get('integrations', 'freellmapi_api_key'))->toBeNull();
});

test('the page lists every provider and the seeded failover chain, in both languages', function () {
    $this->seed(AiModelSeeder::class);
    $this->seed(AiModelSeeder::class);

    expect(AiModel::query()->ordered()->pluck('model')->all())->toBe(['auto', 'glm-5.2:cloud', 'gpt-4.1-mini', 'claude-haiku-5-5']);

    $this->actingAs($this->admin)->get(route('admin.ai-providers.index'))
        ->assertSuccessful()
        ->assertSee('data-provider-card="freellmapi"', false)
        ->assertSee('data-provider-card="ollama"', false)
        ->assertSee('data-provider-card="openai"', false)
        ->assertSee('data-provider-card="anthropic"', false)
        ->assertSee('http://127.0.0.1:3001/v1')
        ->assertSee('data-ai-model="freellmapi:auto"', false)
        ->assertSee('Models & failover order');

    $this->admin->forceFill(['locale' => 'ar'])->save();
    $this->actingAs($this->admin)->withSession(['locale' => 'ar'])->get(route('admin.ai-providers.index'))
        ->assertSuccessful()
        ->assertSee('dir="rtl"', false)
        ->assertSee('مزوّدو ونماذج الذكاء الاصطناعي')
        ->assertSee('النماذج وترتيب التحويل');
});

test('saving a provider stores its settings and an encrypted key that is never shown again', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.ai-providers.providers.update', 'freellmapi'), ['is_enabled' => '1', 'base_url' => 'http://127.0.0.1:3999/v1/', 'timeout' => 45, 'api_key' => 'freellm-secret-1234'])
        ->assertRedirect(route('admin.ai-providers.index'));

    $config = app(AiProviders::class)->config(AiProviderName::FreeLlmApi);
    expect($config->baseUrl)->toBe('http://127.0.0.1:3999/v1')
        ->and($config->timeoutSeconds)->toBe(45)
        ->and($config->apiKey)->toBe('freellm-secret-1234')
        ->and($config->isConfigured())->toBeTrue()
        ->and(Setting::query()->where('key', 'freellmapi_api_key')->sole()->is_encrypted)->toBeTrue()
        ->and(AuditLog::query()->where('operation', 'ai.provider_updated')->sole()->after['api_key'])->toBe('[secret updated]');

    $this->actingAs($this->admin)->get(route('admin.ai-providers.index'))
        ->assertSee('••••1234')
        ->assertDontSee('freellm-secret-1234');

    // Blank keeps the key; the switch turns the provider off.
    $this->actingAs($this->admin)->put(route('admin.ai-providers.providers.update', 'freellmapi'), ['base_url' => '', 'api_key' => '']);
    $config = app(AiProviders::class)->config(AiProviderName::FreeLlmApi);
    expect($config->apiKey)->toBe('freellm-secret-1234')
        ->and($config->enabled)->toBeFalse()
        ->and($config->baseUrl)->toBe('http://127.0.0.1:3001/v1');

    $this->actingAs($this->admin)->put(route('admin.ai-providers.providers.update', 'freellmapi'), ['is_enabled' => '1', 'clear_api_key' => '1']);
    expect(app(AiProviders::class)->config(AiProviderName::FreeLlmApi)->apiKey)->toBeNull();
});

test('provider settings are validated', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.ai-providers.providers.update', 'ollama'), ['base_url' => 'ftp://example.com', 'timeout' => 0])
        ->assertSessionHasErrors(['base_url', 'timeout']);

    $this->actingAs($this->admin)->put('/admin/ai-providers/providers/skynet', ['is_enabled' => '1'])->assertNotFound();
});

test('test connection reports latency and the number of chat models, or the error', function () {
    app(AiProviders::class)->saveApiKey(AiProviderName::FreeLlmApi, 'test-key');
    Http::fake(['127.0.0.1:3001/v1/models' => Http::response(['data' => [['id' => 'auto'], ['id' => 'gemini-2.5-flash'], ['id' => 'text-embedding-3-small']]])]);

    $this->actingAs($this->admin)->post(route('admin.ai-providers.providers.test', 'freellmapi'))
        ->assertRedirect(route('admin.ai-providers.index'))
        ->assertSessionHas('ai_provider_test', fn (array $test): bool => $test['ok'] === true && $test['models'] === 2);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer test-key'));

    $this->actingAs($this->admin)->withSession(['ai_provider_test' => ['provider' => 'freellmapi', 'ok' => true, 'latency_ms' => 42, 'models' => 2, 'error' => null]])
        ->get(route('admin.ai-providers.index'))
        ->assertSee('Connected in 42 ms');

    // Without the key FreeLLMAPI is not even called.
    $this->actingAs($this->admin)->post(route('admin.ai-providers.providers.test', 'anthropic'))
        ->assertSessionHas('ai_provider_test', fn (array $test): bool => $test['ok'] === false && $test['error'] === 'Save the base URL and API key first');
    Http::assertSentCount(1);
});

test('sync models adds the missing chat models disabled, skipping embedding models', function () {
    $this->seed(AiModelSeeder::class);
    Http::fake(['127.0.0.1:11434/api/tags' => Http::response(['models' => [
        ['name' => 'nomic-embed-text:latest', 'details' => ['family' => 'nomic-bert'], 'capabilities' => ['embedding']],
        ['name' => 'glm-5.2:cloud', 'details' => ['family' => 'glm'], 'capabilities' => ['completion', 'tools']],
        ['name' => 'qwen3:8b', 'details' => ['family' => 'qwen3', 'context_length' => 40960], 'capabilities' => ['completion']],
    ]])]);

    $this->actingAs($this->admin)->post(route('admin.ai-providers.providers.sync', 'ollama'))->assertRedirect(route('admin.ai-providers.index'));

    $added = AiModel::query()->where('provider', AiProviderName::Ollama)->where('model', 'qwen3:8b')->sole();
    expect($added->is_enabled)->toBeFalse()
        ->and($added->supports_json_schema)->toBeFalse()
        ->and($added->context_window)->toBe(40960)
        ->and($added->priority)->toBeGreaterThan(40)
        ->and(AiModel::query()->where('model', 'nomic-embed-text:latest')->exists())->toBeFalse()
        ->and(AiModel::query()->where('provider', AiProviderName::Ollama)->count())->toBe(2);

    // Running it again adds nothing.
    $this->actingAs($this->admin)->post(route('admin.ai-providers.providers.sync', 'ollama'));
    expect(AiModel::query()->where('provider', AiProviderName::Ollama)->count())->toBe(2);
});

test('models can be added, edited, reordered, released from cooldown and removed', function () {
    $first = AiModel::factory()->provider(AiProviderName::FreeLlmApi, 'auto')->create(['priority' => 10]);
    $second = AiModel::factory()->provider(AiProviderName::Ollama, 'glm-5.2:cloud')->coolingDown()->create(['priority' => 20]);

    $this->actingAs($this->admin)->post(route('admin.ai-providers.models.store'), ['provider' => 'openai', 'model' => 'gpt-4.1', 'supports_json_schema' => '1', 'is_enabled' => '1'])
        ->assertRedirect(route('admin.ai-providers.index'));
    $created = AiModel::query()->where('model', 'gpt-4.1')->sole();
    expect($created->priority)->toBe(30)->and($created->supports_json_schema)->toBeTrue();

    $this->actingAs($this->admin)->post(route('admin.ai-providers.models.store'), ['provider' => 'openai', 'model' => 'gpt-4.1'])->assertSessionHasErrors('model');

    $this->actingAs($this->admin)->put(route('admin.ai-providers.models.update', $first), ['priority' => 15, 'rpm_limit' => 20, 'daily_limit' => 500, 'max_output_tokens' => 4000])
        ->assertRedirect(route('admin.ai-providers.index'));
    expect($first->refresh()->only(['is_enabled', 'rpm_limit', 'daily_limit', 'max_output_tokens', 'priority']))
        ->toBe(['is_enabled' => false, 'rpm_limit' => 20, 'daily_limit' => 500, 'max_output_tokens' => 4000, 'priority' => 15]);

    $this->actingAs($this->admin)->post(route('admin.ai-providers.models.move', $second), ['direction' => 'up']);
    expect(AiModel::query()->ordered()->pluck('id')->all())->toBe([$second->id, $first->id, $created->id]);

    $this->actingAs($this->admin)->get(route('admin.ai-providers.index'))->assertSee('data-cooldown', false)->assertSee('Reset cooldown');
    $this->actingAs($this->admin)->post(route('admin.ai-providers.models.reset-cooldown', $second));
    expect($second->refresh()->isCoolingDown())->toBeFalse()->and($second->consecutive_failures)->toBe(0);

    $this->actingAs($this->admin)->delete(route('admin.ai-providers.models.destroy', $created));
    expect(AiModel::query()->whereKey($created->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('operation', 'like', 'ai.model_%')->count())->toBe(5);
});

test('smart usage settings are saved per feature and globally', function () {
    $model = AiModel::factory()->provider(AiProviderName::Ollama, 'glm-5.2:cloud')->create();

    $this->actingAs($this->admin)->put(route('admin.ai-providers.routing.update'), [
        'cache_minutes' => 15,
        'json_repair' => '0',
        'features' => [
            'content_studio' => ['enabled' => '1', 'preferred_model_id' => $model->id, 'temperature' => '0.25', 'max_tokens' => '5000'],
            'seo_assistant' => ['enabled' => '0'],
        ],
    ])->assertRedirect(route('admin.ai-providers.index'));

    $routing = app(AiRoutingSettings::class);
    expect($routing->feature(AiFeature::ContentStudio))->toBe(['enabled' => true, 'preferred_model_id' => $model->id, 'temperature' => 0.25, 'max_tokens' => 5000])
        ->and($routing->isEnabled(AiFeature::SeoAssistant))->toBeFalse()
        ->and($routing->isEnabled(AiFeature::ProjectAssistant))->toBeFalse()
        ->and($routing->global())->toBe(['cache_minutes' => 15, 'json_repair' => false]);

    $this->actingAs($this->admin)->put(route('admin.ai-providers.routing.update'), ['cache_minutes' => -1, 'features' => ['social' => ['temperature' => '3', 'preferred_model_id' => 999999]]])
        ->assertSessionHasErrors(['cache_minutes', 'features.social.temperature', 'features.social.preferred_model_id']);
});
