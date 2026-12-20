تبدو الإشعارات الفورية (Push notifications) مهمة تنتهي في عصر يوم واحد: تضيف حزمة Firebase، وترسل رسالة تجريبية، وانتهى الأمر. لكن المتاعب تبدأ في بيئة الإنتاج. يظهر طلب الإذن عند أول تشغيل فيرفضه معظم الناس. وتتقادم رموز الأجهزة ويواصل الخادم الإرسال إلى أجهزة لم تعد موجودة. ويفتح الضغط على الإشعار الشاشة الرئيسية بدل الطلب الذي يتحدث عنه. ويتلقى عميل عربي رسالة بالإنجليزية لأن النص صيغ في المكان الخطأ.

نشرح في هذا الدليل كيف نبني الإشعارات في Flutter باستخدام Firebase Cloud Messaging (FCM) مع خادم Laravel. تستخدم الأمثلة حزمة `firebase_messaging` مع Flutter 3 وDart 3، وواجهة HTTP v1 من FCM على الخادم.

## اطلب الإذن في اللحظة المناسبة

على iOS لا يستطيع التطبيق عرض الإشعارات قبل أن يستأذن المستخدم. وعلى Android 13 وما بعده يعمل إذن `POST_NOTIFICATIONS` بالطريقة نفسها: نافذة من النظام، وإن رفضها المستخدم فإعادة السؤال ليست سهلة. أما إصدارات Android الأقدم فتمنح الإذن عند التثبيت.

أسوأ لحظة للسؤال هي أول تشغيل. وأفضل لحظة هي بعد إجراء يجعل الفائدة واضحة: إتمام طلب، أو حجز موعد، أو متابعة بائع. اعرض أولًا شاشة قصيرة بتصميمك أنت («هل تريد أن نخبرك حين يُشحن طلبك؟»)، ولا تستدعِ نافذة النظام إلا إن وافق.

```dart
Future<bool> askForPushPermission() async {
  final settings = await FirebaseMessaging.instance.requestPermission(
    alert: true,
    badge: true,
    sound: true,
  );

  return settings.authorizationStatus == AuthorizationStatus.authorized ||
      settings.authorizationStatus == AuthorizationStatus.provisional;
}
```

على Android 13 وما بعده تعرض `requestPermission()` نافذة إذن `POST_NOTIFICATIONS`، فتأكد أن الإذن مُعلن في `AndroidManifest.xml`. وعلى iOS يمكنك تمرير `provisional: true`، فتصل الإشعارات بهدوء إلى مركز الإشعارات دون نافذة سؤال، وهذا يناسب التطبيقات التي رسائلها مفيدة لكنها غير عاجلة.

وإن رفض المستخدم فلا تكرر السؤال في كل تشغيل؛ اعرض بدلًا من ذلك ملاحظة صغيرة مع رابط إلى إعدادات النظام.

## رموز الأجهزة ودورة حياتها

يعرّف FCM كل تثبيت للتطبيق برمز تسجيل (Registration token). تعامل معه كعنوان قد يتغير في أي لحظة.

- **احصل عليه بعد منح الإذن** عبر `getToken()`، وأرسله إلى خادمك مع نوع المنصة وإصدار التطبيق واللغة التي اختارها المستخدم.
- **استمع للتحديثات** عبر `onTokenRefresh`؛ فالرمز يتغير بعد الاستعادة أو إعادة التثبيت أو حين يبدّله Firebase.
- **خزّن صفًا لكل جهاز لا لكل مستخدم.** العميل الذي يملك هاتفًا وجهازًا لوحيًا لديه رمزان، ويجب أن تصل الرسالة إلى كليهما.
- **احذفه عند تسجيل الخروج.** وإلا تلقى من يسجّل الدخول بعده على جهاز مشترك إشعارات المستخدم السابق.

```dart
Future<void> registerDevice(ApiClient api) async {
  final messaging = FirebaseMessaging.instance;
  final token = await messaging.getToken();
  if (token != null) await api.saveDevice(token);

  messaging.onTokenRefresh.listen(api.saveDevice);
}

Future<void> signOut(ApiClient api) async {
  final token = await FirebaseMessaging.instance.getToken();
  if (token != null) await api.deleteDevice(token);
  await FirebaseMessaging.instance.deleteToken();
  // then clear the API token and local state
}
```

وعلى جانب Laravel يكفي جدول `devices` عليه فهرس فريد (Unique index) على عمود `token`. ولأن الرمز فريد، تنقل `updateOrCreate` الرمز إلى المستخدم الجديد حين يسجّل شخص آخر الدخول على الهاتف نفسه:

```php
public function store(Request $request): Response
{
    $data = $request->validate([
        'token' => ['required', 'string', 'max:4096'],
        'platform' => ['required', 'in:ios,android'],
        'locale' => ['required', 'in:ar,en'],
    ]);

    Device::updateOrCreate(
        ['token' => $data['token']],
        [...$data, 'user_id' => $request->user()->id, 'last_seen_at' => now()],
    );

    return response()->noContent();
}
```

وحين يردّ FCM على عملية إرسال بالخطأ `UNREGISTERED` فالرمز ميت: احذف الصف. واحذف كذلك الأجهزة التي لم تظهر منذ بضعة أشهر.

## رسائل الإشعار ورسائل البيانات

لدى FCM نوعان من المحتوى، والخلط بينهما يفسّر معظم أخطاء «يعمل على هاتفي».

| | رسالة إشعار (Notification) | رسالة بيانات (Data) |
| --- | --- | --- |
| المحتوى | `notification` بعنوان ونص | `data` بمفاتيحك أنت فقط |
| التطبيق في الخلفية أو مغلق | يعرضها النظام، ولا يعمل كودك إلا عند الضغط | يعمل معالج الخلفية لديك، ضمن قيود |
| التطبيق في الواجهة | تصل إلى `onMessage`، ولا تُعرض تلقائيًا على Android | تصل إلى `onMessage` |
| الاعتمادية على iOS | جيدة | تُعامل كتحديث في الخلفية، وقد تُؤجَّل أو تُقيَّد |

للرسائل الموجهة إلى المستخدم نرسل رسالة إشعار ومعها كتلة `data` صغيرة للتوجيه. أما رسائل البيانات وحدها فهي للأعمال الصامتة كتحديث ذاكرة مؤقتة، ولا يجوز أن تحمل شيئًا يجب أن يراه المستخدم. ولاحظ أن كل القيم داخل `data` يجب أن تكون نصوصًا.

## الواجهة والخلفية والتطبيق المغلق

تعامل مع كل حالة عن قصد.

- **التطبيق في الواجهة:** يُستدعى `FirebaseMessaging.onMessage`. على iOS تسمح `setForegroundNotificationPresentationOptions(alert: true, badge: true, sound: true)` للنظام بعرض الشريط. أما على Android فلا يظهر شيء ما لم تعرضه بنفسك، عادةً بحزمة `flutter_local_notifications` وقناة إشعارات (Notification channel) بالأهمية المناسبة.
- **التطبيق في الخلفية:** سجّل معالجًا عبر `FirebaseMessaging.onBackgroundMessage`. يجب أن يكون دالة على المستوى الأعلى (Top-level) عليها الوسم `@pragma('vm:entry-point')`، ويعمل في Isolate مستقل، ولا يستطيع لمس الواجهة. اجعله قصيرًا.
- **عند الضغط:** يُستدعى `FirebaseMessaging.onMessageOpenedApp` حين يُعيد الضغط تطبيقًا كان في الخلفية. وإن كان الضغط هو ما شغّل التطبيق من حالة الإغلاق، فاقرأ الرسالة عبر `getInitialMessage()` مرة واحدة عند البدء.

<aside data-callout="warning">

**تنبيه:** إن أوقف المستخدم تطبيق Android إيقافًا إجباريًا من إعدادات النظام، فلن يتلقى رسائل حتى يُفتح من جديد. هذا سلوك المنصة، لا خطأ في كودك.

</aside>

## افتح الشاشة الصحيحة

يجب أن يوصل كل إشعار إلى الشاشة التي يتحدث عنها. ضع نوعًا ومعرّفًا في كتلة `data`، وحوّلهما إلى مسار في مكان واحد:

```dart
void openFromMessage(RemoteMessage message) {
  final data = message.data;
  final route = switch (data['type']) {
    'order' => '/orders/${data['order_id']}',
    'chat' => '/chats/${data['thread_id']}',
    _ => '/notifications',
  };
  router.go(route);
}

Future<void> setUpMessageTaps() async {
  final initial = await FirebaseMessaging.instance.getInitialMessage();
  if (initial != null) openFromMessage(initial);
  FirebaseMessaging.onMessageOpenedApp.listen(openFromMessage);
}
```

هنا `router` كائن من `go_router`، لكن الفكرة تصلح مع أي نظام تنقل. استدعِ `setUpMessageTaps()` بعد أن يستعيد التطبيق جلسة المستخدم، وإلا وصل الرابط العميق (Deep link) إلى شاشة تسجيل الدخول وضاع. وإن لم يعد الهدف موجودًا أو لم يعد مسموحًا للمستخدم برؤيته، فيجب أن تتعامل الشاشة مع حالة «غير موجود» بلطف.

## أرسل النص بلغة المستخدم

لا يستطيع الجهاز ترجمة إشعار يصله والتطبيق مغلق، لذا يجب أن يرسل الخادم النص النهائي. ولهذا نخزّن `locale` في صف كل جهاز، ونصوغ الرسالة لكل جهاز على حدة:

```php
foreach ($user->devices as $device) {
    $message = [
        'token' => $device->token,
        'notification' => [
            'title' => __('notifications.order_shipped.title', [], $device->locale),
            'body' => __('notifications.order_shipped.body', ['number' => $order->number], $device->locale),
        ],
        'data' => ['type' => 'order', 'order_id' => (string) $order->id],
    ];

    // POST ['message' => $message] to FCM's HTTP v1 messages:send endpoint,
    // or send it through the Firebase Admin SDK for PHP (kreait/firebase-php).
}
```

أرسل من مهمة في الطابور (Queue)، لا من الطلب الذي أطلق الحدث، وحدّث اللغة المخزنة كلما غيّر المستخدم لغة التطبيق. ولإبقاء النصين العربي والإنجليزي متوافقين، راجع مقال [استراتيجية المحتوى ثنائي اللغة](/ar/blog/استراتيجية-المحتوى-ثنائي-اللغة).

## الاختبار

- **ابدأ من لوحة Firebase.** رسالتها التجريبية تذهب إلى رمز واحد، فتتأكد من الإعداد قبل أن يدخل خادمك في الصورة.
- **اختبر كل الحالات:** الواجهة، والخلفية، والإغلاق، وبعد تسجيل الخروج، ومع رفض الإذن، على المنصتين.
- **استخدم أجهزة حقيقية.** على iOS اختبر على iPhone حقيقي بإعدادات APNs الخاصة بالإنتاج قبل الإصدار. والأمر `xcrun simctl push` مفيد على المحاكي لفحص معالجة الضغط بمحتوى محلي.
- **تحقق من اللغة.** حوّل التطبيق إلى العربية، وأرسل رسالة، وتأكد من النص ومن الشاشة التي تفتحها.

<aside data-callout="tip">

**نصيحة:** سجّل معرّف رسالة FCM ومعرّف صف الجهاز في كل عملية إرسال. فحين يقول عميل «لم يصلني شيء» تعرف هل أرسل الخادم الرسالة أصلًا.

</aside>

## الخلاصة

انقل طلب الإذن إلى لحظة تشرح نفسها، وخزّن الرموز لكل جهاز مع لغته، واحذفها عند تسجيل الخروج وعند الخطأ `UNREGISTERED`، واجعل كل إشعار يفتح شاشته. ولجانب الإصدار (خاصية الإشعارات ومفتاح APNs) راجع [قائمة تحقق نشر التطبيقات على المتاجر](/ar/blog/قائمة-تحقق-نشر-التطبيقات-على-المتاجر). وإن كنت تخطط لتطبيق Flutter وتريد إشعارات مبنية بشكل صحيح من البداية، ففريق [تطوير تطبيقات الجوال](/ar/services/تطوير-تطبيقات-الجوال) لدينا يمكنه المساعدة، أو يمكنك [طلب تقدير مجاني](/ar/quote).
