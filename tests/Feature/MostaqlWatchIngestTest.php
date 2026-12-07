<?php

use App\Enums\AiProviderName;
use App\Enums\AiVerdict;
use App\Enums\KillSwitchKey;
use App\Enums\ProjectWatchNotifyMode;
use App\Events\WatchedProjectDiscovered;
use App\Jobs\ProcessNewWatchedProjects;
use App\Mail\NewWatchedProjects;
use App\Models\AiModel;
use App\Models\AutomationRun;
use App\Models\AutomationWorkflow;
use App\Models\KillSwitch;
use App\Models\WatchedProject;
use App\Services\Automation\WebhookSigner;
use App\Services\ProjectWatch\KeywordScorer;
use App\Services\ProjectWatch\ProjectWatchSettings;
use App\Services\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->secret = app(ProjectWatchSettings::class)->rotateSecret();
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'recipients', ['me@example.test']);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'keywords', ['laravel' => 40, 'flutter' => 30, 'ذكاء اصطناعي' => 20]);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'excludes', ['wordpress']);
});

function signedWatcher(TestCase $test, string $route, array $payload, ?string $secret = null, ?int $timestamp = null, ?string $delivery = null, ?string $signature = null): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $timestamp ??= now()->getTimestamp();
    $signature ??= app(WebhookSigner::class)->sign($secret ?? test()->secret, $timestamp, $body);

    return $test->call('POST', route($route), server: [
        'HTTP_X_CODEFANZ_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_CODEFANZ_SIGNATURE' => $signature,
        'HTTP_X_CODEFANZ_DELIVERY' => $delivery ?? 'watcher-'.uniqid(),
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ], content: $body);
}

/**
 * @return array<string, mixed>
 */
function mostaqlProject(int $id, array $overrides = []): array
{
    return [
        'id' => $id,
        'url' => "https://mostaql.com/project/{$id}-laravel-dashboard",
        'title' => 'لوحة تحكم Laravel لمتجر إلكتروني',
        'brief' => 'نحتاج مطور Laravel لبناء لوحة تحكم وربطها مع تطبيق Flutter.',
        'client_name' => 'Ahmed S.',
        'published_at' => now()->subMinutes(5)->format('Y-m-d H:i:s'),
        'bids_count' => 3,
        'budget_min' => 250,
        'budget_max' => 500,
        'currency' => 'USD',
        'skills' => ['Laravel', 'Flutter'],
        ...$overrides,
    ];
}

/**
 * @return array<string, mixed>
 */
function aiAnalysisReply(string $verdict = 'apply'): array
{
    $content = json_encode([
        'score' => 86, 'verdict' => $verdict, 'summary_ar' => 'العميل يحتاج لوحة تحكم Laravel وهي ضمن خبراتنا.',
        'reasons' => ['خبرة Laravel', 'ميزانية مناسبة'], 'risks' => ['نطاق العمل غير محدد بالكامل'],
        'suggested_bid' => 420, 'estimated_days' => 12, 'proposal_ar' => 'مرحبًا، قرأت وصف مشروعك وأستطيع تنفيذه.',
    ], JSON_UNESCAPED_UNICODE);

    return [
        'id' => 'chatcmpl-watch', 'model' => 'auto',
        'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $content], 'finish_reason' => 'stop']],
        'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 200],
    ];
}

function enableFreeLlmApi(): void
{
    app(Settings::class)->set('integrations', 'freellmapi_api_key', 'test-key-freellmapi', encrypted: true);
    AiModel::factory()->provider(AiProviderName::FreeLlmApi, 'auto')->create(['priority' => 10]);
}

// --- Signature ------------------------------------------------------------------------------------------------------

test('unsigned, badly signed, stale and replayed requests are refused', function () {
    Queue::fake();
    $payload = ['projects' => [mostaqlProject(1001)]];

    $this->postJson(route('webhooks.mostaql.projects'), $payload)->assertStatus(401)->assertJson(['error' => 'invalid_signature']);
    signedWatcher($this, 'webhooks.mostaql.projects', $payload, secret: 'wrong-secret')->assertStatus(401);
    signedWatcher($this, 'webhooks.mostaql.projects', $payload, signature: 'sha256=deadbeef')->assertStatus(401);
    signedWatcher($this, 'webhooks.mostaql.projects', $payload, timestamp: now()->subMinutes(10)->getTimestamp())->assertStatus(401);
    signedWatcher($this, 'webhooks.mostaql.projects', $payload, delivery: '')->assertStatus(400)->assertJson(['error' => 'missing_delivery_id']);

    signedWatcher($this, 'webhooks.mostaql.projects', $payload, delivery: 'cycle-1')->assertOk();
    signedWatcher($this, 'webhooks.mostaql.projects', $payload, delivery: 'cycle-1')->assertStatus(409)->assertJson(['error' => 'replayed']);

    expect(WatchedProject::query()->count())->toBe(1);
});

test('the endpoints answer 503 until a secret exists and while the emergency switch is on', function () {
    app(Settings::class)->forget(ProjectWatchSettings::GROUP, 'ingest_secret');
    signedWatcher($this, 'webhooks.mostaql.projects', ['projects' => []])->assertStatus(503)->assertJson(['error' => 'not_configured']);

    $this->secret = app(ProjectWatchSettings::class)->rotateSecret();
    KillSwitch::query()->where('key', KillSwitchKey::ProjectWatchIngest->value)->update(['is_active' => true]);
    cache()->memo()->forget('kill-switches');

    signedWatcher($this, 'webhooks.mostaql.heartbeat', ['status' => 'ok'])->assertStatus(503)->assertJson(['error' => 'paused']);
});

test('invalid project data is rejected with the validation errors', function () {
    signedWatcher($this, 'webhooks.mostaql.projects', ['projects' => [['id' => 'x', 'url' => 'https://evil.test/project/1', 'title' => '']]])
        ->assertStatus(422)
        ->assertJsonPath('error', 'validation_failed')
        ->assertJsonStructure(['errors' => ['projects.0.id', 'projects.0.url', 'projects.0.title']]);
});

// --- Ingest ---------------------------------------------------------------------------------------------------------

test('ingest is an idempotent upsert by Mostaql id and only new projects are processed', function () {
    Queue::fake();

    signedWatcher($this, 'webhooks.mostaql.projects', ['projects' => [mostaqlProject(1001), mostaqlProject(1002)]])
        ->assertOk()
        ->assertJson(['status' => 'ok', 'received' => 2, 'created' => [1001, 1002], 'updated' => []]);

    signedWatcher($this, 'webhooks.mostaql.projects', ['projects' => [mostaqlProject(1002, ['bids_count' => 9, 'description' => 'الوصف الكامل']), mostaqlProject(1003)]])
        ->assertOk()
        ->assertJson(['created' => [1003], 'updated' => [1002]]);

    expect(WatchedProject::query()->count())->toBe(3);
    $updated = WatchedProject::query()->where('external_id', 1002)->sole();
    expect($updated->bids_count)->toBe(9)
        ->and($updated->description)->toBe('الوصف الكامل')
        ->and($updated->brief)->not->toBeNull()
        ->and($updated->budgetLabel())->toBe('$250 – $500')
        ->and($updated->published_at->isPast())->toBeTrue()
        ->and(app(ProjectWatchSettings::class)->health()['last_ingest_at'])->not->toBeNull();

    // Batching on (default): one job per delivery.
    Queue::assertPushed(ProcessNewWatchedProjects::class, 2);
    Queue::assertPushed(ProcessNewWatchedProjects::class, fn (ProcessNewWatchedProjects $job): bool => count($job->projectIds) === 2);
});

test('with batching off every new project gets its own job', function () {
    Queue::fake();
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'batch_emails', false);

    signedWatcher($this, 'webhooks.mostaql.projects', ['projects' => [mostaqlProject(1001), mostaqlProject(1002)]])->assertOk();

    Queue::assertPushed(ProcessNewWatchedProjects::class, fn (ProcessNewWatchedProjects $job): bool => count($job->projectIds) === 1);
    Queue::assertPushed(ProcessNewWatchedProjects::class, 2);
});

test('the heartbeat records the watcher health', function () {
    signedWatcher($this, 'webhooks.mostaql.heartbeat', ['status' => 'error', 'last_error' => 'HTTP 429 for https://mostaql.com/projects', 'version' => '1.0.0', 'mode' => 'daemon', 'interval' => 60, 'cycle' => ['found' => 25, 'new' => 2, 'pending' => 0, 'secret' => 'x']])
        ->assertOk()
        ->assertJsonStructure(['status', 'server_time']);

    $settings = app(ProjectWatchSettings::class);
    $health = $settings->health();

    expect($settings->watcherIsAlive())->toBeTrue()
        ->and($health['last_error'])->toBe('HTTP 429 for https://mostaql.com/projects')
        ->and($health['mode'])->toBe('daemon')
        ->and($health['last_cycle'])->toBe(['found' => 25, 'new' => 2, 'pending' => 0]);

    $this->travel(30)->minutes();
    expect(app(ProjectWatchSettings::class)->watcherIsAlive())->toBeFalse();
});

// --- Processing -----------------------------------------------------------------------------------------------------

test('keyword scoring sums weights, matches Arabic with prefixes, honours excludes and the minimum budget', function () {
    $scorer = app(KeywordScorer::class);

    $match = $scorer->score(WatchedProject::factory()->make(['title' => 'تطبيق Flutter مع Laravel', 'description' => 'يعتمد على الذكاء الاصطناعي', 'skills' => []]));
    expect($match['score'])->toBe(90)->and($match['matched'])->toBe(['laravel', 'flutter', 'ذكاء اصطناعي'])->and($match['matches'])->toBeTrue();

    $excluded = $scorer->score(WatchedProject::factory()->make(['title' => 'Laravel plugin for WordPress', 'description' => '', 'skills' => []]));
    expect($excluded['score'])->toBe(0)->and($excluded['excluded_by'])->toBe(['wordpress'])->and($excluded['matches'])->toBeFalse();

    expect($scorer->score(WatchedProject::factory()->make(['title' => 'phpmyadmin laravelish', 'description' => '', 'skills' => []]))['score'])->toBe(0);

    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'min_budget', 1000);
    $cheap = $scorer->score(WatchedProject::factory()->make(['title' => 'Laravel', 'budget_max' => 300]));
    expect($cheap['below_budget'])->toBeTrue()->and($cheap['matches'])->toBeFalse();
});

test('a new matching project is analysed by AI, emailed with the analysis and sent to n8n', function () {
    Mail::fake();
    enableFreeLlmApi();
    Http::fake(['127.0.0.1:3001/*' => Http::response(aiAnalysisReply('apply')), 'n8n.example.test/*' => Http::response(['ok' => true])]);
    $workflow = AutomationWorkflow::factory()->create(['events' => ['project_watch.new_project'], 'url' => 'https://n8n.example.test/webhook/mostaql']);
    $project = WatchedProject::factory()->create(['title' => 'لوحة تحكم Laravel', 'skills' => ['Laravel', 'Flutter']]);

    ProcessNewWatchedProjects::dispatchSync([$project->id]);

    $project->refresh();
    expect($project->keyword_score)->toBe(70)
        ->and($project->ai_verdict)->toBe(AiVerdict::Apply)
        ->and($project->ai_score)->toBe(86)
        ->and($project->ai_suggested_bid)->toBe(420)
        ->and($project->ai_reasons)->toBe(['خبرة Laravel', 'ميزانية مناسبة'])
        ->and($project->proposal)->toBe('مرحبًا، قرأت وصف مشروعك وأستطيع تنفيذه.')
        ->and($project->notified_at)->not->toBeNull();

    // The listing goes to the AI as escaped data inside the user message, never in the system prompt.
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '127.0.0.1:3001')
        && str_contains($request['messages'][1]['content'], '<project>')
        && ! str_contains($request['messages'][0]['content'], 'لوحة تحكم Laravel'));

    Mail::assertQueued(NewWatchedProjects::class, function (NewWatchedProjects $mail) use ($project): bool {
        $mail->locale('ar');
        $html = $mail->render();

        return $mail->hasTo('me@example.test')
            && $mail->projects->first()->is($project)
            && str_contains($html, 'dir="rtl"')
            && str_contains($html, 'العميل يحتاج لوحة تحكم Laravel')
            && str_contains($html, $project->url)
            && str_contains($html, route('admin.project-watch.projects.show', $project));
    });

    $run = AutomationRun::query()->sole();
    expect($run->event)->toBe('project_watch.new_project')
        ->and($run->automation_workflow_id)->toBe($workflow->id)
        ->and($run->payload['data']['project'])->toMatchArray([
            'external_id' => $project->external_id,
            'url' => $project->url,
            'notify' => true,
            'budget' => ['min' => 250, 'max' => 500, 'currency' => 'USD', 'label' => '$250 – $500'],
        ])
        ->and($run->payload['data']['project']['keywords'])->toMatchArray(['score' => 70, 'matched' => ['laravel', 'flutter'], 'matches' => true])
        ->and($run->payload['data']['project']['ai'])->toMatchArray(['verdict' => 'apply', 'score' => 86, 'suggested_bid' => 420]);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://n8n.example.test/webhook/mostaql'
        && $request->hasHeader(WebhookSigner::HEADER_SIGNATURE)
        && $request['event'] === 'project_watch.new_project');
});

test('when the AI is unavailable the email still goes out without the AI section', function () {
    Mail::fake();
    enableFreeLlmApi();
    Http::fake(['127.0.0.1:3001/*' => Http::response(['error' => ['message' => 'down']], 500)]);
    $project = WatchedProject::factory()->create(['title' => 'Laravel API']);

    ProcessNewWatchedProjects::dispatchSync([$project->id]);

    $project->refresh();
    expect($project->ai_verdict)->toBeNull()->and($project->ai_error)->not->toBeNull()->and($project->notified_at)->not->toBeNull();

    Mail::assertQueued(NewWatchedProjects::class, function (NewWatchedProjects $mail): bool {
        $html = $mail->render();

        return ! str_contains($html, __('Suggested bid')) && str_contains($html, 'Laravel API');
    });
});

test('the notification mode decides which projects are emailed', function (ProjectWatchNotifyMode $mode, array $expected) {
    Mail::fake();
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'notify_mode', $mode->value);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'ai_enabled', false);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'batch_emails', false);

    $matching = WatchedProject::factory()->create(['title' => 'Laravel shop', 'external_id' => 1]);
    $other = WatchedProject::factory()->create(['title' => 'Logo design', 'brief' => 'تصميم شعار', 'description' => null, 'skills' => [], 'external_id' => 2]);
    $maybe = WatchedProject::factory()->analyzed('maybe', 55)->create(['title' => 'Data entry', 'brief' => 'إدخال بيانات', 'description' => null, 'skills' => [], 'external_id' => 3]);

    ProcessNewWatchedProjects::dispatchSync([$matching->id, $other->id, $maybe->id]);

    $sent = [];
    Mail::assertQueued(NewWatchedProjects::class, function (NewWatchedProjects $mail) use (&$sent): bool {
        $sent[] = $mail->projects->first()->external_id;

        return true;
    });
    sort($sent);

    expect($sent)->toBe($expected);
})->with([
    'every project' => [ProjectWatchNotifyMode::All, [1, 2, 3]],
    'keyword matches' => [ProjectWatchNotifyMode::Keywords, [1]],
    // AI mode: the analysed "maybe" project, plus the keyword match that has no AI verdict (AI off).
    'ai apply or maybe' => [ProjectWatchNotifyMode::Ai, [1, 3]],
]);

test('projects of one delivery are combined into a single email and never emailed twice', function () {
    Mail::fake();
    Event::fake([WatchedProjectDiscovered::class]);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'ai_enabled', false);
    $first = WatchedProject::factory()->create(['title' => 'Laravel CRM']);
    $second = WatchedProject::factory()->create(['title' => 'Flutter app']);

    ProcessNewWatchedProjects::dispatchSync([$first->id, $second->id]);
    ProcessNewWatchedProjects::dispatchSync([$first->id, $second->id]);

    Mail::assertQueuedCount(1);
    Mail::assertQueued(NewWatchedProjects::class, fn (NewWatchedProjects $mail): bool => $mail->projects->count() === 2
        && $mail->envelope()->subject === __(':count new Mostaql projects', ['count' => 2]));
    Event::assertDispatched(WatchedProjectDiscovered::class, 4);
});

test('the AI is skipped below the threshold and for excluded projects; the emergency switch stops emails', function () {
    Mail::fake();
    Http::fake();
    enableFreeLlmApi();
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'ai_threshold', 50);
    $weak = WatchedProject::factory()->create(['title' => 'Flutter fix', 'skills' => []]);
    $excluded = WatchedProject::factory()->create(['title' => 'Laravel and WordPress', 'skills' => []]);
    KillSwitch::query()->where('key', KillSwitchKey::ProjectWatchIngest->value)->update(['is_active' => true]);
    cache()->memo()->forget('kill-switches');

    ProcessNewWatchedProjects::dispatchSync([$weak->id, $excluded->id]);

    Http::assertNothingSent();
    Mail::assertNothingQueued();
    expect($weak->fresh()->keyword_score)->toBe(30)->and($excluded->fresh()->is_excluded)->toBeTrue();
});

test('the watcher command runs the configured python script', function () {
    Process::fake(['*' => Process::result('cycle done')]);
    $script = tempnam(sys_get_temp_dir(), 'watch');
    config(['codefanz.project_watch.script' => $script, 'codefanz.project_watch.python' => PHP_BINARY]);

    $this->artisan('mostaql:watch', ['--once' => true])->assertSuccessful();

    Process::assertRan(fn ($process): bool => $process->command === [PHP_BINARY, $script, '--once']);
    unlink($script);
});

test('a slow model stops starting analyses before the job times out, and the email still goes out', function () {
    Mail::fake();
    enableFreeLlmApi();
    $this->freezeTime();
    Http::fake(['127.0.0.1:3001/*' => function () {
        $this->travel(10)->minutes();

        return Http::response(aiAnalysisReply());
    }]);
    [$first, $second] = WatchedProject::factory()->count(2)->sequence(['published_at' => now()->subHour()], ['published_at' => now()])->create(['title' => 'Laravel dashboard']);

    ProcessNewWatchedProjects::dispatchSync([$first->id, $second->id]);

    expect($first->fresh()->ai_analyzed_at)->not->toBeNull()
        ->and($second->fresh()->ai_analyzed_at)->toBeNull();
    Mail::assertQueued(NewWatchedProjects::class, 1);
});
