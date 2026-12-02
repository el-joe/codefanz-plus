Flutter has some of the best built-in right-to-left support of any UI toolkit, yet many RTL apps in Flutter still ship with back arrows pointing the wrong way, padding on the wrong side and prices in the wrong digits. The framework does most of the work. The bugs come from the few places where developers hard-code a direction.

This guide walks through a setup that makes Arabic a first-class language from the first commit: localization wiring, ARB files, directional layout, icons, number and date formatting, fonts and tests.

## Wire up localization in MaterialApp

Start by adding the localization packages to `pubspec.yaml` and enabling code generation:

```yaml
dependencies:
  flutter:
    sdk: flutter
  flutter_localizations:
    sdk: flutter
  intl: any

flutter:
  generate: true
```

Pin `intl` to the version your Flutter SDK expects (`flutter pub add intl` picks a compatible one). `flutter_localizations` provides `GlobalMaterialLocalizations`, `GlobalWidgetsLocalizations` and `GlobalCupertinoLocalizations`: translated strings for built-in widgets such as date pickers, plus the text direction for each locale.

```dart
return MaterialApp(
  onGenerateTitle: (context) => AppLocalizations.of(context)!.appTitle,
  localizationsDelegates: const [
    AppLocalizations.delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
  ],
  supportedLocales: const [Locale('en'), Locale('ar')],
  locale: const Locale('ar'),
  home: const OrdersPage(),
);
```

The generated class also exposes `AppLocalizations.localizationsDelegates` and `AppLocalizations.supportedLocales` if you prefer not to list them by hand. Leave `locale` unset to follow the device language, or drive it from a user setting.

## Strings in ARB files with gen-l10n

Flutter's `gen-l10n` tool turns ARB (JSON) files into a typed Dart class. Add an `l10n.yaml` at the project root:

```yaml
arb-dir: lib/l10n
template-arb-file: app_en.arb
output-localization-file: app_localizations.dart
```

Then the template file, `lib/l10n/app_en.arb`:

```json
{
  "@@locale": "en",
  "appTitle": "Orders",
  "itemsCount": "{count, plural, =0{No items} =1{One item} other{{count} items}}",
  "@itemsCount": {
    "placeholders": {
      "count": {"type": "int"}
    }
  }
}
```

And `lib/l10n/app_ar.arb`. Arabic has more plural forms than English (zero, one, two, few, many, other), and ICU message syntax handles all of them:

```json
{
  "@@locale": "ar",
  "appTitle": "الطلبات",
  "itemsCount": "{count, plural, =0{لا توجد عناصر} =1{عنصر واحد} =2{عنصران} few{{count} عناصر} many{{count} عنصرًا} other{{count} عنصر}}"
}
```

Run `flutter gen-l10n` (or just `flutter run`), then use `AppLocalizations.of(context)!.itemsCount(3)` in widgets. In current Flutter versions, the generated files are written into your project next to the ARB files. Older projects imported them from `package:flutter_gen/gen_l10n/app_localizations.dart`. Check the [official internationalization guide](https://docs.flutter.dev/ui/accessibility-and-internationalization/internationalization) for the setup that matches your SDK.

## Direction comes from the locale

You don't need to wrap screens in `Directionality` yourself. Once the Arabic locale is active and `GlobalWidgetsLocalizations` is loaded, `MaterialApp` sets `TextDirection.rtl` for the whole tree. `Row` children flow from right to left, `ListTile` puts the leading widget on the right, the drawer opens from the right and the back button flips.

That only holds if your own code doesn't fight it. The rule is simple: **think in start and end, never left and right.**

## Use directional widgets everywhere

Flutter has a directional twin for most layout primitives:

| Avoid | Use instead |
| --- | --- |
| `EdgeInsets.only(left: 16)` | `EdgeInsetsDirectional.only(start: 16)` |
| `Alignment.centerLeft` | `AlignmentDirectional.centerStart` |
| `Positioned(left: 12)` | `PositionedDirectional(start: 12)` |
| `BorderRadius.only(topLeft: ...)` | `BorderRadiusDirectional.only(topStart: ...)` |
| `TextAlign.left` | `TextAlign.start` |

In practice:

```dart
return Stack(
  children: [
    Padding(
      padding: const EdgeInsetsDirectional.only(start: 16, end: 8),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: Text(title, textAlign: TextAlign.start),
      ),
    ),
    const PositionedDirectional(
      top: 8,
      end: 8,
      child: Icon(Icons.favorite_border),
    ),
  ],
);
```

A quick search for `left:`, `right:`, `centerLeft` and `centerRight` in a code review catches most regressions. It's the same idea as CSS logical properties on the web, which we describe in [one stylesheet for LTR and RTL](/en/blog/css-logical-properties-for-rtl).

## Mirror directional icons and images

Icons that point somewhere (back, forward, send, a chevron in a list row, "next" in a stepper) must flip in RTL. Icons that depict real objects (a clock, a checkmark, a play button, a phone) must not.

Some Material icons, such as `Icons.arrow_back`, are already marked to follow the text direction. For others, flip explicitly:

```dart
class DirectionalIcon extends StatelessWidget {
  const DirectionalIcon(this.icon, {super.key});

  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final isRtl = Directionality.of(context) == TextDirection.rtl;
    return Transform.flip(flipX: isRtl, child: Icon(icon));
  }
}
```

For images, `Image.asset(..., matchTextDirection: true)` mirrors the picture in RTL, which is useful for illustrations with a clear direction of movement. Our [RTL design checklist](/en/blog/rtl-design-checklist) has a fuller list of what should and shouldn't mirror.

## Numbers, dates and currency with intl

Never build a price with string concatenation. Use `intl` formatters with an explicit locale:

```dart
import 'package:intl/intl.dart';

String formatPrice(num amount, String locale) =>
    NumberFormat.currency(locale: locale, symbol: 'EGP ').format(amount);

String formatOrderDate(DateTime date, String locale) =>
    DateFormat.yMMMMd(locale).format(date);
```

Pass `Localizations.localeOf(context).toString()` as the locale. Arabic locales differ in whether they use Western (0-9) or Arabic-Indic digits by default, and the result depends on the locale data in your `intl` version. Decide which digits your audience expects, then check the output on a real screen rather than assuming. In plain Dart tests outside a `MaterialApp`, call `initializeDateFormatting()` from `package:intl/date_symbol_data_local.dart` before formatting dates.

<aside data-callout="warning">

**Warning:** Mixed-direction strings, such as an Arabic sentence that contains an order number, a phone number or an English product name, can render in a surprising order. Keep such values in separate `Text` widgets where possible, and test them with real data, not placeholders.

</aside>

## Arabic fonts

The platform's default Arabic fallback font often doesn't match your brand or weight scale. Bundle a font designed for Arabic and declare it in `pubspec.yaml`:

```yaml
flutter:
  fonts:
    - family: Cairo
      fonts:
        - asset: assets/fonts/Cairo-Regular.ttf
        - asset: assets/fonts/Cairo-Bold.ttf
          weight: 700
```

Then set `fontFamily` in your `ThemeData`, either for Arabic only or for both languages if the font has good Latin glyphs. Arabic text usually needs a slightly larger size or line height than Latin at the same nominal size, so review both languages side by side.

## Test both directions

Make RTL part of the test suite so it can't silently regress:

```dart
testWidgets('orders page lays out right-to-left in Arabic', (tester) async {
  await tester.pumpWidget(
    MaterialApp(
      locale: const Locale('ar'),
      localizationsDelegates: AppLocalizations.localizationsDelegates,
      supportedLocales: AppLocalizations.supportedLocales,
      home: const OrdersPage(),
    ),
  );
  await tester.pumpAndSettle();

  final context = tester.element(find.byType(OrdersPage));
  expect(Directionality.of(context), TextDirection.rtl);
  expect(find.text('الطلبات'), findsWidgets);
});
```

Run the same widget tests with `Locale('en')` and `Locale('ar')`, and consider golden tests for key screens in both directions. Then do a manual pass on a device with the system language set to Arabic: that catches keyboard, date picker and notification issues the tests miss.

## Where to start

Add `flutter_localizations` and ARB files on day one, ban `left`/`right` in layout code, and add an Arabic widget test for every new screen. If you're planning an Arabic-first or bilingual app and want a team that builds this way by default, see our [mobile app development](/en/services/mobile-app-development) service or [request a free estimate](/en/quote).
