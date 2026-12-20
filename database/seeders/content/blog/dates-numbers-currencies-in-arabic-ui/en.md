An Arabic interface can be perfectly mirrored and still feel wrong the moment it shows a price, a date or a phone number. The digits are in a style the reader does not use, the currency sits on the wrong side, a delivery time is off by an hour, or an order number turns itself around in the middle of a sentence. None of these are translation problems. They are formatting decisions that nobody made on purpose.

This article covers the decisions we make on every bilingual product: which digits to show, where the currency goes, which calendar and time zone to use, and how to keep numbers readable inside right-to-left text. The examples use the browser's `Intl` API and PHP's `intl` extension, which both rely on the ICU library and its locale data.

## Store raw values, format at the edge

The rule that makes everything else easy: the database never holds formatted text.

- **Amounts** are integers in minor units (piastres, halalas, fils) plus an ISO currency code such as `EGP` or `SAR`.
- **Moments in time** are stored in UTC. The user's time zone is stored separately as an IANA name such as `Africa/Cairo`.
- **Phone numbers** are stored in E.164 form (`+201001234567`).
- **Calendar-only dates**, such as a date of birth, are stored as plain dates with no time and no zone.

Formatting happens at the last moment, in the user's locale, in the view or the API client. This is what lets the same order show "EGP 1,500.00" to one user and "١٬٥٠٠٫٠٠ ج.م." to another without either value being wrong.

## Arabic-Indic or Latin digits

Arabic has two digit sets in common use: Western Arabic digits (0 1 2 3) and Eastern Arabic, or Arabic-Indic, digits (٠ ١ ٢ ٣). There is no single correct choice. Many Egyptian and Gulf digital products show Western digits, especially in finance and commerce, while government services and editorial content often use Arabic-Indic digits. Decide per product and per market, write it down, and apply it everywhere: prices, dates, counters, charts and invoices.

What you should not do is let the default decide for you. The locale data behind `Intl` and PHP picks a numbering system per locale, and the defaults vary:

```js
new Intl.NumberFormat('ar-EG').format(1234567.5); // "١٬٢٣٤٬٥٦٧٫٥"
new Intl.NumberFormat('ar-SA').format(1234567.5); // "١٬٢٣٤٬٥٦٧٫٥"
new Intl.NumberFormat('ar-AE').format(1234567.5); // "1,234,567.5"
```

The bare `ar` locale is worse: in our tests it produced Arabic-Indic digits with ICU 74 (PHP 8.3) and Latin digits with ICU 78 (Node 20). The same code can change its output after a runtime upgrade. Always state the numbering system explicitly:

```js
const latn = new Intl.NumberFormat('ar-EG', { numberingSystem: 'latn' });
latn.format(1234567.5); // "1,234,567.5"

// The same choice as a locale extension
new Intl.NumberFormat('ar-EG-u-nu-latn').format(1234567.5);
```

In PHP the equivalent is the `@numbers=` keyword on the locale:

```php
$latn = new NumberFormatter('ar_EG@numbers=latn', NumberFormatter::DECIMAL);
$arab = new NumberFormatter('ar_EG@numbers=arab', NumberFormatter::DECIMAL);
```

Whatever you display, accept both digit sets on input and normalise them on the server before validation. Our [RTL design checklist](/en/blog/rtl-design-checklist) includes a small helper for that.

## Currency symbol and code placement

In Arabic locales the currency usually follows the amount, and the symbol is the Arabic abbreviation:

```js
const egp = new Intl.NumberFormat('ar-EG', {
  style: 'currency',
  currency: 'EGP',
  numberingSystem: 'latn',
});
egp.format(1500); // "1,500.00 ج.م." (with invisible direction marks)
```

The English formatter for the same market gives "EGP 1,500.00". Let the formatter place the symbol rather than concatenating strings yourself, and keep two details in mind:

- The output contains invisible Unicode direction marks (U+200F). That is correct for display, but tests that compare against a typed string will fail. Compare against the formatter's own output, or strip the marks in the assertion.
- When a page lists several currencies, or the audience is international, the ISO code (`currencyDisplay: 'code'`) is less ambiguous than a local abbreviation. Many Gulf currencies are written in similar ways, and a reader should never have to guess.

Pass the amount in major units to the formatter (`total_minor / 100` for a currency with two decimals), and never round inside the template.

## Gregorian and Hijri calendars

Most commercial products in Egypt and the Gulf run on the Gregorian calendar, and many readers also expect the Hijri date in some contexts: Saudi government-related documents, religious occasions, Ramadan schedules. In the ICU versions we tested, `ar-SA` defaults to the Gregorian calendar, so if you need Hijri, ask for it:

```js
const hijri = new Intl.DateTimeFormat('ar-SA-u-ca-islamic-umalqura', {
  dateStyle: 'long',
  timeZone: 'Asia/Riyadh',
});
hijri.format(new Date('2026-03-20T12:00:00Z')); // "١ شوال ١٤٤٧ هـ"
```

PHP has one trap here. `IntlDateFormatter` ignores the `@calendar=` keyword unless you also pass `IntlDateFormatter::TRADITIONAL` as the calendar argument; without it you silently get a Gregorian date.

```php
$hijri = new IntlDateFormatter(
    'ar_SA@calendar=islamic-umalqura',
    IntlDateFormatter::LONG,
    IntlDateFormatter::NONE,
    'Asia/Riyadh',
    IntlDateFormatter::TRADITIONAL,
);

echo $hijri->format(new DateTimeImmutable('2026-03-20 12:00', new DateTimeZone('UTC')));
// ١ شوال ١٤٤٧ هـ
```

Umm al-Qura is a calculated calendar. Dates that depend on moon sighting, such as the start of Ramadan or Eid, can differ from it by a day, so do not hard-code business rules on a computed Hijri date when the official announcement is what counts.

<aside data-callout="warning">

**Warning:** If you show both calendars, label them. A date like "١ شوال" next to "٢٠ مارس" is clear; two unlabelled dates in the same style are not.

</aside>

## Time zones and Carbon

Store UTC, convert per user. Egypt observes daylight saving time and Saudi Arabia does not, so the offset between Cairo and Riyadh changes during the year. Never store an offset like `+02:00` as the user's zone; store the IANA name and let the time zone database do the work.

For simple Arabic dates in Laravel, Carbon's `translatedFormat` is enough. It translates month and day names and keeps Latin digits:

```php
$order->created_at
    ->timezone($user->timezone)
    ->locale('ar')
    ->translatedFormat('l j F Y، g:i A');
// الجمعة 20 مارس 2026، 12:30 م
```

If the product uses Arabic-Indic digits, or needs Hijri dates, use `IntlDateFormatter` instead, because Carbon does not convert digits in this method. Note also that month names vary by region: Egypt uses "مارس", while the Levant uses "آذار". Pick the locale that matches your audience, not just `ar`.

## Keeping numbers readable inside RTL text

Phone numbers, order IDs, IBAN fragments and amounts are read left to right even in an Arabic sentence. The Unicode bidirectional algorithm usually handles a lone number, but it gets confused at the edges: a leading `+`, a trailing `#`, hyphens, or a number next to a Latin word can end up on the wrong side.

In HTML, isolate them:

```html
<p>سنتصل بك على <bdi dir="ltr">+20 100 123 4567</bdi> خلال ساعة.</p>
<p>رقم الطلب <bdi>#10482</bdi> في الطريق إليك.</p>
```

`<bdi>` isolates its content from the surrounding text; adding `dir="ltr"` also fixes the direction inside it, which phone numbers and codes need.

Plain-text channels have no HTML: SMS, push notifications, PDF text, CSV exports. There, use the Unicode isolate characters. First Strong Isolate (U+2068) and Pop Directional Isolate (U+2069) wrap a value and let its own content decide its direction; Left-to-Right Isolate (U+2066) forces LTR.

```php
function ltr(string $value): string
{
    return "\u{2066}{$value}\u{2069}";
}

$text = __('sms.order_shipped', ['order' => ltr('#10482')]);
```

The same idea matters in [bilingual notifications](/en/blog/bilingual-notifications), where amounts and codes land inside short Arabic messages.

<aside data-callout="tip">

**Tip:** Put isolation in the formatting helpers, not in each template. If `formatPhone()` always returns an isolated string, nobody has to remember.

</aside>

## Where to start

- Write down, per market: digit set, currency display (symbol or code), calendar, and the locale string you pass to formatters.
- Set `numberingSystem` or `@numbers=` explicitly everywhere; remove reliance on defaults.
- Store amounts in minor units with a currency code, moments in UTC, zones as IANA names.
- Pass `IntlDateFormatter::TRADITIONAL` whenever you request a Hijri date in PHP.
- Wrap phone numbers, IDs and codes in `<bdi>` or Unicode isolates through shared helpers.
- Test with real values: long amounts, negative numbers, dates around daylight-saving changes, and a phone number at the start of an Arabic sentence.
