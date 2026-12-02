<?php

namespace App\Http\Controllers;

use App\Actions\ProjectWatch\IngestWatchedProjects;
use App\Enums\KillSwitchKey;
use App\Services\Automation\WebhookSigner;
use App\Services\KillSwitches;
use App\Services\ProjectWatch\ProjectWatchSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Endpoints for the Mostaql watcher (tools/mostaql-watcher):
 *  - POST /webhooks/mostaql/projects   a batch of projects, upserted by Mostaql id; answers which were new.
 *  - POST /webhooks/mostaql/heartbeat  the watcher's status after every cycle (shown on the settings page).
 * Both are signed like the n8n endpoints (WebhookSigner): X-CodeFanz-Timestamp (unix seconds, within the tolerance),
 * X-CodeFanz-Signature "sha256=" HMAC-SHA256 of "{timestamp}.{raw body}" with the secret from Mostaql watch →
 * Settings, and X-CodeFanz-Delivery, a unique id that is refused when reused (replay protection).
 */
class MostaqlWatcherController extends Controller
{
    public function __construct(private WebhookSigner $signer, private ProjectWatchSettings $settings, private KillSwitches $killSwitches) {}

    public function projects(Request $request, IngestWatchedProjects $ingest): JsonResponse
    {
        if (($error = $this->verify($request)) !== null) {
            return $error;
        }

        try {
            $data = Validator::make((array) json_decode($request->getContent(), true), [
                'projects' => ['present', 'array', 'max:'.(int) config('codefanz.project_watch.max_projects_per_request', 50)],
                'projects.*.id' => ['required', 'integer', 'min:1'],
                'projects.*.url' => ['required', 'string', 'max:500', 'regex:#^https://(www\.)?mostaql\.com/project/\d+#'],
                'projects.*.title' => ['required', 'string', 'max:500'],
                'projects.*.brief' => ['nullable', 'string', 'max:10000'],
                'projects.*.description' => ['nullable', 'string', 'max:100000'],
                'projects.*.client_name' => ['nullable', 'string', 'max:255'],
                'projects.*.category' => ['nullable', 'string', 'max:255'],
                'projects.*.published_at' => ['nullable', 'string', 'max:40'],
                'projects.*.bids_count' => ['nullable', 'integer', 'min:0'],
                'projects.*.budget_min' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
                'projects.*.budget_max' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
                'projects.*.currency' => ['nullable', 'string', 'size:3'],
                'projects.*.duration' => ['nullable', 'string', 'max:100'],
                'projects.*.skills' => ['nullable', 'array', 'max:50'],
                'projects.*.skills.*' => ['string', 'max:120'],
                'projects.*.raw' => ['nullable', 'array'],
            ])->validate();
        } catch (ValidationException $exception) {
            return new JsonResponse(['error' => 'validation_failed', 'errors' => $exception->errors()], 422);
        }

        $result = $ingest->handle(array_values($data['projects']));

        return new JsonResponse(['status' => 'ok', ...$result]);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        if (($error = $this->verify($request)) !== null) {
            return $error;
        }

        $input = (array) json_decode($request->getContent(), true);
        $error = isset($input['last_error']) && is_string($input['last_error']) && trim($input['last_error']) !== '' ? mb_substr(trim($input['last_error']), 0, 500) : null;
        $cycle = array_intersect_key((array) ($input['cycle'] ?? []), array_flip(['found', 'new', 'delivered', 'pending', 'duration_ms', 'http_status', 'detail_fetches', 'finished_at']));

        $this->settings->recordHealth([
            'last_heartbeat_at' => now()->toIso8601String(),
            'status' => mb_substr((string) ($input['status'] ?? 'ok'), 0, 20),
            'version' => mb_substr((string) ($input['version'] ?? ''), 0, 20) ?: null,
            'mode' => mb_substr((string) ($input['mode'] ?? ''), 0, 20) ?: null,
            'interval' => isset($input['interval']) && is_numeric($input['interval']) ? (int) $input['interval'] : null,
            'last_cycle' => array_map(fn ($value) => is_scalar($value) ? $value : null, $cycle),
            ...($error !== null ? ['last_error' => $error, 'last_error_at' => now()->toIso8601String()] : []),
        ]);

        return new JsonResponse(['status' => 'ok', 'server_time' => now()->toIso8601String()]);
    }

    /**
     * Shared checks, cheapest first: switched on, configured, body size, fresh timestamp, signature, unused delivery id.
     */
    private function verify(Request $request): ?JsonResponse
    {
        if ($this->killSwitches->isActive(KillSwitchKey::ProjectWatchIngest)) {
            return $this->error('paused', 503);
        }

        $secret = $this->settings->secret();

        if ($secret === null) {
            return $this->error('not_configured', 503);
        }

        $body = $request->getContent();

        if (strlen($body) > (int) config('codefanz.project_watch.max_body_bytes', 1048576)) {
            return $this->error('too_large', 413);
        }

        $timestamp = (string) $request->header(WebhookSigner::HEADER_TIMESTAMP, '');
        $signature = (string) $request->header(WebhookSigner::HEADER_SIGNATURE, '');
        $delivery = trim((string) $request->header(WebhookSigner::HEADER_DELIVERY, ''));

        if (! $this->signer->isFresh($timestamp) || ! $this->signer->verify($secret, $timestamp, $body, $signature)) {
            return $this->error('invalid_signature', 401);
        }

        if ($delivery === '' || strlen($delivery) > 100 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $delivery)) {
            return $this->error('missing_delivery_id', 400);
        }

        // Kept twice the timestamp tolerance: an older replay already fails the freshness check.
        $ttl = 2 * (int) config('codefanz.automation.signature_tolerance_seconds', 300);

        if (! Cache::add('mostaql-watch:delivery:'.$delivery, true, $ttl)) {
            return $this->error('replayed', 409);
        }

        if (! is_array(json_decode($body, true))) {
            return $this->error('invalid_json', 400);
        }

        return null;
    }

    private function error(string $code, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code], $status);
    }
}
