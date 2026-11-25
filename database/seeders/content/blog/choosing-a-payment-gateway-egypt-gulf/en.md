Choosing a payment gateway in Egypt and the Gulf is rarely about finding the "best" provider. It is about finding the provider that can legally onboard your company, settle money into your bank account, and accept the payment methods your customers already use. A gateway with a beautiful API is useless if it cannot contract with your legal entity, and a gateway that only takes cards will quietly lose you customers in markets where wallets or cash still matter.

This guide walks through the questions we ask before recommending a gateway for a store or platform, gives a cautious overview of a few providers that come up often in the region, and ends with an architectural habit that keeps you from being locked in. Everything about specific providers changes over time, so treat it as a starting point and confirm the details with each provider's current documentation and sales team.

## Start with your business, not the provider

Before comparing anyone's features, write down answers to these questions. They eliminate options faster than any feature list.

- **Where is your legal entity registered?** Most gateways onboard merchants based on the country of the company and its bank account, not where customers live. A company registered in Egypt, one in the UAE and one in Saudi Arabia may each have a different shortlist.
- **Which countries and currencies do you sell in?** Selling only in Egypt in EGP is a very different problem from selling across the Gulf in several currencies.
- **Which currency do you want to be settled in?** Being able to display a price in a currency is not the same as being paid out in it. Ask explicitly.
- **What are you selling?** Physical goods, digital codes, services, subscriptions and marketplaces with many sellers each carry different risk profiles, and some categories need extra approval.
- **What volume do you expect in the first year?** Not to negotiate numbers here, but because onboarding requirements and support levels often depend on it.

## Payment methods customers expect

Customers in the region do not all pay the same way, and the mix differs by country. Make a list per market of what you need to accept:

- **Cards**, including local card schemes. Egypt has the national Meeza scheme and Saudi Arabia has mada. If your customers carry these cards, confirm the gateway supports them for online payments, not only Visa and Mastercard.
- **Mobile wallets**, which are common in Egypt and increasingly used elsewhere.
- **Reference-code cash payments**, where the customer gets a code at checkout and pays in cash at a retail outlet or kiosk.
- **Buy now, pay later and instalments**, either through a BNPL provider or bank instalment plans.
- **Apple Pay and Google Pay**, whose availability depends on the country, the issuing bank and the gateway.
- **Cash on delivery**, which is not a gateway feature at all but must still fit into your order flow. We cover it in [designing checkout for MENA](/en/blog/designing-checkout-for-mena).

## Technical questions that matter later

The commercial conversation usually happens first, but these points decide how painful the integration and the next few years will be.

### Integration style and PCI scope

Gateways usually offer three styles:

1. **Hosted payment page (redirect).** The customer leaves your site to pay on the gateway's page. This is the smallest PCI DSS scope for you, because card data never touches your servers.
2. **Embedded fields or iframe.** The form looks like part of your checkout, but the sensitive fields are served by the gateway. The scope is still small, and the experience is smoother.
3. **Direct API.** Your server receives card data and forwards it. This puts you in a much larger compliance scope and is rarely worth it for a typical store.

For most projects, a hosted page or embedded fields is the right call.

### Refunds, partial refunds and voids

Check whether you can refund from the API, refund part of an amount (for example when one item in an order is returned), and void an authorisation before it settles. Also check how refunds work for wallets and cash payments, because they often behave differently from cards.

### Tokenisation and recurring payments

If you sell subscriptions or want "save my card", you need tokenisation and merchant-initiated charges. Ask how card updates, expired cards and failed renewals are reported.

### Webhooks and reconciliation

A gateway must notify your server when a payment succeeds, fails or is refunded, and those notifications must be signed. You will also need settlement and transaction reports you can download or query to reconcile with your bank. We go deep on this in [handling payment webhooks in Laravel](/en/blog/payment-webhooks-in-laravel).

### Sandbox quality and onboarding

A good sandbox lets you simulate success, failure, 3-D Secure challenges and refunds without speaking to anyone. Ask also what documents onboarding (KYC) requires — commercial registration, tax card, bank letter, website review — and how long it typically takes in your case, because launch dates slip here more than anywhere else.

## A cautious look at common providers

The names below come up often in projects for the region. These are general descriptions, not endorsements, and any of them may have changed their coverage since this was written.

- **Paymob** — founded in Egypt, supports cards and mobile wallets among other methods, and has been expanding into other markets in the region. Check which countries and methods are available for your entity today.
- **Fawry** — a well-known Egyptian payments network, best known for reference-code cash payments at a wide network of outlets, and also offering online payment options. It is often relevant when a meaningful share of your customers prefer to pay in cash.
- **PayTabs** — a regional gateway with a presence in the Gulf and other markets. Confirm which merchant countries, currencies and local schemes it supports for your setup.
- **Stripe** — a global provider with strong documentation and tooling. The key question is whether your entity's country is a supported merchant country; check Stripe's own list of supported countries and confirm with them before you plan around it.

| Criterion | Paymob | Fawry | PayTabs | Stripe |
| --- | --- | --- | --- | --- |
| Origin / focus | Egypt, expanding regionally | Egypt | Regional, Gulf presence | Global |
| Typical strength | Cards and wallets in Egypt | Cash via reference codes | Regional card acceptance | Developer tooling, subscriptions |
| Main question to ask | Coverage in your target countries | Online methods you need | Local schemes and currencies | Is your entity's country supported? |

<aside data-callout="warning">

**Warning:** Fees, settlement times and country coverage change, and they often depend on your business type and volume. Get them in writing from each provider rather than relying on any article, including this one.

</aside>

## Do not marry a single gateway

Many businesses end up needing more than one provider: one for local cards and wallets, another for cash, another when they open a second country. Design for that from the first day by putting gateways behind your own interface.

```php
<?php

namespace App\Payments;

use App\Models\Order;

interface PaymentGateway
{
    /** Create a payment session and return the URL to send the customer to. */
    public function createCheckout(Order $order): string;

    /** Verify an incoming webhook and return the normalised event. */
    public function parseWebhook(string $payload, array $headers): PaymentEvent;

    public function refund(string $providerPaymentId, int $amountInMinorUnits): void;
}
```

Each provider becomes one class implementing this interface, and the rest of your application talks only about orders and normalised events. Choosing a gateway per country or per payment method then becomes configuration instead of a rewrite. A platform that sells across several countries, such as the [multi-country marketplace](/en/portfolio/multi-country-marketplace) in our portfolio, is exactly where this separation pays off.

## Where to start

Answer the business questions, list the payment methods per market, shortlist two or three providers that can onboard your entity, and test their sandboxes before signing anything. If you would like a second opinion on the integration, our [web development](/en/services/web-development) team can help, or you can [request a free estimate](/en/quote).
