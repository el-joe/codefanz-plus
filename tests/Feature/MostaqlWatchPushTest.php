<?php

use App\Enums\Role;
use App\Jobs\ProcessNewWatchedProjects;
use App\Models\User;
use App\Models\WatchedProject;
use App\Services\ProjectWatch\FirebasePush;
use App\Services\ProjectWatch\ProjectWatchSettings;
use App\Services\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->owner = User::factory()->role(Role::SalesManager)->withConfirmedTwoFactor()->create();
});

function firebaseSettingsPayload(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $privateKey);

    return [
        'email_locale' => 'ar', 'notify_mode' => 'all', 'match_score' => '20', 'ai_threshold' => '20',
        'firebase' => [
            'api_key' => 'AIzaTest', 'project_id' => 'codefanz-push', 'sender_id' => '1234567890', 'app_id' => '1:1234567890:web:abc',
            'vapid_key' => 'BPublicVapidKey',
            'service_account_json' => json_encode(['type' => 'service_account', 'client_email' => 'push@codefanz-push.iam.gserviceaccount.com', 'private_key' => $privateKey]),
        ],
    ];
}

test('the owner saves the Firebase keys, registers a device and gets a push for a new project that opens its admin page', function () {
    $this->actingAs($this->owner)->put(route('admin.project-watch.settings.update'), firebaseSettingsPayload())->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->postJson(route('admin.project-watch.settings.push-devices.store'), ['token' => 'device-token:1'])->assertOk();
    $this->actingAs($this->owner)->postJson(route('admin.project-watch.settings.push-devices.store'), ['token' => 'bad token <script>'])->assertUnprocessable();

    $push = app(FirebasePush::class);
    expect($push->isConfigured())->toBeTrue()->and(array_column($push->devices(), 'token'))->toBe(['device-token:1']);

    // Saving again without a service account keeps the saved one.
    $payload = firebaseSettingsPayload();
    $payload['firebase']['service_account_json'] = '';
    $this->actingAs($this->owner)->put(route('admin.project-watch.settings.update'), $payload)->assertSessionHasNoErrors();
    expect($push->serviceAccount()->clientEmail())->toBe('push@codefanz-push.iam.gserviceaccount.com');

    $this->actingAs($this->owner)->get(route('admin.project-watch.settings'))->assertOk()->assertSee('data-push-enable', false)->assertDontSee('PRIVATE KEY')
        ->assertSee('push@codefanz-push.iam.gserviceaccount.com')->assertDontSee(__('Still missing: :fields', ['fields' => '']));

    // Only the service account saved: the page says it is saved and names what is still missing.
    app(Settings::class)->set(FirebasePush::GROUP, 'vapid_key', '');
    $this->actingAs($this->owner)->get(route('admin.project-watch.settings'))->assertSee(__('Saved'))->assertSee(__('Still missing: :fields', ['fields' => __('Web push certificate (VAPID key)')]));
    app(Settings::class)->set(FirebasePush::GROUP, 'vapid_key', 'BPublicVapidKey');

    Mail::fake();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/codefanz-push/messages/1']),
    ]);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'recipients', ['me@example.test']);
    app(Settings::class)->set(ProjectWatchSettings::GROUP, 'ai_enabled', false);
    $project = WatchedProject::factory()->create(['title' => 'تطبيق Laravel']);

    ProcessNewWatchedProjects::dispatchSync([$project->id]);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/codefanz-push/messages:send'
        && $request->hasHeader('Authorization', 'Bearer ya29.test')
        && $request['message']['token'] === 'device-token:1'
        && $request['message']['data']['title'] === 'تطبيق Laravel'
        && $request['message']['data']['url'] === route('admin.project-watch.projects.show', $project));
    Mail::assertQueuedCount(1);
    expect($project->fresh()->notified_at)->not->toBeNull();
});

test('a device FCM no longer knows is removed, and an invalid service account is rejected', function () {
    $this->actingAs($this->owner)->put(route('admin.project-watch.settings.update'), firebaseSettingsPayload())->assertSessionHasNoErrors();
    $push = app(FirebasePush::class);
    $push->addDevice('old-token', 'Chrome');
    $push->addDevice('live-token', 'Android');

    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => fn (Request $request) => $request['message']['token'] === 'old-token'
            ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
            : Http::response(['name' => 'ok']),
    ]);

    expect($push->send('Test', 'Body', route('admin.project-watch.index'), 'mostaql-test'))->toBe(1)
        ->and(array_column($push->devices(), 'token'))->toBe(['live-token']);

    $payload = firebaseSettingsPayload();
    $payload['firebase']['service_account_json'] = '{"client_email":"x@y.z"}';
    $this->actingAs($this->owner)->put(route('admin.project-watch.settings.update'), $payload)->assertSessionHasErrors('firebase.service_account_json');
});

test('the project page offers a copy of all its details', function () {
    $project = WatchedProject::factory()->create(['title' => 'Flutter app', 'client_name' => 'Ahmed']);

    $this->actingAs($this->owner)->get(route('admin.project-watch.projects.show', $project))
        ->assertOk()
        ->assertSee('data-copy-details', false)
        ->assertSee(e($project->url), false);
});
