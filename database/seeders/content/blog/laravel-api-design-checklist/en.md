Most API problems are not caused by clever bugs. They come from small inconsistencies: one endpoint returns `created_at`, another returns `createdAt`; validation errors have three different shapes; a mobile app breaks because a field was renamed. This checklist for designing Laravel APIs collects the decisions worth making once, early, and applying everywhere.

Use it when starting a new API, or as a review list before you open an existing one to a mobile app or a partner. Each group is short on purpose: the value is in ticking every box, not in any single item.

## Resources and naming

- Use plural nouns for collections and IDs for members: `GET /orders`, `GET /orders/{order}`, `POST /orders`.
- Express actions that don't fit CRUD as sub-resources: `POST /orders/{order}/cancellation` reads better than `POST /cancelOrder`.
- Pick one casing for JSON keys (`snake_case` is the Laravel default) and never mix.
- Return dates as ISO 8601 strings in UTC; let clients format them for the user's locale and time zone.
- Use the right status codes: `201` for created, `204` for no content, `404` for missing, `409` for conflicts, `422` for validation.

## Versioning

- Put the version in the path: `/api/v1/...`. It is visible in logs, easy to route, and easy for clients to understand.
- Treat a published version as a contract. Adding fields is fine; renaming or removing them requires `v2`.
- Mobile apps stay installed for a long time, so plan to support the previous version for a while after releasing a new one.

```php
use App\Http\Controllers\Api\V1\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::apiResource('orders', OrderController::class);
});
```

In new Laravel applications, `php artisan install:api` sets up `routes/api.php` (already prefixed with `/api`) and installs Sanctum.

## Output through API Resources

- Never return Eloquent models directly. A new column, or a hidden attribute you forgot to hide, should never leak into a response by accident.
- Use [API Resources](https://laravel.com/docs/eloquent-resources) as the explicit contract for every response, and `whenLoaded()` for relationships so you don't trigger extra queries.

```php
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'total' => $this->total,
            'currency' => $this->currency,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
```

## Validation and error shape

- Validate every write in a Form Request (`php artisan make:request StoreOrderRequest`). Controllers stay thin and rules are reusable.
- Keep the default 422 shape that Laravel returns for JSON requests, and document it:

```json
{
    "message": "The items field is required.",
    "errors": {
        "items": ["The items field is required."]
    }
}
```

- Make sure API routes always render JSON errors, even when a client forgets the `Accept: application/json` header. In `bootstrap/app.php`, use `$exceptions->shouldRenderJsonWhen(...)` to return JSON for `api/*` paths.
- Never expose stack traces: keep `APP_DEBUG=false` in production.

## Pagination, filtering and sorting

- Paginate every collection endpoint. No exceptions, even for "small" tables.
- Use `paginate()` when clients need page numbers and a total. Use `cursorPaginate()` for feeds, infinite scroll and large tables: it avoids the cost of counting and stays stable when new rows are inserted.
- Cap `per_page` on the server so nobody can request everything at once.
- Whitelist filters and sort fields. Never pass a query-string value straight into `orderBy()`.

```php
$sort = in_array($request->query('sort'), ['created_at', 'total'], true)
    ? $request->query('sort')
    : 'created_at';

$orders = $request->user()->orders()
    ->with('items')
    ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
    ->orderByDesc($sort)
    ->cursorPaginate(min((int) $request->query('per_page', 20), 100));

return OrderResource::collection($orders);
```

## Authentication and authorization

- For first-party mobile apps and simple third-party access, [Sanctum](https://laravel.com/docs/sanctum) API tokens are usually enough. Give tokens abilities (`orders:read`, `orders:write`) and check them.
- Authentication says who the caller is; authorization says what they may touch. Put the second in policies, not scattered `if` statements.
- Call `Gate::authorize('update', $order)` in the controller, or use the `can:update,order` middleware on the route.
- Scope queries to the user (`$request->user()->orders()`) so a guessed ID returns `404`, not someone else's data.

## Rate limiting

Define named limiters in a service provider's `boot()` method and apply them with the `throttle` middleware:

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('api', function (Request $request) {
    return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
});
```

Use stricter limiters for expensive or sensitive endpoints such as login, OTP and export. Clients receive `429` with `Retry-After` headers, which is a contract they can code against.

## Idempotency for payments and orders

A mobile client on a weak connection will retry a `POST`. Without protection, one tap becomes two orders or two charges. Ask clients to send an `Idempotency-Key` header with a unique value per attempt, store it with a unique index, and return the existing record on a repeat:

```php
public function store(StoreOrderRequest $request): OrderResource
{
    $key = $request->header('Idempotency-Key');
    abort_if(blank($key), 400, 'The Idempotency-Key header is required.');

    $order = Order::createOrFirst(
        ['user_id' => $request->user()->id, 'idempotency_key' => $key],
        $request->validated(),
    );

    return new OrderResource($order);
}
```

`createOrFirst()` relies on a unique index on `(user_id, idempotency_key)`, so two simultaneous requests cannot both create a row. A newly created model is returned with `201`, and a replay returns the same order with `200`. The same idea applies to [payment webhooks](/en/blog/payment-webhooks-in-laravel), where the provider is the one retrying.

## Documentation

- Document every endpoint: method, path, auth, request fields, response example, error codes.
- Generate the reference from code or an OpenAPI file where possible, so it doesn't drift.
- Publish a changelog per version. Client developers read it more than anything else.

## Testing with Pest

Feature tests are the cheapest way to lock the contract in place. Test status codes, response shape and authorization, not just the happy path.

```php
use App\Models\Order;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists only the user\'s orders', function () {
    $user = User::factory()->create();
    $order = Order::factory()->for($user)->create();
    Order::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/orders')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $order->id);
});

it('rejects an order without items', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/orders', [], ['Idempotency-Key' => 'test-1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items']);
});
```

<aside data-callout="tip">

**Tip:** Add one test per endpoint that a user cannot read or change another user's data. It catches the most damaging class of API bug.

</aside>

## Where to start

Pick the three items your current API misses and fix them before adding endpoints; consistency compounds. If the API feeds background work, our guide to [running Laravel queues in production](/en/blog/laravel-queues-in-production) covers the other half. API design is the core of our [API development](/en/services/api-development) service, and if you'd like an estimate for a new API or a review of an existing one, [request a quote](/en/quote).
