Forms are where users do the work: sign up, pay, book, apply. Building accessible forms for a product that runs in both Arabic and English adds a layer most checklists skip: text direction, Arabic-Indic digits, names that do not fit a first/last split, and error messages that need to be clear in two languages.

This guide walks through the details that make a bilingual form usable with a screen reader, a keyboard and an Arabic phone keyboard, with an HTML example and a small Laravel snippet for normalising input on the server.

## Labels people can always see

Every field needs a visible `<label>` connected to the input with `for` and `id`. Placeholder-only fields look clean in a mockup but fail in use: the hint disappears as soon as the user types, contrast is usually too low, and some assistive technology does not treat a placeholder as a reliable label.

- Keep labels short and specific: "Mobile number" is better than "Contact".
- Put format hints in a separate line connected with `aria-describedby`, not inside the placeholder.
- Write labels in the page language. The form inherits `lang` and `dir` from the page, so set them correctly on `<html>`.

## Fields that stay left-to-right

In an Arabic interface most text flows right to left, but some values are always LTR: email addresses, URLs, usernames, phone numbers, card numbers and codes. If those inputs inherit `dir="rtl"`, the cursor jumps around and characters like `@`, `+` and `.` appear in the wrong place while typing.

Set `dir="ltr"` on those inputs explicitly. The label stays in Arabic and aligned with the rest of the form; only the input content is LTR. Pair it with the right `type` and `inputmode` so mobile users get the correct keyboard: `type="email"`, `type="tel"`, `type="url"`, or `inputmode="numeric"` for codes.

For free-text fields where the user might type either language (a company name, a message), use `dir="auto"` so the browser picks the direction from the first strong character.

## An accessible bilingual form in HTML

Here is a trimmed Arabic form showing labels, direction, hints, autocomplete and an error message connected to its field:

```html
<form method="post" action="/ar/contact" novalidate>
  <div role="alert" id="form-errors" tabindex="-1">يوجد خطأ واحد في النموذج.</div>

  <label for="full_name">الاسم الكامل <span aria-hidden="true">*</span></label>
  <input id="full_name" name="full_name" type="text" autocomplete="name" dir="auto" required>

  <label for="email">البريد الإلكتروني <span aria-hidden="true">*</span></label>
  <input id="email" name="email" type="email" dir="ltr" autocomplete="email" required
         aria-invalid="true" aria-describedby="email-error">
  <p id="email-error">أدخل بريدًا إلكترونيًا صحيحًا، مثل name@example.com</p>

  <label for="phone">رقم الجوال مع رمز الدولة</label>
  <input id="phone" name="phone" type="tel" dir="ltr" inputmode="tel"
         autocomplete="tel" aria-describedby="phone-hint">
  <p id="phone-hint">مثال: +20 100 123 4567</p>

  <button type="submit">إرسال</button>
</form>
```

The `required` attribute tells assistive technology the field is mandatory; the visual asterisk is hidden from screen readers to avoid it being read aloud as "star".

## Error messages that help

A good error message is connected to its field, announced, and tells the user how to fix the problem in their own language.

- **Connect it.** Reference the message's `id` from the input's `aria-describedby` and set `aria-invalid="true"` on the invalid field.
- **Announce it.** After a failed submit, show a short summary at the top, mark it with `role="alert"` or move focus to it, and link each item to its field.
- **Explain the fix.** "Invalid input" helps nobody. "Enter the phone number with the country code, for example +966…" does.
- **Keep what the user typed.** Never clear the form after a validation error.

In Laravel, server-side messages come from the language files. Publish the defaults with `php artisan lang:publish`, then add `lang/ar/validation.php` with Arabic messages and an `attributes` array so field names read naturally, for example mapping `email` to «البريد الإلكتروني». The active locale decides which file is used, so the same `FormRequest` produces English or Arabic errors. The [Laravel localization docs](https://laravel.com/docs/localization) cover the file layout.

## Names, phones and digits

### Names

Do not force a first name / last name split. Many Arabic names have several parts (personal name, father's name, grandfather's name, family name), and people may write them in Arabic or Latin script. A single "Full name" field with `autocomplete="name"` works for almost everyone. If you really need a short form for greetings, ask for it separately ("What should we call you?").

### Phone numbers

Ask for the country code explicitly, either as a separate selector or as part of the field with a clear hint. Accept spaces, dashes and a leading `+` or `00`, then normalise on the server.

### Arabic-Indic digits

Users on Arabic keyboards often type digits as ٠١٢٣ (Arabic-Indic) or ۰۱۲۳ (Eastern Arabic-Indic, common on Persian and Urdu layouts). Rejecting them as "not a number" is a frustrating and avoidable error. Convert them before validation:

```php
<?php

namespace App\Support;

final class Digits
{
    private const MAP = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function toLatin(string $value): string
    {
        return strtr($value, self::MAP);
    }
}
```

Call it from `prepareForValidation()` in your form request, for example `$this->merge(['phone' => Digits::toLatin((string) $this->input('phone'))]);`, so validation rules and storage always see Latin digits.

## Dates and calendars

Be explicit about format. "01/02/2026" means different dates to different readers, so show the expected format in the hint or use separate day, month and year fields, or a native `type="date"` input where it fits.

Some products also need the Hijri calendar, for example for government-related dates in Saudi Arabia. If you do, decide which calendar the stored value uses (store one canonical form, usually Gregorian), label the field clearly, and display the other calendar as a helper rather than mixing both in one input.

## Required fields, focus and keyboard

- **Required fields:** mark them consistently (an asterisk with a legend explaining it, or the word "optional" on the rest) and use the `required` attribute.
- **Focus order:** follow the visual order. In RTL the visual order mirrors, and the DOM order normally does too, so avoid CSS tricks that reorder fields visually without changing the source.
- **Visible focus:** do not remove focus outlines; restyle them if needed.
- **Autocomplete:** use standard tokens such as `name`, `email`, `tel`, `street-address`, `postal-code` and `bday`. They speed up entry and help users with motor or memory difficulties.

The W3C's [forms tutorial](https://www.w3.org/WAI/tutorials/forms/) is a good reference for the underlying patterns. For layout mirroring, see our [RTL design checklist](/en/blog/rtl-design-checklist); for payment fields specifically, see [designing checkout for MENA](/en/blog/designing-checkout-for-mena).

<aside data-callout="tip">

**Tip:** Test every form once with only a keyboard and once with a screen reader in each language. Most problems show up in the first few minutes.

</aside>

## Where to start

Audit your most important form first, usually sign-up or checkout: visible labels, LTR fields, connected error messages, digit normalisation and autocomplete. If you want help building accessible bilingual forms into a Laravel product, our [web development team](/en/services/web-development) can help, or [get in touch](/en/contact).
