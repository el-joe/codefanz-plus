<?php

use App\Enums\LeadSource;
use App\Enums\Role;
use App\Enums\WatchedProjectStatus;
use App\Mail\NewWatchedProjects;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\ProjectWatch\ProjectWatchSettings;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->sales = User::factory()->role(Role::SalesManager)->withConfirmedTwoFactor()->create();
});

test('the Mostaql watch pages need project_watch permissions', function () {
    $project = WatchedProject::factory()->create();
    $this->get(route('admin.project-watch.index'))->assertRedirect(route('login'));

    $support = User::factory()->role(Role::SupportAgent)->withConfirmedTwoFactor()->create();
    $this->actingAs($support)->get(route('admin.project-watch.index'))->assertForbidden();
    $this->actingAs($support)->get(route('admin.project-watch.projects.show', $project))->assertForbidden();
    $this->actingAs($support)->get(route('admin.project-watch.settings'))->assertForbidden();
    $this->actingAs($support)->post(route('admin.project-watch.settings.secret'))->assertForbidden();
    $this->actingAs($support)->post(route('admin.project-watch.projects.status', $project), ['status' => 'ignored'])->assertForbidden();

    expect($project->fresh()->status)->toBe(WatchedProjectStatus::New);
});

test('the inbox lists, filters and searches projects in English and Arabic', function () {
    WatchedProject::factory()->analyzed('apply', 90)->create(['title' => 'Laravel SaaS dashboard', 'keyword_score' => 60]);
    WatchedProject::factory()->create(['title' => 'تصميم شعار', 'keyword_score' => 0]);
    WatchedProject::factory()->create(['title' => 'Hidden ignored one', 'status' => WatchedProjectStatus::Ignored]);

    $this->actingAs($this->sales)->get(route('admin.project-watch.index'))
        ->assertOk()
        ->assertSee('Laravel SaaS dashboard')
        ->assertSee('تصميم شعار')
        ->assertDontSee('Hidden ignored one')
        ->assertSee(__('Watcher offline'));

    $this->actingAs($this->sales)->get(route('admin.project-watch.index', ['verdict' => 'apply']))
        ->assertOk()->assertSee('Laravel SaaS dashboard')->assertDontSee('تصميم شعار');
    $this->actingAs($this->sales)->get(route('admin.project-watch.index', ['q' => 'شعار']))
        ->assertOk()->assertSee('تصميم شعار')->assertDontSee('Laravel SaaS dashboard');
    $this->actingAs($this->sales)->get(route('admin.project-watch.index', ['min_score' => 50]))
        ->assertOk()->assertSee('Laravel SaaS dashboard')->assertDontSee('تصميم شعار');

    $this->sales->update(['locale' => 'ar']);
    $this->actingAs($this->sales)->withSession(['locale' => 'ar'])->get(route('admin.project-watch.index'))
        ->assertOk()->assertSee('dir="rtl"', false)->assertSee('مراقبة مستقل');
});

test('opening a new project marks it seen and shows the analysis and proposal', function () {
    $project = WatchedProject::factory()->analyzed()->create(['title' => 'Flutter delivery app']);

    $this->actingAs($this->sales)->get(route('admin.project-watch.projects.show', $project))
        ->assertOk()
        ->assertSee('Flutter delivery app')
        ->assertSee('مشروع مناسب لخبراتنا.')
        ->assertSee('مرحباً، يسعدني العمل على مشروعك.')
        ->assertSee('$400');

    expect($project->fresh()->status)->toBe(WatchedProjectStatus::Seen);
});

test('staff change the status, edit the proposal and convert the project to a lead', function () {
    $project = WatchedProject::factory()->analyzed()->create(['client_name' => 'Sara K.']);

    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.status', $project), ['status' => 'shortlisted'])->assertRedirect();
    expect($project->fresh()->status)->toBe(WatchedProjectStatus::Shortlisted);

    $this->actingAs($this->sales)->put(route('admin.project-watch.projects.proposal.update', $project), ['proposal' => 'نص معدل', 'proposal_locale' => 'ar'])->assertRedirect();
    expect($project->fresh()->proposal)->toBe('نص معدل')->and($project->fresh()->proposal_updated_at)->not->toBeNull();

    $this->actingAs($this->sales)->post(route('admin.project-watch.projects.convert', $project), [
        'name' => 'Sara K.', 'email' => 'mostaql-1@project-watch.invalid', 'preferred_locale' => 'ar',
    ])->assertRedirect();

    $lead = Lead::query()->sole();
    expect($lead->source)->toBe(LeadSource::ProjectWatch)
        ->and($lead->estimated_value_minor)->toBe(50000)
        ->and($project->fresh()->lead_id)->toBe($lead->id)
        ->and($project->fresh()->status)->toBe(WatchedProjectStatus::Applied)
        ->and(AuditLog::query()->where('operation', 'project_watch.converted_to_lead')->exists())->toBeTrue();
});

test('settings are saved from the form, including weighted keywords and recipients', function () {
    $this->actingAs($this->sales)->get(route('admin.project-watch.settings'))
        ->assertOk()
        ->assertSee(route('webhooks.mostaql.projects'))
        ->assertSee(__('Not created yet'))
        ->assertSee('Laravel, PHP, Vue, Flutter, n8n automation, AI integrations');

    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), [
        'recipients' => 'Me@Example.test, team@example.test',
        'email_locale' => 'en',
        'notify_mode' => 'ai',
        'batch_emails' => '0',
        'keywords' => "laravel: 40\nفلاتر: 30, vue",
        'excludes' => 'wordpress، unity',
        'min_budget' => '200',
        'match_score' => '25',
        'ai_enabled' => '1',
        'ai_threshold' => '30',
        'ai_instructions' => 'Laravel + Flutter freelancer',
    ])->assertRedirect(route('admin.project-watch.settings'))->assertSessionHasNoErrors();

    $settings = app(ProjectWatchSettings::class);
    expect($settings->recipients())->toBe(['me@example.test', 'team@example.test'])
        ->and($settings->keywords())->toBe(['laravel' => 40, 'فلاتر' => 30, 'vue' => 10])
        ->and($settings->excludes())->toBe(['wordpress', 'unity'])
        ->and($settings->notifyMode()->value)->toBe('ai')
        ->and($settings->batchEmails())->toBeFalse()
        ->and($settings->minBudget())->toBe(200)
        ->and($settings->aiThreshold())->toBe(30)
        ->and($settings->aiInstructions())->toBe('Laravel + Flutter freelancer');

    $this->actingAs($this->sales)->put(route('admin.project-watch.settings.update'), [
        'recipients' => 'not-an-email', 'email_locale' => 'ar', 'notify_mode' => 'all', 'keywords' => 'laravel: 500', 'match_score' => '10', 'ai_threshold' => '0',
    ])->assertSessionHasErrors(['recipients', 'keywords']);
});

test('the secret is generated once, stored encrypted and shown a single time', function () {
    $this->actingAs($this->sales)->post(route('admin.project-watch.settings.secret'))
        ->assertRedirect(route('admin.project-watch.settings'))
        ->assertSessionHas('watcher_secret');

    $secret = app(ProjectWatchSettings::class)->secret();
    expect($secret)->toStartWith('mqw_')
        ->and(DB::table('settings')->where('key', 'ingest_secret')->value('value'))->not->toContain($secret)
        ->and(json_encode(AuditLog::query()->where('operation', 'project_watch.secret_rotated')->sole()->after))->not->toContain($secret);

    // Shown on the page the rotation redirects to, then never again.
    $this->actingAs($this->sales)->get(route('admin.project-watch.settings'))->assertOk()->assertSee($secret);
    $this->actingAs($this->sales)->get(route('admin.project-watch.settings'))->assertOk()->assertSee('••••'.substr($secret, -4))->assertDontSee($secret);
});

test('a test email is sent to the recipients in the chosen language', function () {
    Mail::fake();
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'recipients', ['me@example.test']);

    $this->actingAs($this->sales)->post(route('admin.project-watch.settings.test-email'))->assertRedirect()->assertSessionHas('toast');

    Mail::assertSent(NewWatchedProjects::class, fn (NewWatchedProjects $mail): bool => $mail->hasTo('me@example.test') && $mail->isTest && $mail->locale === 'ar');
});
