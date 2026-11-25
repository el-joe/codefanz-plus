Launch day for an online store is rarely ruined by the big features. It is ruined by a refund that was never tested, an Arabic product page with a broken layout, a webhook pointed at the staging server, or a backup nobody has ever restored. This e-commerce launch checklist collects those small, unglamorous items in one place, with a particular eye on bilingual Arabic and English stores.

Work through it with the whole team a week or two before launch, not the night before. Every unchecked item should have an owner and a date, or a conscious decision to accept the risk.

## Catalogue and content

The catalogue is what customers actually see, in both languages.

- [ ] Every product has a name and description in Arabic and English, written for each audience rather than machine-translated and left unreviewed.
- [ ] Slugs exist for both locales and are stable; changing them after launch means redirects.
- [ ] Images have meaningful alt text in each language.
- [ ] Categories, filters, sizes and colour names are translated, including values stored in attributes.
- [ ] Prices, currency symbols and number formats display correctly in both locales.
- [ ] Out-of-stock, pre-order and discontinued products behave the way the business expects.

## RTL and bilingual QA

Test the Arabic store as its own product, not as a translated copy.

- [ ] Layout mirrors correctly: navigation, breadcrumbs, carousels, icons with direction, and progress steps in checkout.
- [ ] Mixed content (Latin brand names, SKUs, phone numbers inside Arabic text) reads in the right order.
- [ ] Forms accept Arabic names and addresses, and validation messages appear in the active language.
- [ ] The language switcher keeps the customer on the equivalent page, not the homepage.
- [ ] Real devices were used for testing, including mid-range Android phones, not only flagship devices.

## Payments, refunds and webhooks

Payments deserve more testing time than any other area.

- [ ] Every payment method was tested end to end in the provider's sandbox: success, failure, cancellation and timeout.
- [ ] At least one real, low-value transaction was made on the live account with a real card or wallet, then refunded.
- [ ] Full and partial refunds work from the admin panel and are reflected in the order and the gateway dashboard.
- [ ] Webhook URLs point at production, signatures are verified, and duplicate notifications do not create duplicate orders.
- [ ] Cash on delivery, if offered, has clear rules for confirmation, limits and failed deliveries.
- [ ] Live API keys are stored as environment secrets, never in the repository.

If you have not settled on a provider yet, our guide to [choosing a payment gateway in Egypt and the Gulf](/en/blog/choosing-a-payment-gateway-egypt-gulf) covers the main trade-offs, and [designing checkout for MENA](/en/blog/designing-checkout-for-mena) covers the payment page itself.

<aside data-callout="warning">

**Warning:** A sandbox only proves your integration matches the provider's test environment. Only a live transaction proves the merchant account, settlement and live keys are configured correctly.

</aside>

## Shipping, taxes and legal pages

- [ ] Shipping zones, fees and free-shipping thresholds match what the business agreed with its couriers.
- [ ] Delivery estimates are shown honestly per zone.
- [ ] VAT or other taxes are calculated and displayed as required in each market where you sell, and invoices show what local rules require. Confirm the details with an accountant.
- [ ] Terms and conditions, privacy policy, and return and refund policy exist in both languages and have been reviewed by legal counsel.
- [ ] Policies match how operations actually work; a fourteen-day return policy that the warehouse does not know about is a future dispute.

## Notifications in both languages

- [ ] Order confirmation, shipping, delivery, cancellation and refund emails exist in Arabic and English and are sent in the customer's chosen language.
- [ ] Emails render correctly in RTL in common mail clients.
- [ ] SMS or WhatsApp messages, if used, are approved by the provider and fit length limits in Arabic.
- [ ] The sender domain has SPF, DKIM and DMARC configured so emails do not land in spam.
- [ ] Password reset and account emails work and are localised.

## SEO, analytics and consent

- [ ] Each page has `hreflang` links between its Arabic and English versions, plus a self-reference.
- [ ] An XML sitemap includes both locales and is submitted in Google Search Console.
- [ ] If you are replacing an old store, every important old URL has a permanent redirect to its new equivalent.
- [ ] Titles and meta descriptions exist for products and categories in both languages.
- [ ] Analytics records purchases with correct values and currency, verified with a test order.
- [ ] A consent banner, where required, actually controls which scripts load.

Our article on [technical SEO for bilingual websites](/en/blog/technical-seo-for-bilingual-websites) goes deeper into `hreflang`, canonical URLs and localised slugs.

## Performance and security

- [ ] Product images are resized and served in modern formats; category pages load quickly on a mobile connection.
- [ ] Caching is configured, and queues and the scheduler are running in production.
- [ ] Admin accounts use two-factor authentication, and staff roles have only the permissions they need.
- [ ] Login, checkout and coupon endpoints are rate limited.
- [ ] Automated backups run, and someone has restored one to a separate environment to prove it works.
- [ ] Error tracking and uptime monitoring alert a real person.
- [ ] Debug mode is off and test accounts are removed or disabled.

## Support and operations

- [ ] Customer support channels (phone, email, WhatsApp, chat) are staffed, with working hours published.
- [ ] Support staff have admin access to look up orders and process refunds.
- [ ] Stock levels are accurate, and there is a clear process for syncing them with any warehouse or ERP.
- [ ] A fulfilment runbook describes, step by step, how an order moves from paid to packed to shipped, and who handles exceptions.
- [ ] Coupons and launch promotions have been tested, including their expiry and usage limits.

## Launch day: monitoring and rollback

- [ ] Launch at a time when the team is available for several hours afterwards, not late on the last working day before a weekend.
- [ ] A named person watches errors, payment success and order volume during the first hours.
- [ ] The rollback plan is written down: how to revert the deployment, how to put the store in maintenance mode, and who decides.
- [ ] DNS changes were made early enough to propagate, with a low TTL beforehand.
- [ ] The first real orders are checked by hand, from payment through to the warehouse.

## Where to start

Copy this list into your project tracker, assign each item, and treat the unchecked ones as launch blockers until someone decides otherwise. If you want help preparing a bilingual store for launch, our [web development](/en/services/web-development) team is happy to talk it through; you can [contact us](/en/contact) any time.
