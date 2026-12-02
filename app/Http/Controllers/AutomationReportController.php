<?php

namespace App\Http\Controllers;

use App\Enums\AutomationAction;
use App\Enums\AutomationDirection;
use App\Enums\AutomationReport;
use App\Enums\AutomationRunStatus;
use App\Enums\KillSwitchKey;
use App\Models\AutomationWorkflow;
use App\Models\User;
use App\Services\Automation\AutomationReports;
use App\Services\Automation\WebhookSigner;
use App\Services\KillSwitches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * GET /webhooks/n8n/{key}/reports/{report}: a read-only report for n8n. Only inbound endpoints whose action is
 * "read_reports" answer. Checks, cheapest first: endpoint exists and is enabled (kill switch "automation_webhooks"
 * pauses it), fresh X-CodeFanz-Timestamp, X-CodeFanz-Signature over "{timestamp}." (GET: the body is ignored and signed as empty) with the
 * endpoint's secret, an unused X-CodeFanz-Delivery id (replay protection), and an acting staff member who is still
 * active and holds automation.manage. Reads are not written to the run log (they would drown it); the endpoint's
 * last run time and status are updated.
 */
class AutomationReportController extends Controller
{
    public function __invoke(Request $request, string $key, string $report, WebhookSigner $signer, KillSwitches $killSwitches, AutomationReports $reports): JsonResponse
    {
        $workflow = AutomationWorkflow::query()
            ->where('key', $key)
            ->where('direction', AutomationDirection::Inbound)
            ->where('action', AutomationAction::ReadReports)
            ->with('actingUser')
            ->first();

        if ($workflow === null) {
            return $this->error('not_found', 404);
        }

        if ($killSwitches->isActive(KillSwitchKey::AutomationWebhooks)) {
            return $this->error('paused', 503);
        }

        if (! $workflow->is_enabled) {
            return $this->error('disabled', 403);
        }

        $timestamp = (string) $request->header(WebhookSigner::HEADER_TIMESTAMP, '');
        $signature = (string) $request->header(WebhookSigner::HEADER_SIGNATURE, '');
        $delivery = trim((string) $request->header(WebhookSigner::HEADER_DELIVERY, ''));

        if (! $signer->isFresh($timestamp) || ! $signer->verify((string) $workflow->secret, $timestamp, '', $signature)) {
            return $this->error('invalid_signature', 401);
        }

        if ($delivery === '' || strlen($delivery) > 100 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $delivery)) {
            return $this->error('missing_delivery_id', 400);
        }

        // Kept twice the timestamp tolerance: an older replay already fails the freshness check.
        if (! Cache::add('automation-report:delivery:'.$workflow->id.':'.$delivery, true, 2 * (int) config('codefanz.automation.signature_tolerance_seconds', 300))) {
            return $this->error('replayed', 409);
        }

        $user = $workflow->actingUser;

        if (! $user instanceof User || ! $user->is_active || ! $user->can(AutomationAction::ReadReports->permission()->value)) {
            return $this->error('forbidden', 403);
        }

        $type = AutomationReport::tryFrom($report);

        if ($type === null) {
            return $this->error('unknown_report', 404);
        }

        try {
            $options = Validator::make($request->query(), $reports->rules($type))->validate();
        } catch (ValidationException $exception) {
            return new JsonResponse(['error' => 'validation_failed', 'errors' => $exception->errors()], 422);
        }

        $data = $reports->build($type, $options, $workflow->include_personal_data);

        $workflow->forceFill(['last_run_at' => now(), 'last_status' => AutomationRunStatus::Succeeded])->save();

        return new JsonResponse(['status' => 'ok', 'data' => $data], 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function error(string $code, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code], $status);
    }
}
