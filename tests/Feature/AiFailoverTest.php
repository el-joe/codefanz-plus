<?php

use App\Enums\AiFeature;
use App\Enums\AiProviderName;
use App\Enums\AiUnavailableReason;
use App\Enums\AiUsageStatus;
use App\Enums\Role;
use App\Exceptions\AiUnavailable;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiProviders;
use App\Services\Ai\AiRequest;
use App\Services\Ai\AiRoutingSettings;
use App\Services\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    app(Settings::class)->set('integrations', 'freellmapi_api_key', 'test-key-freellmapi', encrypted: true);

    $this->freellmapi = AiModel::factory()->provider(AiProviderName::FreeLlmApi, 'auto')->create(['priority' => 10]);
    $this->ollama = AiModel::factory()->provider(AiProviderName::Ollama, 'glm-5.2:cloud')->create(['priority' => 20]);
});

/**
 * @return array<string, mixed>
 */
function chainReply(string $content, string $model): array
{
    return [
        'id' => 'chatcmpl-chain',
        'model' => $model,
        'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop']],
        'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30],
    ];
}

function chainRequest(): AiRequest
{
    return new AiRequest(
        system: 'You are a test.',
        messages: [['role' => 'user', 'content' => 'Hello there']],
        schema: ['type' => 'object', 'properties' => ['reply' => ['type' => 'string']], 'required' => ['reply'], 'additionalProperties' => false],
        schemaName: 'chain_reply',
        maxTokens: 300,
    );
}

function rateLimited(array $headers = []): mixed
{
    return Http::response(['error' => ['message' => 'Rate limit reached for requests', 'type' => 'rate_limit_error']], 429, $headers);
}

test('a freellmapi rate limit cools the model down and fails over to the next model', function () {
    $this->freezeTime();
    Http::fake([
        '127.0.0.1:3001/*' => rateLimited(),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"from ollama"}', 'glm-5.2:cloud')),
    ]);

    $response = app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest());

    expect($response->json)->toBe(['reply' => 'from ollama'])
        ->and($response->provider)->toBe('ollama');
    Http::assertSentCount(2);
    Sleep::assertNeverSlept();

    [$failed, $succeeded] = AiUsageLog::query()->orderBy('id')->get()->all();
    expect($failed->only(['provider', 'model', 'attempt', 'ai_model_id', 'error']))->toBe([
        'provider' => 'freellmapi', 'model' => 'auto', 'attempt' => 1, 'ai_model_id' => $this->freellmapi->id, 'error' => 'HTTP 429 (rate_limit_error)',
    ])
        ->and($failed->status)->toBe(AiUsageStatus::Failed)
        ->and($succeeded->only(['provider', 'model', 'attempt', 'ai_model_id']))->toBe([
            'provider' => 'ollama', 'model' => 'glm-5.2:cloud', 'attempt' => 2, 'ai_model_id' => $this->ollama->id,
        ])
        ->and($succeeded->status)->toBe(AiUsageStatus::Succeeded)
        // Free providers never eat into the monthly budget.
        ->and($succeeded->estimated_cost_minor)->toBe(0.0);

    $this->freellmapi->refresh();
    expect($this->freellmapi->consecutive_failures)->toBe(1)
        ->and($this->freellmapi->cooldown_until->timestamp)->toBe(now()->addSeconds(60)->timestamp)
        ->and($this->ollama->refresh()->last_success_at)->not->toBeNull();
});

test('retry-after sets the cooldown, the cooling model is skipped and tried again once it expires', function () {
    $this->freezeTime();
    Http::fake([
        '127.0.0.1:3001/*' => Http::sequence()
            ->push(['error' => ['message' => 'slow down', 'type' => 'rate_limit_error']], 429, ['Retry-After' => '120'])
            ->push(chainReply('{"reply":"from freellmapi"}', 'gemini-2.5-flash')),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"from ollama"}', 'glm-5.2:cloud')),
    ]);
    $gateway = app(AiGateway::class);

    $gateway->complete(AiFeature::ProjectAssistant, chainRequest());
    expect($this->freellmapi->refresh()->cooldown_until->timestamp)->toBe(now()->addSeconds(120)->timestamp);

    $second = $gateway->complete(AiFeature::ProjectAssistant, chainRequest());
    expect($second->provider)->toBe('ollama');
    Http::assertSentCount(3);
    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), ':3001'))->count())->toBe(1);

    $this->travel(121)->seconds();

    $third = $gateway->complete(AiFeature::ProjectAssistant, chainRequest());
    expect($third->provider)->toBe('freellmapi')
        ->and($third->model)->toBe('gemini-2.5-flash')
        ->and($this->freellmapi->refresh()->consecutive_failures)->toBe(0)
        ->and($this->freellmapi->cooldown_until)->toBeNull();
});

test('backoff doubles with consecutive failures and is capped at an hour', function () {
    $this->freezeTime();
    $this->freellmapi->update(['consecutive_failures' => 3]);
    Http::fake([
        '127.0.0.1:3001/*' => rateLimited(),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"ok"}', 'glm-5.2:cloud')),
    ]);

    app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest());
    expect($this->freellmapi->refresh()->cooldown_until->timestamp)->toBe(now()->addSeconds(480)->timestamp);

    $this->freellmapi->update(['consecutive_failures' => 20, 'cooldown_until' => null]);
    app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest());
    expect($this->freellmapi->refresh()->cooldown_until->timestamp)->toBe(now()->addHour()->timestamp);
});

test('when every model fails the call is unavailable, and with every model cooling down nothing is sent', function () {
    Http::fake([
        '127.0.0.1:3001/*' => rateLimited(),
        '127.0.0.1:11434/*' => Http::response(['error' => ['message' => 'model not found']], 404),
    ]);
    $gateway = app(AiGateway::class);

    expect(fn () => $gateway->complete(AiFeature::ProjectAssistant, chainRequest()))
        ->toThrow(fn (AiUnavailable $exception) => expect($exception->reason)->toBe(AiUnavailableReason::Failed));

    expect(AiUsageLog::query()->where('status', AiUsageStatus::Failed)->count())->toBe(2)
        ->and($this->freellmapi->refresh()->isCoolingDown())->toBeTrue()
        ->and($this->ollama->refresh()->isCoolingDown())->toBeTrue()
        ->and($gateway->unavailableReason(AiFeature::ProjectAssistant))->toBe(AiUnavailableReason::RateLimited);

    expect(fn () => $gateway->complete(AiFeature::ProjectAssistant, chainRequest()))
        ->toThrow(fn (AiUnavailable $exception) => expect($exception->reason)->toBe(AiUnavailableReason::RateLimited));
    Http::assertSentCount(2);
});

test('a plain request error moves on to the next model without a cooldown', function () {
    Http::fake([
        '127.0.0.1:3001/*' => Http::response(['error' => ['message' => 'unsupported parameter', 'type' => 'invalid_request_error']], 400),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"ok"}', 'glm-5.2:cloud')),
    ]);

    expect(app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest())->provider)->toBe('ollama');

    $this->freellmapi->refresh();
    expect($this->freellmapi->cooldown_until)->toBeNull()
        ->and($this->freellmapi->consecutive_failures)->toBe(0)
        ->and($this->freellmapi->last_error)->toBe('HTTP 400 (invalid_request_error)');
});

test('models without strict schema support get json_object mode with the schema in the prompt and repaired answers', function () {
    $this->freellmapi->update(['is_enabled' => false]);
    Http::fake(['127.0.0.1:11434/*' => Http::response(chainReply("Sure! Here it is:\n```json\n{\"reply\":\"repaired\"}\n```\nAnything else?", 'glm-5.2:cloud'))]);

    $response = app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest());

    expect($response->json)->toBe(['reply' => 'repaired']);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://127.0.0.1:11434/v1/chat/completions'
        && ! $request->hasHeader('Authorization')
        && $request['model'] === 'glm-5.2:cloud'
        && $request['response_format'] === ['type' => 'json_object']
        && str_contains($request['messages'][0]['content'], 'You are a test.')
        && str_contains($request['messages'][0]['content'], '"required":["reply"]')
        && $request['max_tokens'] === 300
        && ! isset($request['max_completion_tokens']));

    app(AiRoutingSettings::class)->saveGlobal(['cache_minutes' => 0, 'json_repair' => false]);
    Http::fake(['127.0.0.1:11434/*' => Http::response(chainReply('Sure! {"reply":"x"} done', 'glm-5.2:cloud'))]);

    expect(fn () => app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest()))->toThrow(AiUnavailable::class);
    expect(AiUsageLog::query()->latest('id')->first()->error)->toBe('Invalid JSON in the structured response');
});

test('freellmapi receives a bearer key and the max_tokens parameter', function () {
    Http::fake(['127.0.0.1:3001/*' => Http::response(chainReply('{"reply":"hi"}', 'auto'))]);

    app(AiGateway::class)->complete(AiFeature::ProjectAssistant, chainRequest());

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://127.0.0.1:3001/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-key-freellmapi')
        && $request['model'] === 'auto'
        && $request['max_tokens'] === 300
        && $request['response_format'] === ['type' => 'json_object']);
});

test('a feature tries its preferred model first and applies its temperature and output limit', function () {
    app(AiRoutingSettings::class)->saveFeature(AiFeature::ContentStudio, ['enabled' => true, 'preferred_model_id' => $this->ollama->id, 'temperature' => 0.7, 'max_tokens' => 1234]);
    Http::fake([
        '127.0.0.1:3001/*' => Http::response(chainReply('{"reply":"free"}', 'auto')),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"preferred"}', 'glm-5.2:cloud')),
    ]);
    $gateway = app(AiGateway::class);

    expect($gateway->complete(AiFeature::ContentStudio, chainRequest())->json['reply'])->toBe('preferred');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), ':11434') && $request['temperature'] === 0.7 && $request['max_tokens'] === 1234);

    expect($gateway->complete(AiFeature::ProjectAssistant, chainRequest())->json['reply'])->toBe('free');
});

test('a feature switched off is unavailable without any call', function () {
    app(AiRoutingSettings::class)->saveFeature(AiFeature::SeoAssistant, ['enabled' => false, 'preferred_model_id' => null, 'temperature' => null, 'max_tokens' => null]);
    Http::fake();

    expect(fn () => app(AiGateway::class)->complete(AiFeature::SeoAssistant, chainRequest()))
        ->toThrow(fn (AiUnavailable $exception) => expect($exception->reason)->toBe(AiUnavailableReason::FeatureOff));
    Http::assertNothingSent();
});

test('identical low-temperature requests are answered from the cache', function () {
    $routing = app(AiRoutingSettings::class);
    $routing->saveGlobal(['cache_minutes' => 10, 'json_repair' => true]);
    $routing->saveFeature(AiFeature::SeoAssistant, ['enabled' => true, 'preferred_model_id' => null, 'temperature' => 0.2, 'max_tokens' => null]);
    Http::fake(['127.0.0.1:3001/*' => Http::response(chainReply('{"reply":"cached"}', 'auto'))]);
    $gateway = app(AiGateway::class);

    $first = $gateway->complete(AiFeature::SeoAssistant, chainRequest());
    $second = $gateway->complete(AiFeature::SeoAssistant, chainRequest());

    expect($first->cached)->toBeFalse()
        ->and($second->cached)->toBeTrue()
        ->and($second->json)->toBe(['reply' => 'cached'])
        ->and($second->provider)->toBe('freellmapi');
    Http::assertSentCount(1);
    expect(AiUsageLog::count())->toBe(1);

    // Provider-default temperature is not deterministic: never cached.
    $gateway->complete(AiFeature::ProjectAssistant, chainRequest());
    $gateway->complete(AiFeature::ProjectAssistant, chainRequest());
    Http::assertSentCount(3);
});

test('unconfigured or disabled providers, disabled models and models over their caps are skipped', function () {
    Http::fake([
        '127.0.0.1:3001/*' => Http::response(chainReply('{"reply":"free"}', 'auto')),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"ollama"}', 'glm-5.2:cloud')),
    ]);
    $gateway = app(AiGateway::class);

    // Per-model cap: one request per minute, already used.
    $this->freellmapi->update(['rpm_limit' => 1]);
    AiUsageLog::factory()->create(['provider' => 'freellmapi', 'model' => 'auto', 'ai_model_id' => $this->freellmapi->id]);
    expect($gateway->complete(AiFeature::ProjectAssistant, chainRequest())->provider)->toBe('ollama');
    $this->freellmapi->update(['rpm_limit' => null]);

    // FreeLLMAPI needs its key.
    app(AiProviders::class)->forgetApiKey(AiProviderName::FreeLlmApi);
    expect($gateway->complete(AiFeature::ProjectAssistant, chainRequest())->provider)->toBe('ollama');

    // Ollama switched off as a provider: nothing left.
    app(AiProviders::class)->save(AiProviderName::Ollama, ['enabled' => false, 'base_url' => null, 'timeout' => null]);
    expect($gateway->unavailableReason(AiFeature::ProjectAssistant))->toBe(AiUnavailableReason::NotConfigured);

    Http::assertSentCount(2);
});

test('failover attempts do not count as extra requests against the per-user daily cap', function () {
    $user = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    app(Settings::class)->set('ai', 'user_daily_requests', 2);
    Http::fake([
        '127.0.0.1:3001/*' => rateLimited(),
        '127.0.0.1:11434/*' => Http::response(chainReply('{"reply":"ok"}', 'glm-5.2:cloud')),
    ]);

    app(AiGateway::class)->complete(AiFeature::ContentStudio, chainRequest(), ['user_id' => $user->id]);

    expect(AiUsageLog::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and(app(AiGateway::class)->unavailableReason(AiFeature::ContentStudio, $user->id))->toBeNull();
});
