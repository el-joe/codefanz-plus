<?php

namespace App\Services\ProjectWatch;

use App\Models\User;
use App\Models\WatchedProject;
use App\Services\Analytics\GoogleServiceAccount;
use App\Services\Settings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Browser / phone push for new Mostaql projects through Firebase Cloud Messaging (HTTP v1), stored in the settings
 * group "firebase": the web app config (public), the service account JSON (encrypted) and the FCM tokens of the
 * devices the owner enabled on Mostaql watch → Settings. Data-only messages; public/firebase-messaging-sw.js shows
 * them and opens the project's admin page when tapped. Sending never throws: a failed push must not undo the email.
 */
class FirebasePush
{
    public const GROUP = 'firebase';

    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public const WEB_KEYS = ['api_key', 'project_id', 'sender_id', 'app_id', 'vapid_key'];

    public const MAX_DEVICES = 20;

    /**
     * One push per project up to this many per delivery, then one summary push.
     */
    public const MAX_PUSHES_PER_DELIVERY = 10;

    public function __construct(private Settings $settings) {}

    /**
     * @return array{api_key: string, project_id: string, sender_id: string, app_id: string, vapid_key: string}|null
     */
    public function webConfig(): ?array
    {
        $config = [];

        foreach (self::WEB_KEYS as $key) {
            $value = $this->settings->get(self::GROUP, $key);

            if (! is_string($value) || trim($value) === '') {
                return null;
            }

            $config[$key] = trim($value);
        }

        return $config;
    }

    /**
     * @return array<string, string>
     */
    public function storedWebConfig(): array
    {
        return collect(self::WEB_KEYS)->mapWithKeys(fn (string $key): array => [$key => (string) $this->settings->get(self::GROUP, $key, '')])->all();
    }

    public function serviceAccount(): GoogleServiceAccount
    {
        return new GoogleServiceAccount($this->settings, self::GROUP, 'service_account_json');
    }

    /**
     * Labels of the settings still empty, for the settings page.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $labels = ['api_key' => __('API key'), 'project_id' => __('Project ID'), 'sender_id' => __('Messaging sender ID'), 'app_id' => __('App ID'), 'vapid_key' => __('Web push certificate (VAPID key)')];
        $missing = array_values(array_intersect_key($labels, array_filter($this->storedWebConfig(), fn (string $value): bool => trim($value) === '')));

        return $this->serviceAccount()->isConfigured() ? $missing : [...$missing, __('Service account JSON')];
    }

    public function isConfigured(): bool
    {
        return $this->webConfig() !== null && $this->serviceAccount()->isConfigured();
    }

    /**
     * @param  array<string, mixed>  $data  web keys, plus service_account_json (null keeps the saved one)
     */
    public function save(array $data, User $user): void
    {
        foreach (self::WEB_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $this->settings->set(self::GROUP, $key, trim((string) $data[$key]), user: $user);
            }
        }

        if (filled($data['service_account_json'] ?? null)) {
            $this->serviceAccount()->forgetTokens();
            $this->settings->set(self::GROUP, 'service_account_json', (string) $data['service_account_json'], encrypted: true, user: $user);
        }
    }

    /**
     * @return list<array{token: string, label: string, added_at: string}>
     */
    public function devices(): array
    {
        return array_values(array_filter((array) $this->settings->get(self::GROUP, 'devices', []), fn ($device): bool => is_array($device) && is_string($device['token'] ?? null)));
    }

    public function addDevice(string $token, string $label): void
    {
        $devices = array_filter($this->devices(), fn (array $device): bool => $device['token'] !== $token);
        $devices[] = ['token' => $token, 'label' => Str::limit($label, 120, ''), 'added_at' => now()->toIso8601String()];

        // shortcut: devices live in one settings row, oldest dropped past MAX_DEVICES; move to a table if many users need push.
        $this->settings->set(self::GROUP, 'devices', array_slice(array_values($devices), -self::MAX_DEVICES));
    }

    public function forgetDevices(): void
    {
        $this->settings->forget(self::GROUP, 'devices');
    }

    /**
     * @param  Collection<int, WatchedProject>  $projects
     */
    public function notifyProjects(Collection $projects): void
    {
        if ($projects->isEmpty() || $this->devices() === [] || ! $this->isConfigured()) {
            return;
        }

        foreach ($projects->take(self::MAX_PUSHES_PER_DELIVERY) as $project) {
            $this->send($project->title, $this->summary($project), route('admin.project-watch.projects.show', $project), 'mostaql-'.$project->getKey());
        }

        $more = $projects->count() - self::MAX_PUSHES_PER_DELIVERY;

        if ($more > 0) {
            $this->send(__('Mostaql watch'), trans_choice(':count more new project|:count more new projects', $more), route('admin.project-watch.index'), 'mostaql-more');
        }
    }

    /**
     * Sends one push to every device; tokens FCM reports as gone are removed.
     *
     * @return int how many devices accepted it
     */
    public function send(string $title, string $body, string $url, string $tag): int
    {
        $config = $this->webConfig();

        if ($config === null) {
            return 0;
        }

        try {
            $accessToken = $this->serviceAccount()->accessToken([self::SCOPE]);
        } catch (Throwable $exception) {
            report($exception);

            return 0;
        }

        $sent = 0;
        $gone = [];

        foreach ($this->devices() as $device) {
            try {
                $response = Http::withToken($accessToken)->acceptJson()->timeout(10)->connectTimeout(5)
                    ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($config['project_id']).'/messages:send', ['message' => [
                        'token' => $device['token'],
                        // All values must be strings; the service worker builds the notification from them.
                        'data' => ['title' => Str::limit($title, 120), 'body' => Str::limit($body, 240), 'url' => $url, 'tag' => $tag],
                        'webpush' => ['headers' => ['Urgency' => 'high', 'TTL' => '86400']],
                    ]]);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($response->successful()) {
                $sent++;
            } elseif ($response->status() === 404 || collect((array) $response->json('error.details'))->contains(fn ($detail): bool => in_array($detail['errorCode'] ?? null, ['UNREGISTERED', 'INVALID_ARGUMENT'], true))) {
                $gone[] = $device['token'];
            } else {
                report(new \RuntimeException('FCM send failed: HTTP '.$response->status().' '.mb_substr((string) $response->json('error.message'), 0, 200)));
            }
        }

        if ($gone !== []) {
            $this->settings->set(self::GROUP, 'devices', array_values(array_filter($this->devices(), fn (array $device): bool => ! in_array($device['token'], $gone, true))));
        }

        return $sent;
    }

    private function summary(WatchedProject $project): string
    {
        $text = $project->ai_summary ?: Str::limit(Str::squish($project->bodyText()), 160);

        return collect([$project->budgetLabel(), $text])->filter()->implode(' · ');
    }
}
