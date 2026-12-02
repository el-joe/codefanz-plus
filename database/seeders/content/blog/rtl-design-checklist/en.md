Flipping a layout with `dir="rtl"` takes one attribute. Making an interface feel native to an Arabic reader takes a lot more: deciding which icons turn around and which must not, how numbers are written, what happens when an English product name lands in the middle of an Arabic sentence, and why the email field should still type left to right. This RTL design checklist collects the decisions we revisit on every bilingual product, so you can make them once, on purpose, instead of discovering them in QA.

The list applies equally to websites and mobile apps. The implementation details differ, but the design questions are the same whether you ship in a browser or on a phone.

## Start with the document direction

Everything else depends on declaring direction and language correctly at the root. On the web, that means `<html lang="ar" dir="rtl">`, not a CSS rule that sets `direction: rtl` on the body. The `dir` attribute is semantic: it tells the browser, screen readers and search engines how the content flows, and it is what layout engines such as flexbox and grid read when they decide where "start" is.

Once the root is right, write your styles in terms of start and end rather than left and right. Our guide to [CSS logical properties](/en/blog/css-logical-properties-for-rtl) covers that side in detail; this article stays with the design decisions.

## What should mirror

Mirroring follows meaning, not geometry. If an element expresses reading order or movement through content, it flips.

- **Layout order.** Sidebars, the logo position in the header, the primary column, and the order of cards in a row all start from the right.
- **Navigation.** Menus, tabs and bottom navigation read right to left. The first tab sits on the right.
- **Back and forward arrows.** "Back" points right in Arabic, because the previous page is behind you in reading order. "Next" points left.
- **Progress steps and wizards.** Step 1 is on the right; the progress line fills toward the left.
- **Sliders and carousels.** Swiping to see the next item moves from left to right, and the "next" control sits on the left.
- **Breadcrumb separators.** Chevrons between crumbs point left, toward the deeper page.
- **Directional icons.** Anything that implies motion along the reading line: reply, send, undo/redo, "open in new", list indentation, text-alignment icons, a chat bubble's tail.

## What must not mirror

Some elements are tied to the physical world or to a global convention, and flipping them makes the interface look wrong rather than localized.

- **Logos and brand marks.** A logo is an image of a brand, not a direction. Never flip it.
- **Media playback controls.** Play, fast-forward and rewind describe the direction of the media timeline, which is universal. Keep them as they are, along with the playback progress bar.
- **Clocks and circular progress.** Clocks run clockwise everywhere. Refresh and loading spinners should not reverse either.
- **Checkmarks.** A check is not directional; a mirrored check looks like a typo.
- **Phone numbers, codes and IDs.** Order numbers, card fragments, OTP inputs and phone numbers are read left to right, even inside Arabic text.
- **Code and technical strings.** Code snippets, terminal output, file paths and URLs stay LTR.
- **Images of real objects.** Product photos, a person facing a direction, a right-handed guitar. Flipping them changes the object.

### Charts need a decision

Charts are the grey area. There is no single convention for time axes in Arabic interfaces: many financial and analytics products keep time flowing left to right because the data, exports and the habits of their users come from that convention, while others reverse the axis to match reading order. Both are defensible. What is not defensible is mixing them across screens. Pick one rule for the product, document it, and apply it everywhere. Whatever you choose, mirror the surrounding chrome: legends, axis titles, tooltips and filter controls should follow the RTL layout.

## Text alignment and numerals

Arabic text aligns to the right, which `text-align: start` handles automatically once `dir` is set. Avoid centred body text in Arabic for the same reasons you avoid it in English, and avoid justified text unless your font and renderer handle kashida well; plain stretched word spacing often looks patchy.

Numerals are a product decision, not a technical default.

| Option | Looks like | Typical fit |
| --- | --- | --- |
| Western Arabic digits | 0 1 2 3 4 5 | Many Egyptian and Gulf digital products, finance, anything mixed with English |
| Eastern Arabic digits | ٠ ١ ٢ ٣ ٤ ٥ | Editorial content, government services, products for audiences that expect them |

Choose one per locale and be consistent across prices, dates, counters and charts. Whatever you display, accept both on input: users will type Eastern digits on an Arabic keyboard. Normalize them on the server before validation.

```php
function normalizeDigits(string $value): string
{
    $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $western = str_split('0123456789');

    return str_replace($persian, $western, str_replace($eastern, $western, $value));
}
```

## Mixed-direction text

Real Arabic content is full of English: brand names, usernames, URLs, emails, version numbers. The Unicode bidirectional algorithm handles most of it, but it guesses wrong at the edges, typically moving punctuation or numbers to the wrong side of a Latin word.

Two tools fix most cases:

- **`<bdi>`** isolates a piece of text whose direction you do not control, such as a username or a product title from the database.
- **`dir="auto"`** lets the browser pick direction from the first strong character, which suits user-generated content like comments and reviews.

```html
<p>تم إرسال رمز التحقق إلى <bdi>support@example.com</bdi> بنجاح.</p>

<p>علّق <bdi>Ahmed_99</bdi> على الطلب رقم <bdi>#10482</bdi>.</p>

<div class="review" dir="auto">
  Great service, fast delivery!
</div>
```

The [MDN reference for bdi](https://developer.mozilla.org/en-US/docs/Web/HTML/Element/bdi) has more examples of what goes wrong without isolation.

## Form fields that stay LTR

Labels, help text and error messages follow the page direction. Some values do not.

```html
<label for="email">البريد الإلكتروني</label>
<input id="email" type="email" dir="ltr" autocomplete="email">

<label for="phone">رقم الجوال</label>
<input id="phone" type="tel" dir="ltr" inputmode="tel" autocomplete="tel">

<label for="name">الاسم الكامل</label>
<input id="name" type="text" dir="auto" autocomplete="name">
```

Email, URL, phone, card number and OTP fields should be `dir="ltr"`, because their content is always read left to right. Many teams still align the text in those fields to the right edge so the form looks aligned in RTL; that is a visual choice, while the typing direction stays LTR. Name and address fields get `dir="auto"`, since people may write them in either script.

<aside data-callout="tip">

**Tip:** Test password and OTP fields with an Arabic keyboard active. Cursor jumps and reversed digits show up there first.

</aside>

## Truncation, line height and real content

- **Truncation.** Ellipsis appears at the end of the line, which in RTL is the left side. Check that `text-overflow` and line clamping behave in both directions, especially in cards with mixed-language titles.
- **Line height.** Arabic has tall ascenders, deep descenders and diacritics. Line heights tuned for Latin often clip marks or crowd lines. Our article on [Arabic typography on the web](/en/blog/arabic-typography-on-the-web) covers sizes and spacing.
- **Length.** Arabic strings are not consistently shorter or longer than English; they are different. Buttons and tabs need room in both.
- **Real content.** Lorem ipsum hides every issue in this list. Test with real Arabic copy: long names, mixed English terms, prices, dates, and user-written text with typos and emoji.

## Where to start

For native apps, the same list applies with platform tools; see our guide to [building RTL apps in Flutter](/en/blog/building-rtl-apps-in-flutter).

Run the list against your three most-used screens in Arabic before touching the rest; most problems repeat. If you are planning a bilingual [website](/en/services/web-development) or [mobile app](/en/services/mobile-app-development) and want a second pair of eyes on the RTL side, you can [request a free estimate](/en/quote).
