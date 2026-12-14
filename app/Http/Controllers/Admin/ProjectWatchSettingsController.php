<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectWatchNotifyMode;
use App\Enums\WatchedProjectStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateProjectWatchSettingsRequest;
use App\Mail\NewWatchedProjects;
use App\Models\WatchedProject;
use App\Services\AuditLogger;
use App\Services\ProjectWatch\FirebasePush;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Mostaql watch → Settings (project_watch.manage): recipients, notification mode, keywords, budget, AI, the watcher
 * connection (ingest URL, secret rotation, interval) and its health, a test email, and Firebase push (keys, this
 * device's token, test push).
 */
class ProjectWatchSettingsController extends Controller
{
    public function edit(ProjectWatchSettings $settings, FirebasePush $push): View
    {
        $keywords = collect($settings->keywords())->map(fn (int $weight, string $term): string => $term.': '.$weight)->implode("\n");

        return view('admin.project-watch.settings', [
            'settings' => $settings->snapshot(),
            'exampleSlots' => ProjectWatchSettings::PROPOSAL_EXAMPLE_SLOTS,
            'keywordsText' => $keywords,
            'effectiveRecipients' => $settings->recipients(),
            'modes' => ProjectWatchNotifyMode::options(),
            'hasSecret' => $settings->secret() !== null,
            'maskedSecret' => ($secret = $settings->secret()) !== null ? '••••'.mb_substr($secret, -4) : null,
            'health' => $settings->health(),
            'alive' => $settings->watcherIsAlive(),
            'projectsToday' => WatchedProject::query()->where('created_at', '>=', now()->startOfDay())->count(),
            'ingestUrl' => route('webhooks.mostaql.projects'),
            'heartbeatUrl' => route('webhooks.mostaql.heartbeat'),
            'interval' => (int) config('codefanz.project_watch.suggested_interval_seconds', 60),
            'mailer' => (string) config('mail.default'),
            'firebase' => $push->storedWebConfig(),
            'firebaseWebConfig' => $push->webConfig(),
            'firebaseReady' => $push->isConfigured(),
            'firebaseServiceAccount' => $push->serviceAccount()->clientEmail(),
            'pushDevices' => $push->devices(),
            'firebaseMissing' => $push->missing(),
        ]);
    }

    public function update(UpdateProjectWatchSettingsRequest $request, ProjectWatchSettings $settings, FirebasePush $push, AuditLogger $audit): RedirectResponse
    {
        $before = $this->auditable($settings);
        $settings->save($request->settingsData(), $request->user());
        $push->save($request->firebaseData(), $request->user());

        $audit->record(operation: 'project_watch.settings_updated', user: $request->user(), before: $before, after: $this->auditable($settings));

        return to_route('admin.project-watch.settings')->with('toast', __('Mostaql watch settings saved.'));
    }

    public function rotateSecret(Request $request, ProjectWatchSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $secret = $settings->rotateSecret($request->user());

        $audit->record(operation: 'project_watch.secret_rotated', user: $request->user());

        return to_route('admin.project-watch.settings')
            ->with('watcher_secret', $secret)
            ->with('toast', __('New watcher secret created. Copy it into tools/mostaql-watcher/.env now: it is shown only once.'));
    }

    public function testEmail(Request $request, ProjectWatchSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $recipients = $settings->recipients();

        if ($recipients === []) {
            return back()->with('toast', __('Add at least one notification email first.'));
        }

        $project = WatchedProject::query()->latest('id')->first() ?? new WatchedProject([
            'title' => __('Sample project: Laravel dashboard with a Flutter app'),
            'url' => (string) config('codefanz.project_watch.source_url'),
            'brief' => __('This sample shows how new projects will look once the watcher delivers them.'),
            'budget_min' => 250,
            'budget_max' => 500,
            'currency' => 'USD',
            'bids_count' => 3,
            'skills' => ['Laravel', 'Flutter'],
            'keyword_score' => 60,
            'keyword_matches' => ['matched' => ['laravel', 'flutter']],
            'status' => WatchedProjectStatus::New,
        ]);

        try {
            Mail::to($recipients)->sendNow((new NewWatchedProjects(new Collection([$project]), isTest: true))->locale($settings->emailLocale()));
        } catch (Throwable $exception) {
            report($exception);
            $audit->record(operation: 'project_watch.test_email', user: $request->user(), after: ['error' => mb_substr($exception->getMessage(), 0, 200)], result: 'failure');

            return back()->with('toast', __('The test email could not be sent: :error', ['error' => mb_substr($exception->getMessage(), 0, 200)]));
        }

        $audit->record(operation: 'project_watch.test_email', user: $request->user(), after: ['recipients' => count($recipients)]);

        return back()->with('toast', __('Test email sent to :recipients.', ['recipients' => implode(', ', $recipients)]));
    }

    /**
     * Saves the FCM token of the browser or phone that pressed "Enable on this device".
     */
    public function storePushDevice(Request $request, FirebasePush $push, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate(['token' => ['required', 'string', 'max:4096', 'regex:/^[A-Za-z0-9_:\-]+$/']]);
        $push->addDevice($validated['token'], (string) $request->userAgent());

        $audit->record(operation: 'project_watch.push_device_added', user: $request->user());

        return response()->json(['message' => __('Push notifications are on for this device.')]);
    }

    public function destroyPushDevices(Request $request, FirebasePush $push, AuditLogger $audit): RedirectResponse
    {
        $push->forgetDevices();

        $audit->record(operation: 'project_watch.push_devices_removed', user: $request->user());

        return back()->with('toast', __('All devices were removed. Enable push again on each device you want.'));
    }

    public function testPush(Request $request, FirebasePush $push, AuditLogger $audit): RedirectResponse
    {
        if (! $push->isConfigured() || $push->devices() === []) {
            return back()->with('toast', __('Save the Firebase keys and enable push on a device first.'));
        }

        $project = WatchedProject::query()->latest('id')->first();
        $sent = $push->send(
            $project?->title ?? __('Mostaql watch'),
            __('Test notification: tap to open the project page.'),
            $project !== null ? route('admin.project-watch.projects.show', $project) : route('admin.project-watch.index'),
            'mostaql-test',
        );

        $audit->record(operation: 'project_watch.test_push', user: $request->user(), after: ['sent' => $sent], result: $sent > 0 ? 'success' : 'failure');

        return back()->with('toast', $sent > 0
            ? __('Test notification sent to :count device(s).', ['count' => $sent])
            : __('No device accepted the test notification. Check the Firebase keys and the error log.'));
    }

    /**
     * The audit entry names the past proposals instead of copying their text.
     *
     * @return array<string, mixed>
     */
    private function auditable(ProjectWatchSettings $settings): array
    {
        $snapshot = $settings->snapshot();
        $snapshot['proposal_examples'] = array_column($snapshot['proposal_examples'], 'title');

        return $snapshot;
    }
}
