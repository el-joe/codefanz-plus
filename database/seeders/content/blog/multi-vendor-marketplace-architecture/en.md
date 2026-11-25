A single-seller store and a marketplace look alike from the shopper's side: a catalogue, a cart, a checkout. Underneath, multi-vendor marketplace architecture is a different animal. Every order involves several businesses, money has to be divided, and each vendor ships, refunds and argues on its own terms. Many painful rewrites in marketplace projects trace back to decisions that were made by accident in the first sprint.

This article walks through the choices worth settling before the first line of checkout code: how products and vendors relate, how orders split, how money moves, and what changes when you sell across more than one country.

## The catalogue model

The first and most expensive decision is who owns a product.

### Vendor-owned products

Each vendor creates its own listings. Two vendors selling the same phone produce two separate product pages. This is simple to build and gives vendors full control over titles, images and descriptions. The cost appears later: duplicate pages, inconsistent quality, fragmented reviews and a search page full of near-identical results.

### One product, many offers

The platform owns a canonical product (name, images, specifications, identifiers such as a barcode), and vendors attach **offers** to it: price, stock, condition, handling time. The product page shows one listing with a "buy box" and a list of other sellers. Search is cleaner and reviews accumulate in one place, but you now need a matching process, moderation for new products, and rules for who wins the buy box.

Moving from vendor-owned listings to the offers model later means merging duplicates and their reviews, which is slow and error-prone. If your category has standard, identifiable items (electronics, books, branded groceries), consider the offers model from day one. If items are unique (handmade goods, used cars), vendor-owned listings are the natural fit.

## Order splitting

A shopper places one order; the marketplace sees several. Model this explicitly:

- **Order** — what the customer paid for: totals, payment, billing address.
- **Vendor order** (sub-order) — the slice belonging to one vendor: its items, its shipping fee, its status, its commission.
- **Order items** — linked to both the order and the vendor order.

Each vendor order has its own lifecycle. One vendor may ship today while another cancels an item, so the customer-facing status should be derived from the sub-orders rather than stored separately and allowed to drift.

## A simplified data model

The migration below is a starting point, not a full schema. It shows the relationships that matter: offers between products and vendors, and vendor orders between orders and items.

```php
Schema::create('offers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained();
    $table->foreignId('vendor_id')->constrained();
    $table->char('currency', 3);
    $table->unsignedBigInteger('price_minor'); // amount in minor units
    $table->unsignedInteger('stock');
    $table->unique(['product_id', 'vendor_id', 'currency']);
    $table->timestamps();
});

Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('customer_id')->constrained('users');
    $table->char('currency', 3);
    $table->unsignedBigInteger('total_minor');
    $table->string('payment_status');
    $table->timestamps();
});

Schema::create('vendor_orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('vendor_id')->constrained();
    $table->string('status');
    $table->unsignedBigInteger('subtotal_minor');
    $table->unsignedBigInteger('shipping_minor');
    $table->unsignedBigInteger('commission_minor');
    $table->timestamps();
});
```

Store money as integers in minor units with an explicit currency, and copy the price, commission rate and product name onto the order item at checkout. A vendor editing an offer tomorrow must never change yesterday's invoice.

## Commission and payouts

Decide early how the platform earns: a percentage per category, a fixed fee per item, a subscription per vendor, or a mix. Whatever you choose, calculate commission at the moment of sale and store the result, together with the rule that produced it.

Payouts are where architecture meets regulation. Broadly there are two patterns:

1. **The platform collects everything** and later transfers each vendor's share. This is simple for the customer, but in many jurisdictions holding money on behalf of others is a regulated activity.
2. **The payment provider splits the payment** using a marketplace or split-payment product, so funds reach vendors without the platform holding them.

<aside data-callout="warning">

**Warning:** Rules on holding and distributing third-party funds differ by country. Before you design the payout flow, confirm with your payment gateway which marketplace features it supports in your markets, and get legal advice on licensing.

</aside>

Either way, keep a ledger: an append-only record of every charge, commission, refund, adjustment and payout per vendor. Vendor balances should be computed from that ledger, never edited by hand.

## Shipping, returns and disputes

Shipping usually happens per vendor, so the cart must calculate shipping per vendor order: each vendor ships from its own location, with its own couriers and rates. Show the customer that the order will arrive in several parcels before they pay, not after.

Returns and disputes need a defined owner. Write down who approves a return, who pays return shipping, when the commission is refunded, and what happens when a vendor does not respond within the agreed time. Encode those rules as statuses and deadlines in the system rather than in a support team's memory.

## Vendor onboarding and KYC

A vendor account is not just a user with a different role. Plan for:

- Business details, trade licence or registration documents, and tax numbers where relevant.
- Bank or payout account verification, often handled by the payment provider.
- An approval state machine: applied, under review, approved, suspended.
- Catalogue moderation for new vendors before their listings go live.

## Selling across several countries

Multi-country support touches almost every table, which is why it belongs in the first design.

| Concern | What to decide |
| --- | --- |
| Currency | Price per currency, or convert from a base currency at display time? |
| Taxes | VAT or sales tax rules per country, and whether prices are shown inclusive |
| Language | Which fields are translatable, and who writes the translations |
| Catalogue | Can a vendor sell in one country but not another? |
| Payments | Which gateways and methods are available per market |

Our [multi-country marketplace](/en/portfolio/multi-country-marketplace) project for the Gulf, Egypt and Jordan splits orders by vendor across these markets, and [Noon Plus](/en/portfolio/noon-plus) is a commerce and services platform spanning eight countries. Both rely on treating the country as a first-class dimension rather than a filter added later.

## Search, roles and reporting

**Search and ranking.** With the offers model you rank products, then pick the winning offer. Decide which signals matter: price, stock, delivery time, vendor rating. Keep the ranking explainable to vendors, because they will ask.

**Roles and permissions.** You will have at least platform admins, vendor owners and vendor staff. Every vendor-side query must be scoped to the vendor. This is the same isolation problem discussed in our article on [multi-tenancy in Laravel](/en/blog/multi-tenancy-in-laravel), and the same discipline applies: scope by default, and test that one vendor cannot see another's orders.

**Reporting.** Vendors need sales, payouts and returns per period; the platform needs commission, gross merchandise value and dispute rates. If the ledger and vendor orders are modelled well, these reports are queries, not projects.

## Where to start

Settle the catalogue model, the order split, the payout pattern and the country dimension before building screens; everything else can evolve. If you are planning a marketplace and want a second opinion on these decisions, our [web development](/en/services/web-development) team can help you work through them.
