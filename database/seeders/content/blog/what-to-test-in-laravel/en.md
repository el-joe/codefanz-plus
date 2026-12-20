Most teams agree they should write tests. Fewer agree on what to test, and that is where suites go wrong in both directions. Some projects have no tests on the code that moves money. Others have hundreds of tests that check Laravel returns a collection from `hasMany`, break on every refactor and still miss the bug that reaches production.

Our rule is simple: test what would hurt if it broke, at the level where it would break. This article covers what that means in a Laravel application with Pest, what we deliberately skip, how we use factories and fakes, and the small CI setup that runs it all on every push.

## Start with what would hurt

Before writing a test, ask what happens if this code is wrong. A misaligned button is an annoyance. A customer seeing another customer's invoice is an incident. Spend your testing time in proportion.

On most projects, four areas carry the most risk.

### Business rules

The rules that make your product different: who can cancel an order and until when, how a booking slot becomes unavailable, what happens when a subscription lapses. These rules change often and break quietly, because nothing crashes when a rule is wrong. Write one test per rule, named in the language of the business:

```php
it('does not allow cancelling an order after it has shipped', function () {
    $order = Order::factory()->shipped()->create();

    $this->actingAs($order->customer)
        ->post(route('orders.cancel', $order))
        ->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
});
```

### Permissions and tenant boundaries

Every route that takes an ID is a chance to read or change something that belongs to someone else. Test the negative case: log in as a different user, or a user in a different tenant, and expect a 403 or 404.

```php
it('hides other vendors orders', function () {
    $vendor = Vendor::factory()->create();
    $foreignOrder = Order::factory()->create(); // belongs to another vendor

    $this->actingAs($vendor->owner)
        ->get(route('vendor.orders.show', $foreignOrder))
        ->assertNotFound();
});
```

In multi-tenant applications these tests are the most valuable ones you have. Our article on [multi-tenancy in Laravel](/en/blog/multi-tenancy-in-laravel) explains where tenant scoping usually leaks.

### Money

Totals, discounts, taxes, refunds, currency conversion and rounding. Store amounts as integers in minor units, and pin every calculation rule with a test. Pure calculation classes are where unit tests shine, because there is no HTTP or database to set up:

```php
it('rounds VAT once on the order total', function () {
    $totals = (new OrderTotals(vatPercent: 14))->calculate([3333, 3333, 3334]);

    expect($totals->vat)->toBe(1400)
        ->and($totals->grand)->toBe(11400);
});
```

Rounding per line would give 1401 here. Which rule is correct is a question for your accountant, not your developer; once you have the answer, write it as a test so nobody changes it by accident.

### Validation at trust boundaries

Test the validation on input that comes from outside: public forms, API endpoints, webhooks and file uploads. You are not testing that Laravel's `email` rule works. You are testing that the rule is actually applied to this field on this endpoint. Pest datasets keep this short:

```php
it('rejects invalid phone numbers', function (string $phone) {
    $this->actingAs(User::factory()->create())
        ->postJson(route('addresses.store'), [...validAddress(), 'phone' => $phone])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
})->with(['', '123', '+20 abc', str_repeat('1', 30)]);
```

## Feature tests over unit tests for HTTP

For anything that comes through a route, write a feature test that sends a real request through the middleware, validation, policy and controller, and checks the response and the database. A unit test of a controller method with everything mocked mostly tests your mocks.

Keep unit tests for code that has logic of its own and no framework around it: calculators, parsers, state machines, value objects. In a typical Laravel project of ours, feature tests outnumber unit tests by a wide margin, and they catch more real bugs.

## Factories and states

Tests are only readable if the setup is short. Give every model a factory with sensible defaults, and add states for the situations your rules care about:

```php
public function shipped(): static
{
    return $this->state(fn () => [
        'status' => OrderStatus::Shipped,
        'shipped_at' => now(),
    ]);
}
```

`Order::factory()->shipped()->create()` then reads like the rule it supports. Avoid seeding the whole database for every test; create only what the test needs, so a failing test points at one thing.

<aside data-callout="tip">

**Tip:** Add `RefreshDatabase` once for the whole feature suite in `tests/Pest.php` with `pest()->extend(Tests\TestCase::class)->use(Illuminate\Foundation\Testing\RefreshDatabase::class)->in('Feature');`, so no test depends on data another test left behind.

</aside>

## Faking what you do not own

Tests must never call a real payment gateway, send a real SMS or upload to a real bucket. Laravel's fakes replace each external dependency and let you assert what would have happened:

```php
it('charges the gateway and sends a receipt', function () {
    Http::preventStrayRequests();
    Http::fake(['api.gateway.test/*' => Http::response(['id' => 'ch_1', 'status' => 'succeeded'])]);
    Queue::fake();
    Notification::fake();

    $order = Order::factory()->pending()->create();

    $this->actingAs($order->customer)
        ->post(route('orders.pay', $order))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    Queue::assertPushed(GenerateInvoice::class);
    Notification::assertSentTo($order->customer, PaymentReceived::class);
});
```

- **`Http::fake`** with **`Http::preventStrayRequests()`** makes any unexpected outgoing request fail the test instead of quietly hitting the internet.
- **`Queue::fake`** checks that a job was dispatched. Test the job's own behaviour separately by calling its `handle` method.
- **`Notification::fake`** and **`Mail::fake`** check who would have been notified, without sending anything.
- **`Storage::fake`** with `UploadedFile::fake()` tests uploads on a temporary disk.

Fake at the edge of your application, not inside it. If you find yourself mocking your own service classes, the test is probably too close to the implementation.

## What we skip

- **The framework.** Eloquent relationships, casts, route registration and built-in validation rules are tested by Laravel itself.
- **Trivial code.** Getters, simple accessors and constructors that only assign properties.
- **Private methods.** Test them through the public behaviour that uses them.
- **Full HTML snapshots.** They fail on every copy change and teach people to update snapshots without reading them. Assert the specific text or element that matters.
- **Coverage targets for their own sake.** A coverage percentage tells you what ran, not what was checked. Use it to find untested risky code, not as a goal.

## A small CI setup

Tests only protect you if they run on every change. A short GitHub Actions workflow is enough for most projects:

```yaml
name: tests
on: [push, pull_request]

jobs:
  pest:
    runs-on: ubuntu-latest
    services:
      mysql:
        image: mysql:8.4
        env:
          MYSQL_DATABASE: testing
          MYSQL_ROOT_PASSWORD: password
        ports: ['3306:3306']
        options: --health-cmd="mysqladmin ping" --health-interval=10s --health-timeout=5s --health-retries=5
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          coverage: none
      - run: composer install --no-interaction --prefer-dist
      - run: composer audit
      - run: cp .env.example .env && php artisan key:generate
      - run: ./vendor/bin/pest --parallel --ci
        env:
          DB_CONNECTION: mysql
          DB_HOST: 127.0.0.1
          DB_DATABASE: testing
          DB_USERNAME: root
          DB_PASSWORD: password
```

Run tests on the same database engine as production. SQLite in memory is faster, but it hides differences in JSON queries, collation and locking that will matter later. Protect the main branch so nothing merges with a red build.

## Where to start

If a project has no tests today, do not try to cover everything. Write these first, in this order:

1. One negative authorization test for every route that takes an ID.
2. One test per money calculation.
3. One test per business rule that has caused a bug before.
4. Validation tests for public forms, the API and webhooks.
5. The CI workflow, so the tests keep running.

That set is small enough to write in a few days and catches the bugs that cost the most. Tests also make the rest of the work safer, from [API changes](/en/blog/laravel-api-design-checklist) to deployments.
