<?php

/**
 * Creates (first run) or updates + ROTATES (later runs) the four CodeFanz automation workflows n8n needs, through the app's
 * own SaveAutomationWorkflow action — the same code path as Admin → n8n integrations. Writes the new secrets and URLs to
 * the given JSON file (0600) and prints NOTHING secret. Usage (run by n8n/provision.sh):
 *   php n8n/bin/provision-codefanz.php <laravel_base_path> <out_json> <n8n_webhook_base_url>
 *
 *   outbound "n8n: Mostaql new project"         project_watch.new_project              → {base}webhook/codefanz-mostaql-project
 *   outbound "n8n: Sales & support events"      lead.created, lead.status_changed,
 *                                               payment.succeeded, ticket.opened       → {base}webhook/codefanz-sales-events
 *   inbound  "n8n: reports (read-only)"         read_reports   (GET /webhooks/n8n/{key}/reports/{report})
 *   inbound  "n8n: add lead note"               add_lead_note  (POST /webhooks/n8n/{key})
 *
 * Inbound endpoints act as CODEFANZ_N8N_ACTING_USER_EMAIL when set, else the first active staff member holding both
 * automation.manage and leads.manage. Old secrets stop working immediately.
 */

use App\Actions\Automation\SaveAutomationWorkflow;
use App\Enums\AutomationAction;
use App\Enums\AutomationDirection;
use App\Enums\AutomationEvent;
use App\Enums\Permission;
use App\Models\AutomationWorkflow;
use App\Models\User;
use App\Services\Security\OutboundUrlGuard;
use Illuminate\Contracts\Console\Kernel;

[$self, $base, $out, $webhookBase] = array_pad($argv, 4, null);
if (! $base || ! $out || ! $webhookBase) {
    fwrite(STDERR, "usage: php provision-codefanz.php <laravel_base_path> <out_json> <n8n_webhook_base_url>\n");
    exit(2);
}
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$webhookBase = rtrim($webhookBase, '/').'/';
$email = getenv('CODEFANZ_N8N_ACTING_USER_EMAIL') ?: null;
$user = $email
    ? User::query()->where('email', $email)->where('is_active', true)->first()
    : User::query()->where('is_active', true)->orderBy('id')->get()
        ->first(fn (User $user): bool => $user->can(Permission::AutomationManage->value) && $user->can(Permission::LeadsManage->value));
if (! $user instanceof User) {
    fwrite(STDERR, "no active staff member with automation.manage + leads.manage found (set CODEFANZ_N8N_ACTING_USER_EMAIL)\n");
    exit(1);
}

$definitions = [
    'mostaql' => ['name' => 'n8n: Mostaql new project', 'direction' => AutomationDirection::Outbound->value,
        'url' => $webhookBase.'webhook/codefanz-mostaql-project', 'events' => [AutomationEvent::ProjectWatchNewProject->value]],
    'sales' => ['name' => 'n8n: Sales & support events', 'direction' => AutomationDirection::Outbound->value,
        'url' => $webhookBase.'webhook/codefanz-sales-events',
        'events' => [AutomationEvent::LeadCreated->value, AutomationEvent::LeadStatusChanged->value, AutomationEvent::PaymentSucceeded->value, AutomationEvent::TicketOpened->value]],
    'reports' => ['name' => 'n8n: reports (read-only)', 'direction' => AutomationDirection::Inbound->value, 'action' => AutomationAction::ReadReports->value],
    'lead_note' => ['name' => 'n8n: add lead note', 'direction' => AutomationDirection::Inbound->value, 'action' => AutomationAction::AddLeadNote->value],
];

$save = $app->make(SaveAutomationWorkflow::class);
$result = ['acting_user_id' => $user->id];
$guard = $app->make(OutboundUrlGuard::class);

foreach ($definitions as $slot => $definition) {
    $inbound = $definition['direction'] === AutomationDirection::Inbound->value;
    $data = [
        'name' => $definition['name'],
        'direction' => $definition['direction'],
        'url' => $definition['url'] ?? null,
        'events' => $definition['events'] ?? null,
        'action' => $definition['action'] ?? null,
        'acts_as_user_id' => $inbound ? $user->id : null,
        'include_personal_data' => false,
        'is_enabled' => true,
    ];
    $existing = AutomationWorkflow::query()->where('name', $definition['name'])->where('direction', $definition['direction'])->first();

    if ($existing) {
        [$workflow] = $save->handle($existing, $data, $user);
        $secret = $save->rotateSecret($workflow, $user);
        $action = 'updated + secret rotated';
    } else {
        [$workflow, $secret] = $save->handle(null, $data, $user);
        $action = 'created';
    }

    $result[$slot] = [
        'id' => $workflow->id,
        'key' => $workflow->key,
        'secret' => $secret,
        'endpoint' => $inbound ? route('webhooks.n8n', $workflow->key) : $workflow->url,
    ];
    echo "workflow #{$workflow->id} \"{$definition['name']}\" ({$definition['direction']}) {$action}\n";

    if (! $inbound && ! $guard->isAllowed((string) $workflow->url)) {
        echo "  WARNING: {$workflow->url} is a private address — deliveries are refused until ALLOW_PRIVATE_OUTBOUND=true (local only) is set in Laravel's .env\n";
    }
}

umask(0077);
file_put_contents($out, json_encode($result, JSON_UNESCAPED_SLASHES));
chmod($out, 0600);
echo "acting staff member #{$user->id}; secrets written to {$out} (0600)\n";
