A customer sets your app to Arabic, places an order, and receives the shipping email in English. Nothing is broken in the usual sense: the template exists in both languages, the translation is good. The email simply went out from a queued job, or from an admin who works in English, and the code used whatever language was active at that moment.

Bilingual notifications fail in small, visible ways like this. This article covers how we get them right in Laravel: store each user's language and use it everywhere, build HTML email that holds up in right-to-left, keep Arabic SMS short enough to stay cheap, send push titles in the user's language, and test both languages before customers do.

## Store the preference, not the request

The language of the current HTTP request is the wrong source for a notification. Many notifications are sent from queued jobs, scheduled commands or webhooks, where there is no user request at all. Others are triggered by someone else: an admin shipping an order, a doctor releasing a result, a system alert.

Give every user a `locale` column. Set it at sign-up from the language they were using, let them change it in their settings, and treat it as the only answer to "which language does this person read?". For guests who leave only a phone number or email, store the language on the record you already keep, such as the order or the booking.

Laravel has a contract for exactly this. Implement `HasLocalePreference` on the notifiable model:

```php
use Illuminate\Contracts\Translation\HasLocalePreference;

class User extends Authenticatable implements HasLocalePreference
{
    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }
}
```

From then on, `$user->notify(...)` and `Mail::to($user)->send(...)` switch the application into that locale while the notification or mailable is built, and switch back afterwards. This also holds for queued notifications and mail, because the locale is remembered with the queued message.

### When there is no user model

For on-demand notifications, and for any case where you want to override the preference, set the locale explicitly with `locale()`:

```php
use Illuminate\Support\Facades\Notification;

Notification::route('mail', $order->guest_email)
    ->notify((new OrderShipped($order))->locale($order->locale));

Mail::to($order->guest_email)
    ->locale($order->locale)
    ->send(new OrderReceipt($order));
```

An explicit `locale()` on the notification wins over the user's preference, so use it deliberately.

## Write notifications that translate cleanly

Inside the notification, every visible string goes through the translator. Because Laravel has already switched locale, `__()` returns the right language without any `if ($locale === 'ar')` branches:

```php
public function toMail(object $notifiable): MailMessage
{
    return (new MailMessage)
        ->subject(__('notifications.order_shipped.subject', ['number' => $this->order->number]))
        ->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]))
        ->line(__('notifications.order_shipped.body'))
        ->action(__('notifications.order_shipped.action'), route('orders.show', $this->order));
}
```

Three details we check in review:

- **Whole sentences as keys.** Do not assemble a sentence from fragments; Arabic word order, gender and plural forms differ, and `trans_choice` needs the full sentence to handle numbers.
- **Formatted values in the user's locale.** Dates, prices and times inside the message must use the same locale and the user's time zone, not the server's. Our article on [dates, numbers and currencies in Arabic interfaces](/en/blog/dates-numbers-currencies-in-arabic-ui) covers the formatting side.
- **Links in the right language.** If your URLs carry a locale prefix, generate links to `/ar/...` for Arabic readers, so the email does not open the site in English.

## RTL-safe HTML email

Email clients are less capable than browsers, and several of them strip or ignore attributes on `<html>` and `<body>`. Put direction in more than one place.

Publish Laravel's mail templates with `php artisan vendor:publish --tag=laravel-mail`, then edit the layout in `resources/views/vendor/mail/html/`. The layout already sets `lang` from the current locale; add `dir` there and repeat it on the main tables and cells:

```blade
@php($rtl = app()->getLocale() === 'ar')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
...
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    <tr>
        <td align="{{ $rtl ? 'right' : 'left' }}"
            style="text-align: {{ $rtl ? 'right' : 'left' }}; font-family: Tahoma, Arial, sans-serif;">
            {!! Illuminate\Mail\Markdown::parse($slot) !!}
        </td>
    </tr>
</table>
```

Some practical rules for the rest of the template:

- **Tables for layout, physical alignment.** Logical CSS properties are poorly supported in email. Use `align` attributes and explicit `text-align: right` or `left`, chosen from the locale.
- **Fonts with a fallback that has Arabic.** Many email clients ignore custom web fonts, so the fallback is what most readers will actually see. Tahoma and Arial both include Arabic on common systems; end the stack with a generic family.
- **Line height.** Arabic needs more vertical room than Latin text; around 1.6 for body copy avoids clipped diacritics.
- **Isolate codes and numbers.** Order numbers, phone numbers and amounts go in `<bdi>` or a `<span dir="ltr">` so they do not reorder inside Arabic sentences.
- **Mixed content.** If a sender name or product title is in English, it still needs isolation; the paragraph direction stays RTL.

<aside data-callout="tip">

**Tip:** Send every template in both languages to real inboxes on Gmail, Outlook and Apple Mail before launch. Previews in the browser do not show what each client strips.

</aside>

## Arabic SMS: fewer characters per message

SMS has a hard limit that surprises teams. A message written only in the basic GSM 7-bit character set fits 160 characters in one segment, or 153 per segment when it is split. Any character outside that set, including every Arabic letter, switches the whole message to UCS-2 encoding: 70 characters in one segment, 67 per segment when split. Providers usually charge per segment, so a 140-character Arabic message costs three times as much as a 70-character one.

Keep Arabic SMS short: one fact and one action. "طلبك رقم 10482 في الطريق. تتبّعه من التطبيق." says enough. Put long content behind a link or in the app. A helper that estimates segments makes the cost visible in tests and in the admin screen where staff write messages:

```php
function smsSegments(string $text): int
{
    // shortcut: treats printable ASCII as GSM 7-bit and ignores the GSM extension table; check your provider's counter for exact billing
    $gsm = preg_match('/^[\x20-\x7E\r\n]*$/', $text) === 1;
    $length = $gsm ? strlen($text) : intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
    [$single, $part] = $gsm ? [160, 153] : [70, 67];

    return $length <= $single ? 1 : (int) ceil($length / $part);
}
```

Two more points. Unicode isolate characters that keep a code in order also count as characters, so use them only where reordering actually happens, and check how they render on older phones. And sender IDs, opt-out wording and allowed sending hours are set by each country and provider; follow your provider's documentation rather than assuming the rules from another market.

## Push notifications in the user's language

There are two ways to localise push. The server can build the title and body in the user's stored language, or it can send localisation keys that the app resolves on the device. The second follows the phone's system language, which is not necessarily the language the user chose in your app. We build push text on the server with the same `preferredLocale()` as email, so all channels agree.

Keep titles short enough to survive truncation on the lock screen, and put the important word first. For broadcasts such as offers, subscribe devices to a topic per language, for example `offers_ar` and `offers_en`, and update the subscription when the user changes language. Our article on [Flutter push notifications with Firebase](/en/blog/flutter-push-notifications) covers the app side.

## Test both languages

The notification fake records the locale each notification was sent in, and passes it to your assertion callback:

```php
public function test_shipping_email_uses_the_customers_language(): void
{
    Notification::fake();
    $admin = User::factory()->admin()->create(['locale' => 'en']);
    $order = Order::factory()->for(User::factory()->create(['locale' => 'ar']))->create();

    $this->actingAs($admin)->post(route('admin.orders.ship', $order));

    Notification::assertSentTo(
        $order->user,
        OrderShipped::class,
        fn ($notification, $channels, $notifiable, $locale) => $locale === 'ar',
    );
}
```

Add a test that renders each template in Arabic and checks for `dir="rtl"` and the absence of missing translation keys, and a test that fails if an Arabic SMS template exceeds two segments.

## Where to start

- Add a `locale` column to users and any guest records, and implement `HasLocalePreference`.
- Search for notifications sent from admin actions, jobs and schedules, and confirm none rely on the request language.
- Publish the mail layout and set `dir` and alignment from the locale.
- Rewrite Arabic SMS templates to fit one segment where possible.
- Build push text on the server from the stored preference.
- Send every template in both languages to real devices and inboxes before launch.
