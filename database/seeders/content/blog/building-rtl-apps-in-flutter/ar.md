يقدّم Flutter واحدًا من أفضل أنظمة دعم الاتجاه من اليمين لليسار (RTL) بين أدوات بناء الواجهات، ومع ذلك تصل تطبيقات عربية كثيرة إلى المتاجر وسهم الرجوع فيها يشير إلى الجهة الخطأ، والمسافات على الجانب الخطأ، والأسعار بأرقام لا يتوقعها المستخدم. الإطار يقوم بأغلب العمل، والأخطاء تأتي من المواضع القليلة التي يثبّت فيها المطوّر الاتجاه يدويًا.

في هذا الدليل نمرّ على إعداد يجعل العربية لغة أساسية منذ أول سطر: ربط الترجمة، وملفات ARB، والتخطيط الاتجاهي، والأيقونات، وتنسيق الأرقام والتواريخ، والخطوط، والاختبارات.

## ربط الترجمة في MaterialApp

ابدأ بإضافة حزم الترجمة إلى `pubspec.yaml` وتفعيل توليد الشيفرة:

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

ثبّت إصدار `intl` على ما يتوقعه إصدار Flutter لديك، والأمر `flutter pub add intl` يختار إصدارًا متوافقًا. أما `flutter_localizations` فتوفر `GlobalMaterialLocalizations` و`GlobalWidgetsLocalizations` و`GlobalCupertinoLocalizations`، أي ترجمة نصوص العناصر الجاهزة كمنتقي التاريخ، واتجاه النص الصحيح لكل لغة.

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

الفئة المولّدة توفر أيضًا `AppLocalizations.localizationsDelegates` و`AppLocalizations.supportedLocales` إن لم ترغب في كتابة القائمتين يدويًا. اترك `locale` فارغة ليتبع التطبيق لغة الجهاز، أو اربطها بإعداد يختاره المستخدم داخل التطبيق.

## النصوص في ملفات ARB عبر gen-l10n

أداة `gen-l10n` في Flutter تحوّل ملفات ARB (وهي ملفات JSON) إلى فئة Dart محددة الأنواع. أضف ملف `l10n.yaml` في جذر المشروع:

```yaml
arb-dir: lib/l10n
template-arb-file: app_en.arb
output-localization-file: app_localizations.dart
```

ثم ملف القالب `lib/l10n/app_en.arb`:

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

ثم الملف العربي `lib/l10n/app_ar.arb`. وهنا تظهر خصوصية العربية: صيغ الجمع فيها ست (صفر، مفرد، مثنى، جمع قلة، جمع كثرة، وصيغة عامة)، وصيغة رسائل ICU تتعامل معها كلها:

```json
{
  "@@locale": "ar",
  "appTitle": "الطلبات",
  "itemsCount": "{count, plural, =0{لا توجد عناصر} =1{عنصر واحد} =2{عنصران} few{{count} عناصر} many{{count} عنصرًا} other{{count} عنصر}}"
}
```

شغّل `flutter gen-l10n` أو ببساطة `flutter run`، ثم استخدم `AppLocalizations.of(context)!.itemsCount(3)` داخل الواجهات. في إصدارات Flutter الحالية تُكتب الملفات المولّدة داخل مشروعك بجوار ملفات ARB، بينما كانت المشاريع الأقدم تستوردها من `package:flutter_gen/gen_l10n/app_localizations.dart`. راجع [دليل التدويل الرسمي](https://docs.flutter.dev/ui/accessibility-and-internationalization/internationalization) لمعرفة الإعداد المناسب لإصدارك.

## الاتجاه يأتي من اللغة تلقائيًا

لا تحتاج إلى تغليف الشاشات بـ `Directionality` بنفسك. بمجرد تفعيل اللغة العربية وتحميل `GlobalWidgetsLocalizations`، يضبط `MaterialApp` الاتجاه `TextDirection.rtl` للشجرة كلها: عناصر `Row` تتدفق من اليمين، و`ListTile` يضع العنصر الأول على اليمين، والقائمة الجانبية تُفتح من اليمين، وزر الرجوع ينعكس.

لكن هذا يصح فقط ما دامت شيفرتك لا تعاكسه. والقاعدة بسيطة: **فكّر بالبداية والنهاية (start/end)، لا باليسار واليمين.**

## استخدم العناصر الاتجاهية في كل مكان

لكل عنصر تخطيط تقريبًا نسخة اتجاهية في Flutter:

| تجنّب | واستخدم بدلًا منه |
| --- | --- |
| `EdgeInsets.only(left: 16)` | `EdgeInsetsDirectional.only(start: 16)` |
| `Alignment.centerLeft` | `AlignmentDirectional.centerStart` |
| `Positioned(left: 12)` | `PositionedDirectional(start: 12)` |
| `BorderRadius.only(topLeft: ...)` | `BorderRadiusDirectional.only(topStart: ...)` |
| `TextAlign.left` | `TextAlign.start` |

وعلى أرض الواقع:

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

بحث سريع عن `left:` و`right:` و`centerLeft` و`centerRight` أثناء مراجعة الشيفرة يلتقط أغلب التراجعات. والفكرة نفسها تطبّق على الويب عبر خصائص CSS المنطقية، وقد شرحناها في مقال [خصائص CSS المنطقية: ملف تنسيق واحد للاتجاهين](/ar/blog/خصائص-css-المنطقية-لدعم-rtl).

## اعكس الأيقونات والصور الاتجاهية

الأيقونات التي تشير إلى اتجاه، كالرجوع والتقدم والإرسال والسهم الصغير في صف القائمة وزر «التالي» في خطوات التسجيل، يجب أن تنعكس في الواجهة العربية. أما الأيقونات التي تمثل أشياء حقيقية، كالساعة وعلامة الصح وزر التشغيل والهاتف، فلا تُعكس.

بعض أيقونات Material مثل `Icons.arrow_back` مُعدّة مسبقًا لتتبع اتجاه النص. ولغيرها، اعكسها صراحةً:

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

وللصور، يعكس الخيار `Image.asset(..., matchTextDirection: true)` الصورة في الواجهة العربية، وهو مفيد للرسومات التوضيحية التي تحمل اتجاه حركة واضحًا. وفي [قائمة تحقق تصميم الواجهات العربية](/ar/blog/قائمة-تحقق-تصميم-الواجهات-من-اليمين-لليسار) تفصيل أوسع لما ينعكس وما لا ينعكس.

## الأرقام والتواريخ والعملات عبر intl

لا تبنِ السعر بدمج النصوص يدويًا أبدًا. استخدم منسّقات `intl` مع لغة محددة صراحةً:

```dart
import 'package:intl/intl.dart';

String formatPrice(num amount, String locale) =>
    NumberFormat.currency(locale: locale, symbol: 'EGP ').format(amount);

String formatOrderDate(DateTime date, String locale) =>
    DateFormat.yMMMMd(locale).format(date);
```

مرّر `Localizations.localeOf(context).toString()` كقيمة للغة. وتختلف اللغات العربية الإقليمية في استخدامها الافتراضي للأرقام الغربية (0-9) أو الأرقام الهندية (٠-٩)، والنتيجة تعتمد على بيانات اللغة في إصدار `intl` الذي تستخدمه. قرّر أي الأرقام يتوقعها جمهورك، في مصر أو الخليج أو المغرب العربي، ثم تحقق من الناتج على شاشة حقيقية بدل الافتراض. وفي اختبارات Dart البحتة خارج `MaterialApp`، استدعِ `initializeDateFormatting()` من `package:intl/date_symbol_data_local.dart` قبل تنسيق التواريخ.

<aside data-callout="warning">

**تنبيه:** النصوص مختلطة الاتجاه، كجملة عربية تحتوي رقم طلب أو رقم هاتف أو اسم منتج بالإنجليزية، قد تظهر بترتيب مفاجئ. ضع هذه القيم في عناصر `Text` منفصلة حين يمكن، واختبرها ببيانات حقيقية لا بنصوص تجريبية.

</aside>

## الخطوط العربية

الخط العربي الافتراضي في النظام كثيرًا ما لا يناسب هوية العلامة أو درجات الوزن في تصميمك. أرفق خطًا مصممًا للعربية وعرّفه في `pubspec.yaml`:

```yaml
flutter:
  fonts:
    - family: Cairo
      fonts:
        - asset: assets/fonts/Cairo-Regular.ttf
        - asset: assets/fonts/Cairo-Bold.ttf
          weight: 700
```

ثم اضبط `fontFamily` في `ThemeData`، إما للعربية وحدها أو للغتين معًا إن كانت حروف الخط اللاتينية جيدة. والنص العربي يحتاج عادةً حجمًا أو تباعد أسطر أكبر قليلًا من اللاتيني عند الحجم الاسمي نفسه، فراجع اللغتين جنبًا إلى جنب.

## اختبر الاتجاهين

اجعل الاتجاه العربي جزءًا من الاختبارات حتى لا يتراجع دون أن يلاحظ أحد:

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

شغّل اختبارات الواجهات نفسها مع `Locale('en')` و`Locale('ar')`، وفكّر في اختبارات الصور المرجعية (Golden Tests) للشاشات الأساسية في الاتجاهين. ثم اختبر يدويًا على جهاز لغته العربية، فهذا يكشف مشكلات لوحة المفاتيح ومنتقي التاريخ والإشعارات التي لا تلتقطها الاختبارات الآلية.

## الخلاصة

أضف `flutter_localizations` وملفات ARB من اليوم الأول، وامنع `left` و`right` في شيفرة التخطيط، وأضف اختبارًا عربيًا لكل شاشة جديدة. وإن كنت تخطط لتطبيق عربي أولًا أو ثنائي اللغة وتريد فريقًا يبني بهذه الطريقة افتراضيًا، فاطّلع على خدمة [تطوير تطبيقات الجوال](/ar/services/تطوير-تطبيقات-الجوال) أو [اطلب تقديرًا مجانيًا](/ar/quote).
