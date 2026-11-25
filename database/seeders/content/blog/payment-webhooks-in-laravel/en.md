Most lost orders in online stores are not caused by a gateway outage. They happen because the application trusted the customer's browser to come back after payment, or because payment webhooks were processed twice, out of order, or not at all. Handling webhooks in Laravel correctly is mostly a matter of discipline: verify, store, acknowledge, then process.

This article walks through a setup we consider a sensible baseline for any gateway: a route excluded from CSRF, signature verification, an events table that makes processing idempotent, a queued job, an order state machine built on a PHP enum, and a reconciliation job for the payments that slip through the cracks. The field names are illustrative; every provider has its own payload and signature scheme, so map them using your provider's documentation.

## Never trust the redirect alone

After paying, the customer is usually redirected back to a "thank you" URL. It is tempting to mark the order as paid there. Don't. The customer may close the tab, lose connectivity on a mobile network, or simply edit the query string. The redirect is a hint for the user interface; the source of truth is the signed server-to-server notification, or a status query you make to the provider's API.

On the return page, show "We are confirming your payment" and poll your own backend for the order status, which the webhook will update.

## Receiving the webhook

### The route and CSRF

Gateways cannot send your CSRF token, so the webhook route must be excluded from CSRF verification. In Laravel 11 and later this lives in `bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->validateCsrfTokens(except: ['webhooks/*']);
})
```

Then register a narrow route, restricted to the providers you actually support:

```php
use App\Http\Controllers\PaymentWebhookController;

Route::post('/webhooks/payments/{provider}', PaymentWebhookController::class)
    ->whereIn('provider', ['paymob', 'paytabs'])
    ->name('webhooks.payments');
```

### Verify the signature, store, respond

The controller should do as little as possible: verify the signature, store the raw event, dispatch a job and return a success response quickly. Gateways retry when you are slow or return an error, and long processing inside the request is how duplicates and timeouts begin.

The example below uses a generic HMAC-SHA256 over the raw body. Real providers differ in which header they use, which fields are signed and how they are concatenated, so treat this as the shape, not the recipe.

```php
public function __invoke(Request $request, string $provider): Response
{
    $payload = $request->getContent();
    $secret = (string) config("services.{$provider}.webhook_secret");
    $expected = hash_hmac('sha256', $payload, $secret);

    if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Signature'))) {
        abort(401);
    }

    $data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

    $event = PaymentEvent::createOrFirst(
        ['provider' => $provider, 'event_id' => $data['id']],
        ['payload' => $data],
    );

    if ($event->wasRecentlyCreated) {
        ProcessPaymentEvent::dispatch($event);
    }

    return response('OK', 200);
}
```

Two details matter. `hash_equals` compares in constant time, which avoids leaking information through timing. And `createOrFirst` relies on a unique index on `provider` and `event_id` in the `payment_events` table: if the same event arrives twice at the same moment, the database rejects the second insert and Laravel returns the existing row instead of creating a duplicate.

<aside data-callout="tip">

**Tip:** Store the raw payload before doing anything else. When something goes wrong in production, having the exact body the provider sent makes debugging and replaying events straightforward.

</aside>

## Processing in a queued job

### An order state machine

Orders should only move along allowed paths. A backed enum keeps those rules in one place:

```php
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Paid, self::Failed], true),
            self::Failed => $next === self::Paid,
            self::Paid => $next === self::Refunded,
            self::Refunded => false,
        };
    }
}
```

Cast the order's `status` column to `OrderStatus`, and every transition can ask the enum whether it is legal.

### The job

The job locks the order row, checks the amount and currency, and applies the transition only if it is allowed:

```php
public function handle(): void
{
    DB::transaction(function (): void {
        $data = $this->event->payload;
        $order = Order::whereKey($data['order_id'])->lockForUpdate()->firstOrFail();
        $next = match ($data['status']) {
            'succeeded' => OrderStatus::Paid,
            'failed' => OrderStatus::Failed,
            'refunded' => OrderStatus::Refunded,
            default => null,
        };

        if ($next === OrderStatus::Paid
            && ($data['amount'] !== $order->total_minor || $data['currency'] !== $order->currency)) {
            Log::warning('Payment amount mismatch', ['order' => $order->id, 'event' => $this->event->id]);
        } elseif ($next !== null && $order->status->canTransitionTo($next)) {
            $order->update(['status' => $next]);
        }

        $this->event->update(['processed_at' => now()]);
    });
}
```

Store amounts in minor units (piastres, halalas, fils) as integers so the comparison is exact. A mismatch should never mark an order as paid; flag it for a human instead.

## Duplicates and out-of-order events

The unique index handles exact duplicates. Out-of-order delivery is subtler. A "failed" notification for a first attempt may arrive after a "succeeded" one for a retry. Because `Paid` cannot transition back to `Failed`, the late event is simply recorded and ignored.

The harder case is an event that arrives too early, such as a refund for an order your system still sees as pending. Two reasonable options:

- Release the job back onto the queue with a delay and let it try again a few times before alerting someone.
- Treat any webhook as a trigger only, and fetch the current payment status from the provider's API before deciding. This is the most robust approach when the provider offers a reliable status endpoint.

## Reconciliation for stuck payments

Webhooks can still fail to arrive: a misconfigured URL, an expired TLS certificate, a deploy at the wrong moment. A scheduled job that looks for orders stuck in `pending` and asks the provider for their status closes that gap. In `routes/console.php`:

```php
use App\Jobs\ReconcilePendingPayments;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new ReconcilePendingPayments)->everyFifteenMinutes();
```

Inside the job, select pending orders older than a reasonable window, query the gateway through your own gateway interface, and apply the same state machine. Pair this with the provider's settlement reports so finance can reconcile what was paid against what reached the bank. Choosing a provider whose reports and status API are usable is part of [choosing a payment gateway](/en/blog/choosing-a-payment-gateway-egypt-gulf) in the first place.

## Logging without card data

Log event IDs, order IDs, statuses, amounts and timings. Never log full card numbers, CVV codes or full webhook headers that may contain secrets. If a provider's payload includes masked card details, keep them masked, and make sure your error tracker scrubs request bodies on the webhook route. Run the queue under a supervisor and monitor failed jobs, because a silently dead worker looks exactly like "the gateway stopped sending webhooks".

## Where to start

Begin with the events table and unique index, move processing into a job, and add the reconciliation schedule before launch rather than after the first missing order. If you would like help designing a payment integration or reviewing an existing one, our [API development](/en/services/api-development) team works on exactly this kind of problem, and you can [get in touch](/en/contact) any time.
