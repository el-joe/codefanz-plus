Subscription billing looks simple from the outside: pick a plan, pay every month. Underneath it is a small state machine with money attached. Trials end, cards expire, customers upgrade halfway through a month, tax rules differ by country, and someone eventually asks what happens to their data after they cancel.

This article walks through the decisions a SaaS team should make before writing billing code, with a worked proration example, a note on payment gateways in the Middle East and North Africa, and a minimal way to model subscription status in Laravel.

## Plans and entitlements

Separate **what a customer can do** from **what they pay**. A plan is a price and a billing interval; entitlements are the limits and features attached to it: number of users, number of stores, storage, access to reports or an API.

Why it matters:

- You will change prices more often than features. If your code checks `if ($plan === 'pro')`, every pricing experiment becomes a code change.
- Custom deals, grandfathered customers and add-ons all become easy when entitlements are data.
- Your application asks one question, "is this team allowed to do X?", and the answer comes from the entitlements of the current subscription.

Keep entitlements in a table or config keyed by plan, and check them through one service or policy rather than scattering plan names through the codebase.

## Trials

There are two common shapes:

| Trial type | Pros | Cons |
| --- | --- | --- |
| No card required | More sign-ups, low friction | Fewer convert; you need a strong in-product nudge before it ends |
| Card required | Users are more committed; conversion is automatic | Fewer sign-ups; needs a gateway that can save cards |

Whichever you pick, decide what happens on the last day: send a reminder a few days before, explain exactly what will be charged, and decide whether an unconverted trial becomes a free plan, a read-only account or a locked one.

## Upgrades, downgrades and proration

When a customer changes plan mid-cycle, you need a rule. The common options are:

- **Prorate immediately:** credit the unused part of the old plan, charge the remaining part of the new one.
- **Change at renewal:** the new plan starts at the next billing date. This is simple and is often used for downgrades.
- **Charge the full new price and restart the cycle:** easy to explain, but can feel unfair.

### A worked example

The numbers below are illustrative only. Suppose a 30-day cycle, a Basic plan at 100 per month and a Pro plan at 300 per month (in any currency). The customer upgrades on day 15, so half the cycle remains.

1. Unused value of Basic: 100 × 15/30 = 50 (credit).
2. Cost of Pro for the rest of the cycle: 300 × 15/30 = 150.
3. Amount due now: 150 − 50 = 100.

At the next renewal the customer pays the full Pro price. Whatever rule you choose, show the customer the calculation before they confirm, and decide how you handle rounding.

## Billing cycles, invoices and tax

Offer monthly and yearly cycles at most to start with; every extra interval multiplies edge cases. Decide whether all customers renew on the day they signed up (anniversary billing) or on a fixed date, which is easier for accounting but needs proration on sign-up.

Every charge should produce an invoice with a sequential number, the customer's legal details, line items, tax and totals, and it should be available in the customer's language. Many countries in the region have VAT or similar taxes, and some have e-invoicing requirements with specific formats. The rules change and depend on where you and your customers are registered, so treat this as a question for an accountant or tax adviser, not for the development team alone.

<aside data-callout="warning">

**Warning:** Store the tax rate and amounts on each invoice at the time it is issued. Never recalculate old invoices from current settings.

</aside>

## Dunning: when renewals fail

Some renewals will fail: expired cards, insufficient funds, a bank declining a recurring charge. Dunning is the process of recovering those payments without losing the customer.

- **Retry on a schedule**, for example a few attempts spread over several days, rather than once.
- **Notify the customer** after each failure with a direct link to update their payment method.
- **Use a grace period** in which the account stays usable but shows a banner. This is the `past_due` state.
- **Downgrade or suspend** only after the grace period ends, and tell the customer clearly what happened and how to restore access.

Run retries and notifications as queued jobs so a slow gateway never blocks a web request.

## Cancellations and data retention

Make cancelling straightforward. Decide in advance:

- Does access end immediately or at the end of the paid period? The second is more common and avoids refund questions.
- How long do you keep the data after cancellation, and can the customer export it first?
- When is data permanently deleted, and is that in your terms and privacy policy?

A reactivation path that restores the old data within the retention window is a good way to win customers back.

## Payment gateways in MENA

Recurring billing needs a gateway that can **tokenise** a card (store a reference to it securely) and charge it later without the customer present. Support for this varies between providers and countries, and between card types and wallets, so check each provider's current documentation for recurring payments, saved cards and the markets you sell in. Our guide to [choosing a payment gateway in Egypt and the Gulf](/en/blog/choosing-a-payment-gateway-egypt-gulf) covers the wider comparison.

If your business can use Stripe or Paddle, Laravel's official [Cashier](https://laravel.com/docs/billing) packages handle subscriptions, trials, plan swaps and invoices for you. Check that the provider is available for your company's country before committing.

## Modelling subscriptions yourself

With a local gateway you will often manage subscription state in your own database. Start with an explicit status enum:

```php
<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Canceled = 'canceled';

    public function grantsAccess(): bool
    {
        return match ($this) {
            self::Trialing, self::Active, self::PastDue => true,
            self::Canceled => false,
        };
    }
}
```

And a table that records the period, not just the status:

```php
Schema::create('subscriptions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('team_id')->constrained()->cascadeOnDelete();
    $table->foreignId('plan_id')->constrained();
    $table->string('status')->index();
    $table->timestamp('trial_ends_at')->nullable();
    $table->timestamp('current_period_ends_at');
    $table->timestamp('ends_at')->nullable();
    $table->timestamps();
});
```

Cast `status` to the enum on the model, change it only in one place (a service or action class), and log every transition. In a multi-tenant product the subscription usually belongs to the tenant, not the user; see [multi-tenancy in Laravel](/en/blog/multi-tenancy-in-laravel).

Products like [removed-project](/en/portfolio/removed-project), where merchants subscribe to a plan to launch a store, and [Mohaaseb](/en/portfolio/mohaaseb), a multi-tenant cloud ERP, are examples of where this model sits at the centre of the product.

## Where to start

Write down your plans and entitlements, your trial rule, your proration rule and your dunning schedule before you choose a library. If you are still deciding what the first version should include, read [scoping a SaaS MVP](/en/blog/scoping-a-saas-mvp), or [request a free estimate](/en/quote) for your billing setup.
