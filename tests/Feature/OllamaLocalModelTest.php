<?php

use App\Enums\AiFeature;
use App\Enums\AiProviderName;
use App\Exceptions\AiUnavailable;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiRequest;
use App\Services\Assistant\ProjectAssistant;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['127.0.0.1:11434/*' => Http::response(['choices' => [['message' => ['content' => '{"reply":"hi"}']]]])]);
    $this->model = AiModel::factory()->provider(AiProviderName::Ollama, 'local-model')->create(['supports_json_schema' => true]);
});

function localRequest(): AiRequest
{
    return new AiRequest(
        system: 'You are a test.',
        messages: [['role' => 'user', 'content' => 'Hello']],
        schema: [
            'type' => 'object',
            'properties' => [
                'reply' => ['type' => 'string'],
                'brief' => [
                    'type' => 'object',
                    'properties' => ['name' => ['type' => ['string', 'null']], 'platforms' => ['type' => 'array']],
                    'required' => ['name', 'platforms'],
                ],
            ],
            'required' => ['reply', 'brief'],
        ],
        schemaName: 'local_reply',
        maxTokens: 100,
    );
}

test('the local model is asked without reasoning and may leave unknown fields out', function () {
    app(AiGateway::class)->complete(AiFeature::ProjectAssistant, localRequest());

    Http::assertSent(function (Request $request): bool {
        $schema = $request['response_format']['json_schema']['schema'];

        return $request['reasoning_effort'] === 'none'
            && $schema['required'] === ['reply', 'brief']
            && $schema['properties']['brief']['required'] === ['platforms'];
    });
});

test('a busy local model is not called and is not put into cooldown', function () {
    config(['codefanz.ai.ollama.timeout_seconds' => 1]);
    Cache::lock('ai.ollama.generating', 60)->get();

    expect(fn () => app(AiGateway::class)->complete(AiFeature::ProjectAssistant, localRequest()))->toThrow(AiUnavailable::class);

    Http::assertNothingSent();
    expect($this->model->fresh()->isCoolingDown())->toBeFalse()
        ->and(AiUsageLog::query()->sole()->error)->toBe('The local model is busy');
});

test('a web request tries only one local model before giving up', function () {
    AiModel::factory()->provider(AiProviderName::Ollama, 'second-local')->create(['priority' => 20]);
    Http::swap(new Factory);
    Http::fake(['127.0.0.1:11434/*' => Http::response(['error' => 'bad request'], 400)]);
    (new ReflectionProperty(Application::class, 'isRunningInConsole'))->setValue(app(), false);

    expect(fn () => app(AiGateway::class)->complete(AiFeature::ProjectAssistant, localRequest()))->toThrow(AiUnavailable::class);

    Http::assertSentCount(1);
});

test('the assistant sends the conversation oldest first, ending with the visitor', function () {
    [$session] = app(ProjectAssistant::class)->start('en', null, null);
    Http::swap(new Factory);
    Http::fake(['127.0.0.1:11434/*' => Http::response(['choices' => [['message' => ['content' => '{"reply":"Which platforms?"}']]]])]);

    app(ProjectAssistant::class)->reply($session, 'An online store');
    app(ProjectAssistant::class)->reply($session, 'Where are the questions?');

    Http::assertSent(fn (Request $request): bool => array_column(array_slice($request['messages'], 1), 'content') === ['An online store', 'Which platforms?', 'Where are the questions?']);
});
