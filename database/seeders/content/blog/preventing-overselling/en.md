Overselling usually looks like a rare bug. One item left, two customers press "Pay" within the same second, and both receive a confirmation. One of them gets an apology and a refund a day later, and the store loses more trust than the sale was worth. During a flash sale it stops being rare: hundreds of people compete for the same few units, and every gap in the stock logic shows up at once.

The cause is almost always the same pattern: read the stock, check it in PHP, then write the new value. This article shows how we prevent overselling in Laravel, from a single atomic query to reservations during checkout, flash sales and how to test it all.

## The race condition

Here is the code that causes most oversold orders:

```php
$variant = Variant::find($variantId);

if ($variant->stock >= $quantity) {
    $variant->stock -= $quantity;
    $variant->save();
    // create the order
}
```

Two requests run this at the same time. Both read `stock = 1`, both pass the check, both save `stock = 0`, and both create an order. Nothing fails, no error is logged, and the stock count looks correct. The bug is invisible until a customer complains.

The fix is to make the check and the change a single step the database guarantees, so the second request sees the first one's result.

## Option 1: an atomic conditional update

The simplest correct solution puts the condition inside the `UPDATE` itself:

```php
$updated = Variant::whereKey($variantId)
    ->where('stock', '>=', $quantity)
    ->decrement('stock', $quantity);

if ($updated === 0) {
    throw ValidationException::withMessages([
        'cart' => __('checkout.out_of_stock'),
    ]);
}
```

This runs one statement: `UPDATE variants SET stock = stock - ? WHERE id = ? AND stock >= ?`. The database locks the row while it evaluates the condition, so two concurrent requests cannot both succeed when only one unit is left. The return value is the number of affected rows: `1` means you got the stock, `0` means you did not. Always check it; ignoring it brings the bug back.

Keep stock on the variant (the specific size or colour), not on the parent product. That is the thing customers actually buy.

## Option 2: lockForUpdate inside a transaction

A cart with several items needs all of them or none. For that, lock the rows, check, and update within one transaction:

```php
DB::transaction(function () use ($cart): void {
    $variants = Variant::whereKey($cart->items->pluck('variant_id'))
        ->orderBy('id')
        ->lockForUpdate()
        ->get()
        ->keyBy('id');

    foreach ($cart->items as $item) {
        if ($variants[$item->variant_id]->stock < $item->quantity) {
            throw ValidationException::withMessages([
                'cart' => __('checkout.out_of_stock'),
            ]);
        }
    }

    foreach ($cart->items as $item) {
        $variants[$item->variant_id]->decrement('stock', $item->quantity);
    }

    // create the order and its reservations here
});
```

`lockForUpdate()` adds `FOR UPDATE` to the query, so any other transaction that wants the same rows waits until this one commits. Ordering by `id` means every transaction locks rows in the same order, which avoids deadlocks when two carts share items. Throwing inside the closure rolls everything back.

<aside data-callout="warning">

**Warning:** Never call a payment gateway or any other external service while holding these locks. A slow API call keeps the rows locked and every other buyer waiting. Lock, update, commit, then talk to the outside world.

</aside>

Both options need a real database with row-level locking, such as MySQL with InnoDB or PostgreSQL.

## Reserve stock during checkout

Taking stock only after payment succeeds is too late; by then someone else may have bought the last unit. Taking it permanently when checkout starts is too early; abandoned checkouts would block stock forever. Reservations sit in between.

When the customer starts payment:

1. Decrement stock atomically, as above.
2. Create a `stock_reservations` row with the variant, quantity, order and an `expires_at` time, for example 15 minutes ahead.

Then one of three things happens:

- **Payment succeeds.** Mark the reservation as consumed. The stock is already taken.
- **Payment fails.** Release the reservation and return the stock.
- **Nothing happens.** A scheduled job releases reservations whose `expires_at` has passed.

Releasing must be safe to run twice, because a failure webhook and the expiry job can arrive at the same time:

```php
DB::transaction(function () use ($reservation): void {
    $released = StockReservation::whereKey($reservation->id)
        ->where('status', 'active')
        ->update(['status' => 'released']);

    if ($released === 1) {
        Variant::whereKey($reservation->variant_id)
            ->increment('stock', $reservation->quantity);
    }
});
```

The same conditional pattern appears again: only the call that actually changed the status returns the stock. In `routes/console.php`, `Schedule::job(new ReleaseExpiredReservations)->everyMinute();` runs the cleanup.

There is one edge case to plan for: a payment that succeeds after its reservation expired. Try to take the stock again with the atomic update. If it is gone, the order needs a refund or a manual decision, so flag it for your team instead of silently confirming it. Where your provider allows it, set the payment session to expire before the reservation does. Our guide to [payment webhooks in Laravel](/en/blog/payment-webhooks-in-laravel) covers how those late and out-of-order events arrive.

<aside data-callout="tip">

**Tip:** Show the reservation to the customer ("We are holding this item for 15 minutes"). It explains the timeout and encourages them to finish.

</aside>

## Flash sales

The techniques above stay correct under heavy load, but a flash sale adds a new problem: many requests wait on the same row, and the database becomes the queue.

- **Keep the critical section tiny.** The atomic conditional update is already the shortest possible lock. Do validation, price calculation and everything else before it.
- **Limit per customer.** A quantity limit and a rate limiter on the checkout route stop one buyer or bot from taking the whole allocation.
- **Prepare the infrastructure.** Warm the caches, scale queue workers, and test the sale page under load before announcing it. Our [e-commerce launch checklist](/en/blog/ecommerce-launch-checklist) has the wider list.

You can also put a fast gate in front of the database. An atomic counter in Redis, set to the sale quantity when the sale starts, rejects most requests before they reach a row lock:

```php
$key = "flash-sale:{$sale->id}:stock";

if (Cache::decrement($key, $quantity) < 0) {
    Cache::increment($key, $quantity);

    throw ValidationException::withMessages(['cart' => __('checkout.sold_out')]);
}
```

Only requests that pass the gate run the database update, which remains the final guard. The counter is an optimisation, not the source of truth, and it needs a cache store with atomic increments, such as Redis.

## How to test concurrency

A normal feature test runs one request after another, so it can never reproduce a race. Test at two levels.

**Logic tests.** With stock set to 1, call your reserve method twice in a row and assert that the second call fails and the stock is 0. This verifies the conditional logic and the return value check.

**Real concurrency tests.** Run against MySQL or PostgreSQL, not SQLite, with committed data, then send many requests at once to a staging environment:

```bash
seq 50 | xargs -P 50 -I{} curl -s -o /dev/null -w "%{http_code}\n" \
  -X POST https://staging.example.com/api/checkout \
  -H "Authorization: Bearer $TEST_TOKEN" \
  -d variant_id=1 -d quantity=1 | sort | uniq -c
```

With stock set to 1, you expect exactly one success and 49 rejections, one order in the database and a stock of 0. Run the same test against the naive version first: seeing it fail proves the test can catch the problem.

## Where to start

- Search the codebase for places that read stock and then save it.
- Replace them with conditional updates, and check the affected rows.
- Use `lockForUpdate()` in a transaction for multi-item carts, locking in a fixed order.
- Add reservations with expiry, and release them safely on failure and timeout.
- Run a concurrency test before your next sale.

If you are preparing a store for a big sale, our [web development](/en/services/web-development) team can review the checkout with you, or you can [request a free estimate](/en/quote).
