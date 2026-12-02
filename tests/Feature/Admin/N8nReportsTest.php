<?php

use App\Enums\AiProviderName;
use App\Enums\AutomationAction;
use App\Enums\AutomationRunStatus;
use App\Enums\KillSwitchKey;
use App\Enums\LeadStatus;
use App\Enums\Role;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Models\AutomationRun;
use App\Models\AutomationWorkflow;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\Automation\WebhookSigner;
use App\Services\KillSwitches;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    $this->admin = User::factory()->role(Role::Administrator)->withConfirmedTwoFactor()->create(['name' => 'Omar Admin']);
    $this->endpoint = AutomationWorkflow::factory()->inbound(AutomationAction::ReadReports, $this->admin)->create(['name' => 'n8n reports']);
});

function signedReport(TestCase $test, AutomationWorkflow $workflow, string $report, array $query = [], ?string $delivery = null, ?int $timestamp = null, ?string $secret = null): TestResponse
{
    $timestamp ??= now()->getTimestamp();
    $signature = app(WebhookSigner::class)->sign($secret ?? (string) $workflow->secret, $timestamp, '');

    return $test->withHeaders([
        'X-CodeFanz-Timestamp' => (string) $timestamp,
        'X-CodeFanz-Signature' => $signature,
        'X-CodeFanz-Delivery' => $delivery ?? 'n8n-report-'.uniqid(),
        'Accept' => 'application/json',
    ])->getJson(route('webhooks.n8n.reports', ['key' => $workflow->key, 'report' => $report, ...$query]));
}

test('the Mostaql digest counts projects by verdict and ranks the best ones', function () {
    WatchedProject::factory()->analyzed('apply', 92)->create(['title' => 'Laravel ERP']);
    WatchedProject::factory()->analyzed('maybe', 60)->create(['title' => 'Vue dashboard']);
    WatchedProject::factory()->analyzed('skip', 10)->create();
    WatchedProject::factory()->create(['keyword_score' => 40]);
    WatchedProject::factory()->analyzed('apply', 99)->create(['created_at' => now()->subDays(3)]);

    $response = signedReport($this, $this->endpoint, 'project-watch-digest', ['hours' => 24, 'limit' => 2])->assertOk();

    expect($response->json('status'))->toBe('ok')
        ->and($response->json('data.totals.projects'))->toBe(4)
        ->and($response->json('data.by_verdict'))->toBe(['apply' => 1, 'maybe' => 1, 'skip' => 1, 'not_analyzed' => 1])
        ->and($response->json('data.top'))->toHaveCount(2)
        ->and($response->json('data.top.0.title'))->toBe('Laravel ERP')
        ->and($response->json('data.top.0.ai_verdict'))->toBe('apply')
        ->and($response->json('data.maybe.0.title'))->toBe('Vue dashboard')
        ->and($response->json('data.top_skills.laravel'))->toBe(4)
        ->and($response->json('data.watcher.alive'))->toBeFalse();

    expect($this->endpoint->fresh()->last_status)->toBe(AutomationRunStatus::Succeeded)
        ->and(AutomationRun::query()->count())->toBe(0);
});

test('platform health reports the watcher heartbeat and AI models cooling down', function () {
    app(ProjectWatchSettings::class)->recordHealth(['last_heartbeat_at' => now()->subMinutes(30)->toIso8601String(), 'last_error' => 'HTTP 403 from Mostaql']);
    AiModel::factory()->provider(AiProviderName::FreeLlmApi, 'auto')->coolingDown()->create();
    AiModel::factory()->provider(AiProviderName::Ollama, 'glm')->coolingDown()->create();
    AiModel::factory()->disabled()->create();

    $response = signedReport($this, $this->endpoint, 'platform-health')->assertOk();

    expect($response->json('data.app.checks'))->toHaveKeys(['database', 'cache', 'queue', 'scheduler', 'disk'])
        ->and($response->json('data.watcher.alive'))->toBeFalse()
        ->and($response->json('data.watcher.minutes_since_heartbeat'))->toBe(30)
        ->and($response->json('data.watcher.last_error'))->toBe('HTTP 403 from Mostaql')
        ->and($response->json('data.ai.models_enabled'))->toBe(2)
        ->and($response->json('data.ai.models_available'))->toBe(0)
        ->and($response->json('data.ai.all_cooling_down'))->toBeTrue()
        ->and($response->json('data.automation.paused'))->toBeFalse();
});

test('AI usage reports totals, failure and fallback rates per provider and feature', function () {
    AiUsageLog::factory()->count(2)->create(['provider' => 'freellmapi', 'model' => 'auto', 'attempt' => 1]);
    AiUsageLog::factory()->failed()->create(['provider' => 'freellmapi', 'model' => 'auto', 'attempt' => 1, 'error' => 'HTTP 429']);
    AiUsageLog::factory()->create(['provider' => 'ollama', 'model' => 'glm', 'attempt' => 2]);
    AiUsageLog::factory()->create(['created_at' => now()->subDays(20)]);

    $response = signedReport($this, $this->endpoint, 'ai-usage', ['days' => 7])->assertOk();

    expect($response->json('data.totals.calls'))->toBe(4)
        ->and($response->json('data.totals.failed'))->toBe(1)
        ->and($response->json('data.totals.failure_rate'))->toEqual(25)
        ->and($response->json('data.totals.fallback_successes'))->toBe(1)
        ->and($response->json('data.totals.fallback_rate'))->toEqual(33.3)
        ->and($response->json('data.by_provider.freellmapi.calls'))->toBe(3)
        ->and($response->json('data.by_model'))->toHaveKey('ollama/glm')
        ->and($response->json('data.by_feature.project_assistant.calls'))->toBe(4)
        ->and($response->json('data.top_errors.0'))->toBe(['error' => 'HTTP 429', 'count' => 1])
        ->and($response->json('data.budget.currency'))->toBe('USD');
});

test('stale leads lists overdue follow-ups and quiet open leads without personal data by default', function () {
    $overdue = Lead::factory()->create(['follow_up_at' => now()->subHour(), 'name' => 'Layla Hassan', 'created_at' => now()->subDays(10)]);
    $quiet = Lead::factory()->create(['created_at' => now()->subDays(6)]);
    $active = Lead::factory()->create(['created_at' => now()->subDays(6)]);
    LeadActivity::factory()->create(['lead_id' => $active->id, 'created_at' => now()->subDay()]);
    Lead::factory()->status(LeadStatus::Won)->create(['created_at' => now()->subDays(9)]);

    $response = signedReport($this, $this->endpoint, 'stale-leads', ['days' => 3])->assertOk();

    expect(collect($response->json('data.overdue_follow_ups'))->pluck('reference')->all())->toBe([$overdue->reference])
        ->and(collect($response->json('data.stale'))->pluck('reference')->all())->toBe([$quiet->reference])
        ->and($response->json('data.counts'))->toBe(['overdue_follow_ups' => 1, 'stale' => 1, 'open' => 3])
        ->and($response->json('data.stale.0.days_without_activity'))->toBe(6)
        ->and($response->json('data.overdue_follow_ups.0'))->not->toHaveKey('name');

    $this->endpoint->update(['include_personal_data' => true]);

    expect(signedReport($this, $this->endpoint, 'stale-leads')->json('data.overdue_follow_ups.0.name'))->toBe('Layla Hassan');
});

test('report requests are refused when unsigned, stale, replayed, paused or not a reports endpoint', function () {
    signedReport($this, $this->endpoint, 'platform-health', secret: 'whsec_wrong')->assertStatus(401)->assertJson(['error' => 'invalid_signature']);
    signedReport($this, $this->endpoint, 'platform-health', timestamp: now()->subMinutes(10)->getTimestamp())->assertStatus(401);

    signedReport($this, $this->endpoint, 'platform-health', delivery: 'exec-1')->assertOk();
    signedReport($this, $this->endpoint, 'platform-health', delivery: 'exec-1')->assertStatus(409)->assertJson(['error' => 'replayed']);

    signedReport($this, $this->endpoint, 'unknown-report')->assertNotFound()->assertJson(['error' => 'unknown_report']);
    signedReport($this, $this->endpoint, 'ai-usage', ['days' => 365])->assertStatus(422)->assertJson(['error' => 'validation_failed']);

    $createLead = AutomationWorkflow::factory()->inbound(AutomationAction::CreateLead, $this->admin)->create();
    signedReport($this, $createLead, 'platform-health')->assertNotFound();

    $this->endpoint->update(['is_enabled' => false]);
    signedReport($this, $this->endpoint, 'platform-health')->assertForbidden()->assertJson(['error' => 'disabled']);
    $this->endpoint->update(['is_enabled' => true]);

    app(KillSwitches::class)->set(KillSwitchKey::AutomationWebhooks, true, $this->admin);
    signedReport($this, $this->endpoint, 'platform-health')->assertStatus(503)->assertJson(['error' => 'paused']);
});

test('the acting staff member must still hold automation.manage', function () {
    $this->admin->update(['is_active' => false]);

    signedReport($this, $this->endpoint, 'platform-health')->assertForbidden()->assertJson(['error' => 'forbidden']);
});

test('a reports endpoint refuses inbound POST actions', function () {
    $body = json_encode(['report' => 'platform-health']);
    $timestamp = now()->getTimestamp();

    $this->call('POST', route('webhooks.n8n', $this->endpoint->key), server: [
        'HTTP_X_CODEFANZ_TIMESTAMP' => (string) $timestamp,
        'HTTP_X_CODEFANZ_SIGNATURE' => app(WebhookSigner::class)->sign((string) $this->endpoint->secret, $timestamp, $body),
        'HTTP_X_CODEFANZ_DELIVERY' => 'post-1',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ], content: $body)->assertForbidden()->assertJson(['error' => 'forbidden']);
});
