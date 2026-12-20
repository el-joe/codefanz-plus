Choosing a payment gateway in Egypt and the Gulf is rarely about finding the "best" provider. It is about finding the provider that can legally onboard your company, settle money into your bank account, and accept the payment methods your customers already use. A gateway with a beautiful API is useless if it cannot contract with your legal entity, and a gateway that only takes cards will quietly lose you customers in markets where wallets or cash still matter.

This guide walks through the questions we ask before recommending a gateway for a store or platform, then compares the payment gateway providers in Egypt and the Gulf that our clients most often shortlist: Paymob, Fawry, Kashier, Geidea, PayTabs, Tap, HyperPay, Moyasar, Checkout.com and Stripe. It ends with a checklist for choosing, an architectural habit that keeps you from being locked in, and answers to common questions. Everything about specific providers changes over time, so treat it as a starting point and confirm the details with each provider's current documentation and sales team.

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

## Payment gateway providers in Egypt

These are the online payment gateways in Egypt that come up most in our projects. The descriptions reflect what each provider publishes on its own website at the time of writing. They are not endorsements, and the order is not a ranking.

- **Paymob.** Started in Egypt and now runs separate platforms for Egypt, the UAE, Saudi Arabia and Oman. Its Egyptian API and merchant dashboard live at `accept.paymob.com`, which is why many developers still call it "Paymob Accept". It lists cards, mobile wallets such as Vodafone Cash, Orange Cash, e& money and WE Pay, Apple Pay and Google Pay, and instalment and BNPL partners including valU, Sympl, Souhoola and Halan. Integration options include payment links, plugins for Shopify, WooCommerce and Magento, a hosted unified checkout, an embedded checkout and mobile SDKs. We walk through the developer side in [integrating Paymob with Laravel](/en/blog/paymob-integration-in-laravel).
- **Fawry (FawryPay).** The Egyptian payments network known for its retail outlets. Its online checkout lists cards, the FawryPay reference code (the customer pays in cash or another channel at a Fawry point), mobile wallets, buy now pay later, bank instalments and cash or card on delivery, along with tokenisation, recurring payments and split payments. It is the natural candidate when a real share of your customers prefers to pay in cash.
- **Kashier.** An Egyptian gateway focused on Egyptian merchants. It lists Visa, Mastercard, Amex and Meeza cards, mobile wallets, bank instalments and Apple Pay, with a hosted payment page or an embedded checkout widget, Shopify and WooCommerce plugins, payment links and webhooks. Its site says freelancers with a professional licence can apply without a commercial register, which matters for small businesses.
- **Geidea.** Present in both Egypt and Saudi Arabia, with a strong point-of-sale business. Its Egyptian gateway lists Meeza, Visa and Mastercard, wallets, instalments and BNPL, checkout as a redirect, pop-up or embedded page, plugins for Shopify, WooCommerce, Magento, OpenCart and PrestaShop, and mobile SDKs including Flutter. A good fit when you want in-store terminals and online payments from one provider.
- **PayTabs.** A regional provider active in Egypt and the Gulf. Its site shows local schemes such as Meeza, mada, KNET and OmanNet, wallets such as STC Pay, Apple Pay, and BNPL options including valU, Tabby and Tamara, with plugins, payment links and split payments. Confirm which PayTabs entity can contract with your company.
- **valU and other BNPL providers.** valU is an Egyptian buy-now-pay-later provider. You usually offer it at checkout through a gateway that lists it, such as Paymob or PayTabs, rather than as a separate integration. Check how refunds and cancellations work for instalment purchases.

| Provider | Known for | Payment methods (from the provider's site) | Integration options | Best for |
| --- | --- | --- | --- | --- |
| Paymob | Cards and wallets, multi-country | Cards, wallets, Apple Pay, Google Pay, BNPL partners | Hosted and embedded checkout, links, plugins, mobile SDKs | Stores and apps that want wide method coverage in Egypt and room to expand |
| Fawry | Cash payments at retail outlets | Reference code, cards, wallets, BNPL, instalments, cash on delivery | Gateway integration, cart plugin | Customers who prefer cash |
| Kashier | Egyptian merchants and freelancers | Cards incl. Meeza, wallets, instalments, Apple Pay | Hosted page, embedded widget, plugins, links | Small and growing Egyptian businesses |
| Geidea | Online plus POS terminals | Meeza and cards, wallets, BNPL, instalments | Redirect, pop-up, embedded, plugins, SDKs | Retailers selling in store and online |
| PayTabs | Regional coverage | Local schemes, wallets, Apple Pay, BNPL | Plugins, links, split payments | Businesses selling in Egypt and the Gulf |

## Payment gateways in the Gulf

The Gulf has its own local leaders, and the deciding factors are the same: your entity's country, the local card scheme (mada in Saudi Arabia, KNET in Kuwait) and Apple Pay, which is widely expected.

- **Tap Payments** is licensed across the GCC markets and also runs a site for Egypt. It emphasises payment links and Apple Pay checkout, which suits social sellers and Shopify stores.
- **HyperPay** is based in Riyadh and supports mada, Visa, Mastercard and Apple Pay, with tokenisation and recurring billing.
- **Moyasar** is a Saudi gateway supervised by the Saudi Central Bank. It lists mada, Visa, Mastercard, Amex, STC Pay, Apple Pay and Samsung Pay, a hosted checkout page and payment form, e-commerce plugins and a sandbox. A strong fit for a Saudi-registered store.
- **Checkout.com** offers local acquiring in more than 50 countries, including the Middle East, and positions itself for enterprise merchants. Expect a sales-led onboarding.
- **Stripe** lists the United Arab Emirates as a supported country. Saudi Arabia and Egypt are not on its list of supported countries at the time of writing, so a company registered only in Egypt cannot simply sign up.
- **Tabby and Tamara** are the main BNPL providers in the Gulf: Tabby in the UAE, Saudi Arabia and Kuwait, Tamara in Saudi Arabia, the UAE and Bahrain. Many gateways offer them at checkout.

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

Each provider becomes one class implementing this interface, and the rest of your application talks only about orders and normalised events. Choosing a gateway per country or per payment method then becomes configuration instead of a rewrite. A platform that sells across several countries, such as [Nawy Marketplace](/en/portfolio/nawy-marketplace) in our portfolio, is exactly where this separation pays off.

## How to choose the best payment gateway in Egypt

The best payment gateway in Egypt is the one that passes this checklist for your business, not the one at the top of someone else's list:

1. It can onboard your legal entity and settle into your bank account, in the currency you need.
2. It accepts the methods your customers use: Meeza and international cards, the wallets they carry, cash by reference code if needed, and instalments if your basket is large.
3. It offers a hosted or embedded checkout, so card data never touches your servers.
4. It supports full and partial refunds from the API, and you know how refunds work for wallets and cash.
5. It sends signed webhooks and has a callback you can verify.
6. Its sandbox lets you test success, failure, 3-D Secure and refunds yourself.
7. Its settlement reports can be downloaded or queried for reconciliation.
8. Its fees, settlement times and contract terms are in writing.

## Where to start

Answer the business questions, list the payment methods per market, shortlist two or three providers that can onboard your entity, and test their sandboxes before signing anything. If you would like a second opinion on the integration, our [web development](/en/services/web-development) team can help, or you can [request a free estimate](/en/quote).

## Frequently asked questions

### What are the main payment gateway providers in Egypt?

The providers Egyptian businesses most often compare are Paymob, Fawry (FawryPay), Kashier, Geidea and PayTabs, with BNPL providers such as valU usually offered through one of them. Regional players such as Tap also accept payments in Egypt.

### What is the best payment gateway in Egypt?

There is no single best one. For wide method coverage and room to grow into the Gulf, Paymob is a common choice; for cash payments, Fawry; for small businesses and freelancers, Kashier is worth a look; for shops that also need POS terminals, Geidea. Use the checklist above and test two or three sandboxes.

### What is Paymob Accept?

Accept is the name Paymob uses for its online payment acceptance product, and its Egyptian API and merchant dashboard are served at `accept.paymob.com`. When developers search for "Accept payment gateway Egypt", they usually mean Paymob's online gateway.

### Can I use Stripe in Egypt?

Not with a company registered only in Egypt: Egypt is not on Stripe's list of supported countries at the time of writing. Some businesses use an entity in a supported country, such as the UAE, but that is a legal and tax decision to take with your advisers.

### How long does onboarding with a payment gateway take?

It depends on the provider, your business type and how complete your documents are. Kashier, for example, says eligible merchants can be onboarded in 24 to 48 hours; others take longer. Ask each provider for the document list and the realistic timeline for your case before you set a launch date.
