Paymob من أكثر بوابات الدفع التي نربطها بالمتاجر والمنصات في مصر، والأسئلة في كل مشروع هي نفسها: ما مسار الـ API المعتمد حاليًا؟ كيف ترسل العميل ليدفع؟ كيف تتأكد أن رد الاستدعاء (Callback) جاء فعلًا من Paymob؟ وكيف تمنع إشعارًا أُعيد إرساله من تسجيل الطلب مدفوعًا مرتين؟

يجيب هذا الدليل عن هذه الأسئلة في تطبيق Laravel 13: إنشاء عملية دفع عبر Intention API، والاختيار بين التحويل إلى صفحة الدفع والدفع المضمّن، والتحقق من الـ HMAC في ردود الاستدعاء، وتحويلها إلى حالات طلب بأمان، ووضع الاختبار، والاسترداد، والانتقال إلى التشغيل الفعلي. أسماء الحقول والمسارات أدناه تطابق توثيق Paymob للمطورين وقت كتابة المقال، لكن Paymob تحدّث منصتها باستمرار، فراجع [developers.paymob.com](https://developers.paymob.com) قبل الإطلاق. وإن كنت ما زلت تختار المزوّد، فابدأ بمقال [اختيار بوابة الدفع في مصر والخليج](/ar/blog/اختيار-بوابة-الدفع-في-مصر-والخليج).

## كيف تتم عملية الدفع في Paymob اليوم

يتكون المسار الحالي من ثلاث خطوات:

1. **ينشئ خادمك نية دفع (Payment intention)** باستدعاء `POST /v1/intention/` مع المبلغ والعملة ووسائل الدفع المعروضة ومرجع طلبك. فتُرجع Paymob معرّف النية وقيمة `client_secret`.
2. **يدفع العميل** في صفحة الدفع الموحّدة (Unified checkout) لدى Paymob، والتي تُفتح بمفتاحك العام وهذه القيمة السرية، أو في نموذج دفع مضمّن داخل صفحتك.
3. **تُبلغ Paymob خادمك** برد استدعاء موقّع للمعاملة، وتعيد العميل إلى موقعك.

<aside data-callout="info">

**معلومة:** تشرح دروس قديمة مسارًا مختلفًا: طلب رمز مصادقة، ثم تسجيل طلب، ثم طلب مفتاح دفع، ثم فتح iframe. هذا المسار لم يعد موجودًا في توثيق صفحات الدفع لدى Paymob، فابنِ أي ربط جديد على Intention API.

</aside>

تدير Paymob منصة منفصلة لكل منطقة، ولكلٍّ منها عنوان أساسي: `https://accept.paymob.com` لمصر، و`ksa.paymob.com` و`uae.paymob.com` و`oman.paymob.com` للأسواق الأخرى. وبيئتا الاختبار والتشغيل الفعلي تستخدمان العنوان نفسه؛ ومفاتيحك هي التي تحدد الوضع.

## بيانات الاعتماد والإعدادات

تحتاج من لوحة تحكم Paymob إلى:

- **المفتاح السري** (`sk_test_...` أو `sk_live_...`) لاستدعاءات الخادم. لا تكشفه أبدًا للمتصفح أو لتطبيق الجوال.
- **المفتاح العام** (`pk_test_...` أو `pk_live_...`) لفتح صفحة الدفع.
- **معرّفات التكامل (Integration IDs)**، واحد لكل وسيلة دفع (البطاقات والمحافظ وغيرها)، وتظهر منفصلة لوضعي الاختبار والتشغيل.
- **سرّ الـ HMAC**، للتحقق من ردود الاستدعاء.

احفظها في `.env` واقرأها عبر `config/services.php`، ليصبح الانتقال إلى التشغيل الفعلي تغييرًا في الإعدادات لا في الكود:

```php
// config/services.php
'paymob' => [
    'base_url' => env('PAYMOB_BASE_URL', 'https://accept.paymob.com'),
    'checkout_url' => env('PAYMOB_CHECKOUT_URL', 'https://eg.checkout.paymob.com'),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    'integration_ids' => array_map('intval', explode(',', (string) env('PAYMOB_INTEGRATION_IDS'))),
],
```

## إنشاء نية الدفع

صنف خدمة (Service class) صغير يُبقي تفاصيل Paymob خارج وحدات التحكم. يرسل الطلب إلى Paymob ويُرجع الرابط الذي تحوّل إليه العميل.

```php
<?php

namespace App\Payments\Paymob;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

class PaymobClient
{
    public function createCheckout(Order $order): string
    {
        $config = config('services.paymob');

        $intention = Http::withToken($config['secret_key'], 'Token')
            ->acceptJson()
            ->timeout(15)
            ->post("{$config['base_url']}/v1/intention/", [
                'amount' => $order->total_cents,
                'currency' => $order->currency,
                'payment_methods' => $config['integration_ids'],
                'items' => $order->items->map(fn ($item) => [
                    'name' => $item->name,
                    'amount' => $item->unit_price_cents,
                    'quantity' => $item->quantity,
                ])->all(),
                'billing_data' => [
                    'first_name' => $order->customer_first_name,
                    'last_name' => $order->customer_last_name,
                    'email' => $order->customer_email,
                    'phone_number' => $order->customer_phone,
                ],
                'special_reference' => $order->reference,
                'notification_url' => route('webhooks.paymob'),
                'redirection_url' => route('checkout.paymob.return'),
            ])
            ->throw()
            ->json();

        $order->update(['paymob_intention_id' => $intention['id']]);

        return $config['checkout_url'].'/?'.http_build_query([
            'publicKey' => $config['public_key'],
            'clientSecret' => $intention['client_secret'],
        ]);
    }
}
```

بعض التفاصيل مهمة هنا:

- **المبالغ بالقروش (Cents):** خزّن المبالغ في تطبيقك كأعداد صحيحة بأصغر وحدة للعملة، ولا ترسل رقمًا عشريًا أبدًا.
- **يجب أن تطابق العملة معرّفات التكامل:** المعرّف الخاطئ أو غير المطابق يُرجع خطأ، وهذا أشيع أسباب الفشل في أول ربط.
- **`special_reference` هو مرجع طلبك:** يعود في رد الاستدعاء باسم `merchant_order_id`، وبه تجد الطلب من جديد. اجعله فريدًا لكل محاولة إن كان العميل يستطيع إعادة الدفع للطلب نفسه.
- **بيانات الفوترة:** يشترط التوثيق الحقل `phone_number`، فأرسل الحقول التي يحددها التوثيق الحالي كإلزامية لوسائل الدفع التي تستخدمها.

## التحويل إلى صفحة الدفع أم الدفع المضمّن؟

يحوّل الكود أعلاه العميل إلى صفحة الدفع الموحّدة لدى Paymob، والتي تعرض كل وسائل الدفع الواردة في `payment_methods` على صفحة تستضيفها Paymob. ولكل منطقة عنوان خاص لصفحة الدفع، مثل `eg.checkout.paymob.com` لمصر. هذا أبسط الخيارات، ويُبقي بيانات البطاقة بعيدة تمامًا عن خوادمك، فيبقى نطاق متطلبات PCI DSS عليك ضيقًا.

وتقدّم Paymob أيضًا دفعًا مضمّنًا (اسمه Pixel) يعرض نموذج الدفع داخل صفحتك بالقيمة السرية نفسها، وحزم تطوير أصلية لـ iOS وAndroid وFlutter وReact Native. اختر الدفع المضمّن حين تكون صفحة الدفع جزءًا مهمًا من تجربة علامتك التجارية، واختر التحويل حين تريد الإطلاق بسرعة. وفي الحالتين يبقى جانب الخادم التالي كما هو.

## التحقق من الـ HMAC في ردود الاستدعاء

ترسل Paymob ردّي استدعاء لكل معاملة:

- **رد استدعاء المعالجة (Processed callback):** طلب `POST` من خادم إلى خادم بجسم JSON إلى `notification_url`. وهذا هو مصدر الحقيقة.
- **رد استدعاء الاستجابة (Response callback):** تحويل `GET` لمتصفح العميل إلى `redirection_url` مع النتيجة في رابط الصفحة.

كلاهما يحمل معامل الاستعلام `hmac`. وللتحقق منه تأخذ قيم قائمة ثابتة من حقول المعاملة بترتيب ثابت، وتدمجها في نص واحد، ثم تحسب HMAC-SHA512 بسرّ الـ HMAC الخاص بك. في رد استدعاء المعالجة تقع الحقول داخل المفتاح `obj` في جسم الطلب:

```php
<?php

namespace App\Payments\Paymob;

class PaymobHmac
{
    /** Order defined by Paymob's HMAC documentation for transaction callbacks. */
    private const FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
        'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
        'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
        'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    public static function isValid(array $transaction, string $hmac, string $secret): bool
    {
        $data = collect(self::FIELDS)
            ->map(fn (string $key) => self::toString(data_get($transaction, $key)))
            ->implode('');

        return $secret !== '' && hash_equals(hash_hmac('sha512', $data, $secret), strtolower($hmac));
    }

    private static function toString(mixed $value): string
    {
        return is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
    }
}
```

لاحظ أن الحقل `error_occured` مكتوب بهذا الشكل في بيانات Paymob. تحوّل الدالة المساعدة القيم المنطقية إلى `true` و`false` بأحرف صغيرة؛ تأكد من ذلك على رد استدعاء حقيقي في وضع الاختبار قبل الاعتماد عليه، لأن فرقًا واحدًا في التنسيق يُفشل كل عمليات التحقق. وفي رد استدعاء الاستجابة (`GET`) تصل الحقول نفسها كمعاملات مسطّحة في الرابط (`id` و`order` بدل المفاتيح المتداخلة)، فراجع صفحة الـ HMAC لدى Paymob لمعرفة المقابلة الدقيقة. وقارن دائمًا بالدالة `hash_equals` لا بالمعامل `===`، حتى تتم المقارنة في زمن ثابت.

<aside data-callout="warning">

**تنبيه:** يقول توثيق Paymob نفسه إنه لا يجوز استخدام رد استدعاء الاستجابة لتحديث حالة الطلب؛ فقد يُغلق العميل المتصفح أو يعدّل الرابط. اعرض في صفحة العودة «جارٍ تأكيد الدفع» واترك رد استدعاء المعالجة يحدّث الطلب.

</aside>

## الإشعارات ومنع التكرار وحالات الطلب

يجب أن تتحقق نقطة استقبال ردود الاستدعاء من الطلب، ثم تخزّنه، ثم تردّ بالقبول، ثم تعالجه في الطابور. شرحنا هذا النمط بالتفصيل، مع استثناء CSRF وجدول الأحداث وآلة الحالات المبنية على enum، في مقال [معالجة إشعارات الدفع في Laravel](/ar/blog/معالجة-إشعارات-الدفع-في-لارافيل). أما الأجزاء الخاصة بـ Paymob فهي:

```php
public function __invoke(Request $request): Response
{
    $transaction = $request->json('obj', []);

    abort_unless(PaymobHmac::isValid(
        $transaction,
        (string) $request->query('hmac'),
        (string) config('services.paymob.hmac_secret'),
    ), 401);

    $event = PaymentEvent::createOrFirst(
        [
            'provider' => 'paymob',
            // The same transaction is re-sent after a refund or void, so its flags are part of the key.
            'event_id' => implode(':', [$transaction['id'], (int) $transaction['is_refunded'], (int) $transaction['is_voided']]),
        ],
        ['payload' => $request->json()->all()],
    );

    if ($event->wasRecentlyCreated) {
        ProcessPaymentEvent::dispatch($event);
    }

    return response('OK', 200);
}
```

في المهمة داخل الطابور، ابحث عن الطلب عبر `merchant_order_id` الذي يحمل قيمة `special_reference` (سجّل رد استدعاء تجريبيًا واحدًا لترى موضعه في البيانات)، ثم تحقق قبل أن تغيّر أي شيء:

- أن المبلغ والعملة يطابقان الطلب؛ لا تثق أبدًا بمبلغ لم تقارنه.
- أن `success` قيمتها true و`pending` قيمتها false قبل تسجيل الطلب مدفوعًا. والمعاملة المعلّقة، وهي شائعة مع المحافظ ووسائل الدفع النقدي، تبقى معلّقة.
- أن `is_refunded` أو `is_voided` تنقل الطلب إلى «مسترد» أو «ملغى»، لا إلى «مدفوع» من جديد.
- أن الانتقالات تسير إلى الأمام فقط؛ فرد استدعاء «فشل» متأخر يجب ألا يستبدل طلبًا مدفوعًا.

وأضف مهمة مجدولة تعلّم الطلبات العالقة في حالة «معلّق» مدة طويلة، ليراجعها أحد الفريق مقابل لوحة تحكم Paymob، فلا يبقى عميل دفع فعلًا دون طلب بسبب رد استدعاء ضائع.

## وضع الاختبار

حين تحوّل لوحة التحكم إلى وضع الاختبار تحصل على مفاتيح اختبار (`sk_test_...` و`pk_test_...`) ومعرّفات تكامل للاختبار. وتنشر Paymob في توثيقها أرقام بطاقات اختبار ومحفظة جوال للاختبار. اختبر على الأقل:

- دفعًا ناجحًا بالبطاقة، وبطاقة مرفوضة، وتحدي 3-D Secure،
- دفعًا بالمحفظة، لأن سلوكه يختلف عن البطاقات،
- رد استدعاء مكررًا (أعد إرسال الطلب نفسه)، ورد استدعاء فيه حقل معدّل يجب أن يفشل في التحقق من الـ HMAC،
- استردادًا كاملًا واستردادًا جزئيًا.

يجب أن يكون رابط رد الاستدعاء متاحًا من الإنترنت. أثناء التطوير يكفي نفق (Tunnel) إلى جهازك، وفي بيئة التجهيز (Staging) استخدم رابط HTTPS الحقيقي.

## الاسترداد والإلغاء

الاسترداد والإلغاء استدعاءان من الخادم بالمفتاح السري نفسه:

```php
Http::withToken(config('services.paymob.secret_key'), 'Token')
    ->post(config('services.paymob.base_url').'/api/acceptance/void_refund/refund', [
        'transaction_id' => $payment->provider_transaction_id,
        'amount_cents' => $amountInCents,
    ])
    ->throw();
```

الاسترداد الجزئي مدعوم حتى استرداد المبلغ الأصلي كاملًا. أما الإلغاء (Void) عبر `/api/acceptance/void_refund/void` مع `transaction_id` فيلغي المعاملة قبل تسويتها. ويذكر توثيق Paymob أن الاسترداد غير متاح لمدفوعات الأكشاك (Kiosk)، فخطّط لطريقة أخرى لهؤلاء العملاء. وبعد الاسترداد أو الإلغاء تعيد Paymob إرسال رد استدعاء المعاملة الأصلية مع ضبط `is_refunded` أو `is_voided`، ولهذا يتضمن مفتاح الحدث أعلاه هاتين القيمتين. واحفظ معرّف المعاملة من أول رد استدعاء ناجح؛ فستحتاجه في كل عملية استرداد.

## الانتقال إلى التشغيل الفعلي

تمر قائمة التكامل لدى Paymob بمراجعة المستندات، ثم العقد، ثم موافقة إدارة المخاطر، ثم الاختبار، ثم الموافقة التقنية، ثم بيانات الاعتماد الفعلية. ابدأ بالمستندات مبكرًا، فهي تستغرق عادةً وقتًا أطول من كتابة الكود. ومن جهتك، قبل التحويل:

- استبدل مفاتيح الاختبار ومعرّفات التكامل وسرّ الـ HMAC بالقيم الفعلية في `.env`، ثم شغّل `php artisan config:cache`.
- تأكد أن رابط رد الاستدعاء يعمل عبر HTTPS ومستثنى من CSRF.
- نفّذ دفعة حقيقية صغيرة ثم استردها.
- راقب ردود الاستدعاء في اليوم الأول وتقرير الطلبات العالقة.

## الخلاصة

أنشئ حساب اختبار، وضع بيانات الاعتماد الأربع في `.env`، وابنِ أولًا استدعاء إنشاء النية والتحقق من الـ HMAC، مع اختبار لرد استدعاء سليم وآخر معدّل. كل ما عدا ذلك يُبنى على هاتين القطعتين. وإن أردت فريقًا سبق له تنفيذ هذا الربط، فيمكن لفريق [تطوير المتاجر الإلكترونية](/ar/services/تطوير-المتاجر-الإلكترونية) لدينا المساعدة، أو [اطلب تقديرًا مجانيًا](/ar/quote).
