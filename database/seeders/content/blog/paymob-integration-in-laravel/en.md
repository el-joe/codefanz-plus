Paymob is one of the payment gateways we integrate most often for stores and platforms in Egypt, and the questions are always the same. Which API flow is current? How do you send the customer to pay? How do you know a callback really came from Paymob? And how do you stop a retried notification from marking an order paid twice?

This guide answers those questions for a Laravel 13 application. It covers creating a payment with the Intention API, redirect versus embedded checkout, verifying the HMAC on callbacks, turning callbacks into order states safely, test mode, refunds and going live. Field names and endpoints below match Paymob's developer documentation at the time of writing. Paymob updates its platform regularly, so check [developers.paymob.com](https://developers.paymob.com) before you ship. If you are still deciding on a provider, start with [choosing a payment gateway in Egypt and the Gulf](/en/blog/choosing-a-payment-gateway-egypt-gulf).

## How a Paymob payment works today

The current flow has three steps:

1. **Your server creates a payment intention** by calling `POST /v1/intention/` with the amount, currency, the payment methods to offer and your order reference. Paymob returns an intention ID and a `client_secret`.
2. **The customer pays** on Paymob's unified checkout, opened with your public key and that client secret, or in an embedded checkout on your own page.
3. **Paymob notifies your server** with a signed transaction callback, and redirects the customer back to your site.

<aside data-callout="info">

**Info:** Older tutorials describe a different flow: request an auth token, register an order, request a payment key, then open an iframe. That flow is no longer in Paymob's checkout documentation. Build new integrations on the Intention API.

</aside>

Paymob runs separate platforms per region, each with its own base URL: `https://accept.paymob.com` for Egypt, and `ksa.paymob.com`, `uae.paymob.com` and `oman.paymob.com` for the other markets. Test and live use the same base URL; your keys decide the mode.

## Credentials and configuration

From the Paymob dashboard you need:

- **Secret key** (`sk_test_...` or `sk_live_...`) for server calls. Never expose it to the browser or a mobile app.
- **Public key** (`pk_test_...` or `pk_live_...`) for opening the checkout.
- **Integration IDs**, one per payment method (cards, wallets and so on), listed separately for test and live.
- **HMAC secret**, used to verify callbacks.

Keep them in `.env` and read them through `config/services.php`, so switching to live is a configuration change, not a code change:

```php
// config/services.php
'paymob' => [
    'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
    'checkout_url' => env('PAYMOB_CHECKOUT_URL', 'https://eg.checkout.paymob.com'),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    'integration_ids' => array_map('intval', explode(',', (string) env('PAYMOB_INTEGRATION_IDS'))),
],
```

## Create a payment intention

A small service class keeps Paymob details out of your controllers. It sends the order to Paymob and returns the URL to redirect the customer to.

```php
<?php

namespace App\Payments\Paymob;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

class PaymobClient
{
    public function createCheckout(Order $order): string
    {
        $config = config('services.paymob');

        $intention = Http::withToken($config['secret_key'], 'Token')
            ->acceptJson()
            ->timeout(15)
            ->post("{$config['base_url']}/v1/intention/", [
                'amount' => $order->total_cents,
                'currency' => $order->currency,
                'payment_methods' => $config['integration_ids'],
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->name,
                    'amount' => $item->unit_price_cents,
                    'quantity' => $item->quantity,
                ])->all(),
                'billing_data' => [
                    'first_name' => $order->customer_first_name,
                    'last_name' => $order->customer_last_name,
                    'email' => $order->customer_email,
                    'phone_number' => $order->customer_phone,
                ],
                'special_reference' => $order->reference,
                'notification_url' => route('webhooks.paymob'),
                'redirection_url' => route('checkout.paymob.return'),
            ])
            ->throw()
            ->json();

        $order->update(['paymob_intention_id' => $intention['id']]);

        return $config['checkout_url'].'/?'.http_build_query([
            'publicKey' => $config['public_key'],
            'clientSecret' => $intention['client_secret'],
        ]);
    }
}
```

A few details matter here:

- **Amounts are in cents** (piastres for EGP). Store money as integers in minor units throughout your application, and never send a float.
- **The currency must match the integration IDs.** A mismatched or wrong ID returns an error, which is the most common failure in a first integration.
- **`special_reference` is your order reference.** It comes back in the callback as `merchant_order_id`, which is how you find the order again. Make it unique per attempt if customers can retry payment on the same order.
- **Billing data:** the docs require `phone_number`; send the fields the current docs mark as required for your payment methods.

## Redirect or embedded checkout?

The code above redirects to Paymob's unified checkout, which shows every method in `payment_methods` on a page hosted by Paymob. Each region has its own checkout host, such as `eg.checkout.paymob.com` for Egypt. This is the simplest option and keeps card data entirely off your servers, which keeps your PCI DSS scope small.

Paymob also offers an embedded checkout (called Pixel) that renders the payment form inside your page using the same client secret, and native SDKs for iOS, Android, Flutter and React Native. Choose embedded when the checkout page is a key part of your brand experience; choose redirect when you want to launch quickly. Either way, the server side below stays the same.

## Verify the HMAC on callbacks

Paymob sends two transaction callbacks:

- **Transaction processed callback:** a server-to-server `POST` with a JSON body to your `notification_url`. This is the source of truth.
- **Transaction response callback:** a `GET` redirect of the customer's browser to your `redirection_url`, with the result in the query string.

Both carry an `hmac` query parameter. To verify it, take the values of a fixed list of fields from the transaction, in a fixed order, concatenate them, and compute an HMAC-SHA512 with your HMAC secret. For the processed callback, the fields live inside the `obj` key of the body:

```php
<?php

namespace App\Payments\Paymob;

class PaymobHmac
{
    /** Order defined by Paymob's HMAC documentation for transaction callbacks. */
    private const FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
        'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
        'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
        'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    public static function isValid(array $transaction, string $hmac, string $secret): bool
    {
        $data = collect(self::FIELDS)
            ->map(fn (string $key) => self::toString(data_get($transaction, $key)))
            ->implode('');

        return $secret !== '' && hash_equals(hash_hmac('sha512', $data, $secret), strtolower($hmac));
    }

    private static function toString(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }
}
```

Note the field `error_occured` is spelled that way in Paymob's payload. The helper turns booleans into lowercase `true` and `false`; confirm that against a real test callback before you rely on it, because a single formatting difference makes every check fail. For the `GET` response callback, the same fields arrive as flat query parameters (`id` and `order` instead of nested keys); see Paymob's HMAC page for the exact mapping. Compare with `hash_equals`, never `===`, so the check runs in constant time.

<aside data-callout="warning">

**Warning:** Paymob's own docs say not to use the response callback to update order status. The customer's browser can be closed or the URL edited. Show "We are confirming your payment" on the return page and let the processed callback update the order.

</aside>

## Webhooks, idempotency and order states

Your callback endpoint should verify, store, acknowledge and then process in a queue. We cover that pattern in detail, with a CSRF exclusion, an events table and an enum state machine, in [handling payment webhooks in Laravel](/en/blog/payment-webhooks-in-laravel). The Paymob-specific parts are:

```php
public function __invoke(Request $request): Response
{
    $transaction = $request->json('obj', []);

    abort_unless(PaymobHmac::isValid(
        $transaction,
        (string) $request->query('hmac'),
        (string) config('services.paymob.hmac_secret'),
    ), 401);

    $event = PaymentEvent::createOrFirst(
        [
            'provider' => 'paymob',
            // The same transaction is re-sent after a refund or void, so its flags are part of the key.
            'event_id' => implode(':', [$transaction['id'], (int) $transaction['is_refunded'], (int) $transaction['is_voided']]),
        ],
        ['payload' => $request->json()->all()],
    );

    if ($event->wasRecentlyCreated) {
        ProcessPaymentEvent::dispatch($event);
    }

    return response('OK', 200);
}
```

In the queued job, find the order by `merchant_order_id`, which carries your `special_reference` (log one test callback to see where it sits in the payload), then check before you change anything:

- The amount and currency match the order. Never trust an amount you did not compare.
- `success` is true and `pending` is false before you mark the order paid. A pending transaction, common with wallets and cash methods, stays pending.
- `is_refunded` or `is_voided` move the order to refunded or cancelled, not back to paid.
- Transitions only move forward. A late "failed" callback must not overwrite a paid order.

Add a scheduled job that flags orders stuck in pending for too long, so someone checks them against the Paymob dashboard and a lost callback does not leave a paid customer without an order.

## Test mode

Switch the dashboard to test mode and you get test keys (`sk_test_...`, `pk_test_...`) and test integration IDs. Paymob publishes test card numbers and a test mobile wallet in its developer docs. Test at least:

- a successful card payment, a declined card and a 3-D Secure challenge,
- a wallet payment, which behaves differently from cards,
- a duplicate callback (replay the same request) and a callback with a tampered field, which must fail the HMAC check,
- a full refund and a partial refund.

Your callback URL must be reachable from the internet. In development, a tunnel to your local machine works; in staging, use the real HTTPS URL.

## Refunds and voids

Refunds and voids are server calls with the same secret key:

```php
Http::withToken(config('services.paymob.secret_key'), 'Token')
    ->post(config('services.paymob.base_url').'/api/acceptance/void_refund/refund', [
        'transaction_id' => $payment->provider_transaction_id,
        'amount_cents' => $amountInCents,
    ])
    ->throw();
```

Partial refunds are supported until the original amount is fully refunded. A void (`/api/acceptance/void_refund/void` with `transaction_id`) cancels a transaction before it settles. Paymob's docs note that refunds are not available for kiosk payments, so plan another route for those customers. After a refund or void, Paymob sends the parent transaction's callback again with `is_refunded` or `is_voided` set, which is why the event key above includes those flags. Store the transaction ID from the first successful callback; you need it for every refund.

## Going live

Paymob's integration checklist runs through paperwork validation, contract, risk approval, testing, a technical approval and then live credentials. Start the paperwork early; it usually takes longer than the code. On your side, before switching:

- Replace test keys, integration IDs and the HMAC secret with live values in `.env`, then run `php artisan config:cache`.
- Confirm the callback URL is HTTPS and excluded from CSRF.
- Make one small real payment and refund it.
- Watch the first day's callbacks and the stuck-orders report.

## Where to start

Create a test account, put the four credentials in `.env`, and build the intention call and the HMAC check first, with a test for a valid and a tampered callback. Everything else builds on those two pieces. If you want a team that has done this before, our [e-commerce development](/en/services/ecommerce-development) team can help, or you can [request a free estimate](/en/quote).
