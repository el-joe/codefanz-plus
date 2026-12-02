Designing checkout for MENA means designing for several different ways of paying at once. In one market most customers reach for a card; in another, cash on delivery or a mobile wallet is the default; a third expects to pay in cash at a nearby outlet using a reference code. A checkout copied from a Western template, with a single card form and a postcode field, will work for some of your customers and quietly fail for the rest.

This article covers the decisions that shape a checkout for the region: which payment methods to offer, how to run cash on delivery without losing money, address and phone forms that match how people actually describe where they live, bilingual RTL layout, pricing clarity, and what happens when a payment fails. It is a mix of UX and engineering, because in checkout the two cannot be separated.

## Offer the methods each market uses

Start with research per country, not a global list. Ask existing customers, look at what competitors in that market offer, and talk to your gateway about which methods it supports for your entity. The common options are:

- **Cards**, including local schemes such as Meeza in Egypt and mada in Saudi Arabia.
- **Mobile wallets**, popular in Egypt and growing elsewhere.
- **Cash on delivery (COD)**, still important for many first-time buyers.
- **Reference-code cash payment**, where the customer pays at a retail outlet after ordering.
- **Instalments and buy now, pay later**, especially for higher-value baskets.

Show only the methods available for the customer's country and order. A long list of options that later turn out to be unavailable is worse than a short honest one. If you have not picked a provider yet, start with our guide to [choosing a payment gateway in Egypt and the Gulf](/en/blog/choosing-a-payment-gateway-egypt-gulf).

## Cash on delivery without the losses

COD lowers the barrier for new customers but moves risk onto you. Treat it as a payment method with its own workflow, not as "unpaid".

### Confirm before you ship

Confirm COD orders before they enter fulfilment: an SMS or WhatsApp message with a confirmation link, or a short call from your team for larger orders. Unconfirmed orders should not consume stock or courier capacity.

### Fees, limits and fraud signals

Decide whether COD carries a fee, and show it before the customer commits, never as a surprise on the final step. Consider limits on order value or on the number of open COD orders per phone number, and keep a simple history of refused deliveries so repeat offenders can be offered prepaid methods only.

### Returns and cash reconciliation

Couriers collect cash and settle with you later, often in batches. Your system needs a record per order of what the courier collected and when it was remitted, so finance can match courier statements against delivered orders. This is the COD equivalent of [processing payment webhooks](/en/blog/payment-webhooks-in-laravel) properly.

## Addresses and phone numbers

### Address forms for the region

Many addresses in the region are described by district, street and a nearby landmark rather than a postcode. Design the form around that:

- City and district (or area) as structured fields, ideally from a list per country.
- Street, building, floor and apartment as separate optional fields.
- A free-text **landmark** field ("next to the pharmacy", "behind the mosque").
- No required postcode unless the country and your courier actually use it.
- An optional map pin, so couriers can navigate without calling.

### Phone input with country codes

The phone number is often the most important field in the form: couriers call it, and confirmations are sent to it. Use a country code selector defaulting to the customer's market, and keep the number itself left-to-right even on an Arabic page.

```html
<label for="phone">رقم الجوال</label>
<div class="phone-field" dir="ltr">
  <select name="phone_country" aria-label="Country code">
    <option value="EG">+20</option>
    <option value="SA">+966</option>
    <option value="AE">+971</option>
  </select>
  <input id="phone" name="phone" type="tel" inputmode="tel"
         autocomplete="tel-national" required>
</div>
```

On the server, normalise to a single international format before storing, so duplicate detection and messaging work. Accessible labels and error messages matter here too; see our article on [accessible forms for bilingual products](/en/blog/accessible-bilingual-forms).

## Bilingual, RTL and clear pricing

### Arabic and English checkout

Checkout must be fully translated and mirrored in Arabic, including error messages from the gateway, which often arrive in English only. Map common gateway error codes to your own bilingual messages. Keep card numbers, expiry dates, phone numbers and order references left-to-right inside RTL layouts, and let customers switch language without losing their cart or form input.

### Local currency and VAT

Show prices in the customer's local currency, and make it clear whether VAT is included where it applies. The total on the review step must match exactly what the customer will be charged, including delivery and any COD fee. If you display one currency but charge in another, say so before payment, not on the bank statement.

<aside data-callout="info">

**Note:** Tax rules, invoicing requirements and the wording you must show differ by country and change over time. Confirm them with a local accountant rather than copying another store's checkout.

</aside>

### Guest checkout and trust

Let customers buy without creating an account, and offer to save their details after the order. Build trust with real signals: a clear returns policy, visible contact details, the actual logos of methods you accept, and order tracking. Avoid fake "secure" badges or invented counters; customers notice, and they undermine everything else on the page.

## When a payment fails

Failures are normal: insufficient balance, a declined card, an abandoned 3-D Secure challenge. What matters is the next screen.

- Keep the order and cart intact, in a pending state, instead of sending the customer back to an empty checkout.
- Explain the failure in plain language and offer to **retry with another method**, including COD or a wallet where available.
- Send a short reminder with a link back to the pending order if the customer leaves.

### OTP and 3-D Secure on mobile

Card payments in the region commonly go through an OTP or 3-D Secure step, usually a bank page that opens over your checkout. On mobile, test it on real devices and slow networks: make sure the challenge page is not blocked, that switching to the SMS app and back does not reset the form, and that your return URL restores the order even if the session expired. In a mobile app, handle the redirect back into the app explicitly rather than leaving the customer on a blank web view.

## Where to start

Map the payment methods, address style and language of each market before you design screens, then test the full flow with real devices and real payment methods in each country. Projects such as the [3alraf](/en/portfolio/3alraf) Arabic-first store and the multi-currency [gaming digital store](/en/portfolio/gaming-digital-store) show how different two checkouts in the same region can be. If you are planning a store, you can [request a free estimate](/en/quote).
