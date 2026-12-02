نادرًا ما تأتي مشكلات الواجهات البرمجية من أخطاء معقدة؛ فأغلبها ينشأ من تفاصيل صغيرة غير متسقة: نقطة تُرجع `created_at` وأخرى تُرجع `createdAt`، ورسائل تحقق بثلاثة أشكال مختلفة، وتطبيق جوال يتعطل لأن أحدهم غيّر اسم حقل. هذه قائمة تحقق عملية تساعدك في تصميم واجهات API في Laravel، وتجمع القرارات التي يستحق أن تتخذها مرة واحدة في البداية ثم تطبقها في كل مكان.

استخدمها عند بدء واجهة جديدة، أو كقائمة مراجعة قبل أن تفتح واجهة قائمة لتطبيق جوال أو لشريك خارجي. كل مجموعة قصيرة عن قصد؛ فالقيمة في إتمام البنود كلها لا في بند بعينه.

## الموارد والتسمية

- استخدم أسماء الجمع للمجموعات والمعرّف للعنصر الواحد: `GET /orders` و`GET /orders/{order}` و`POST /orders`.
- عبّر عن الإجراءات التي لا تندرج تحت CRUD كموارد فرعية؛ فـ `POST /orders/{order}/cancellation` أوضح من `POST /cancelOrder`.
- اختر نمطًا واحدًا لمفاتيح JSON (النمط الافتراضي في Laravel هو `snake_case`) ولا تخلط بين الأنماط.
- أرجِع التواريخ بصيغة ISO 8601 بتوقيت UTC، واترك للتطبيق عرضها بلغة المستخدم ومنطقته الزمنية؛ وهذا مهم خصوصًا حين يكون جمهورك موزعًا بين مصر والخليج.
- استخدم رموز الحالة الصحيحة: `201` للإنشاء، و`204` حين لا يوجد محتوى، و`404` لغير الموجود، و`409` للتعارض، و`422` لأخطاء التحقق.

## الإصدارات (Versioning)

- ضع رقم الإصدار في المسار: `/api/v1/...`؛ فهو ظاهر في السجلات، وسهل التوجيه، وواضح لمطوري التطبيقات.
- تعامل مع الإصدار المنشور كعقد. إضافة حقول جديدة لا بأس بها، أما تغيير اسم حقل أو حذفه فيستلزم `v2`.
- تبقى تطبيقات الجوال مثبتة على أجهزة المستخدمين مدة طويلة، فخطّط لدعم الإصدار السابق فترة كافية بعد إطلاق الجديد.

```php
use App\Http\Controllers\Api\V1\OrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::apiResource('orders', OrderController::class);
});
```

في تطبيقات Laravel الجديدة، يُنشئ الأمر `php artisan install:api` ملف `routes/api.php` (ومساراته تبدأ تلقائيًا بـ `/api`) ويثبّت Sanctum.

## المخرجات عبر API Resources

- لا تُرجع نماذج Eloquent مباشرة أبدًا؛ فعمود جديد أو خاصية نسيت إخفاءها قد يتسرب إلى الاستجابة دون أن تنتبه.
- اجعل [API Resources](https://laravel.com/docs/eloquent-resources) العقد الصريح لكل استجابة، واستخدم `whenLoaded()` للعلاقات حتى لا تُطلق استعلامات إضافية.

```php
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'total' => $this->total,
            'currency' => $this->currency,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
```

## التحقق وشكل رسائل الخطأ

- تحقّق من كل عملية كتابة داخل Form Request (`php artisan make:request StoreOrderRequest`)؛ فتبقى وحدات التحكم خفيفة وتصبح القواعد قابلة لإعادة الاستخدام.
- حافظ على الشكل الافتراضي لاستجابة 422 التي يُرجعها Laravel لطلبات JSON، ووثّقه:

```json
{
    "message": "The items field is required.",
    "errors": {
        "items": ["The items field is required."]
    }
}
```

- إن كانت واجهتك ثنائية اللغة، فاجعل رسائل التحقق تتبع لغة الطلب (مثلًا من الترويسة `Accept-Language`) مع بقاء المفاتيح نفسها بالإنجليزية، حتى يعتمد عليها التطبيق برمجيًا.
- تأكد أن مسارات الواجهة تُرجع أخطاء JSON دائمًا، حتى لو نسي التطبيق إرسال الترويسة `Accept: application/json`. في `bootstrap/app.php` استخدم `$exceptions->shouldRenderJsonWhen(...)` للمسارات التي تبدأ بـ `api/*`.
- لا تكشف تفاصيل الأخطاء الداخلية أبدًا: أبقِ `APP_DEBUG=false` في بيئة الإنتاج.

## الترقيم والتصفية والترتيب

- رقّم كل نقطة تُرجع مجموعة، دون استثناء، حتى للجداول «الصغيرة».
- استخدم `paginate()` حين يحتاج التطبيق إلى أرقام صفحات وعدد إجمالي، واستخدم `cursorPaginate()` للخلاصات والتمرير اللانهائي والجداول الكبيرة؛ فهو يتجنب كلفة العدّ ويبقى ثابتًا عند إضافة صفوف جديدة.
- ضع حدًا أقصى لـ `per_page` على الخادم حتى لا يطلب أحد كل البيانات دفعة واحدة.
- حدّد قائمة مسموحة لحقول التصفية والترتيب، ولا تمرّر قيمة من رابط الطلب مباشرة إلى `orderBy()`.

```php
$sort = in_array($request->query('sort'), ['created_at', 'total'], true)
    ? $request->query('sort')
    : 'created_at';

$orders = $request->user()->orders()
    ->with('items')
    ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
    ->orderByDesc($sort)
    ->cursorPaginate(min((int) $request->query('per_page', 20), 100));

return OrderResource::collection($orders);
```

## المصادقة والتفويض

- لتطبيقات الجوال الخاصة بك وللوصول البسيط من أطراف خارجية، تكفي غالبًا رموز [Sanctum](https://laravel.com/docs/sanctum). امنح الرموز صلاحيات محددة (`orders:read` و`orders:write`) وتحقق منها.
- المصادقة تحدد هوية المتصل، والتفويض يحدد ما يحق له الوصول إليه. ضع التفويض في السياسات (Policies) لا في جمل `if` متناثرة.
- استدعِ `Gate::authorize('update', $order)` داخل وحدة التحكم، أو استخدم الوسيط `can:update,order` على المسار.
- اربط الاستعلامات بالمستخدم (`$request->user()->orders()`)، حتى يحصل من يخمّن معرّفًا على `404` لا على بيانات شخص آخر.

## تحديد معدل الطلبات (Rate Limiting)

عرّف المحددات بأسماء داخل الدالة `boot()` في أحد مزوّدي الخدمة، ثم طبّقها عبر الوسيط `throttle`:

```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('api', function (Request $request) {
    return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
});
```

استخدم محددات أشد للنقاط المكلفة أو الحساسة، مثل تسجيل الدخول ورموز OTP والتصدير. يتلقى التطبيق الاستجابة `429` مع ترويسة `Retry-After`، وهذا عقد يمكن لمطوري التطبيق البناء عليه.

## منع التكرار في المدفوعات والطلبات

تطبيق جوال على شبكة ضعيفة سيعيد إرسال طلب `POST`، ودون حماية تتحول لمسة واحدة إلى طلبين أو عمليتي دفع. اطلب من التطبيق إرسال ترويسة `Idempotency-Key` بقيمة فريدة لكل محاولة، واحفظها مع فهرس فريد، وأرجِع السجل الموجود عند التكرار:

```php
public function store(StoreOrderRequest $request): OrderResource
{
    $key = $request->header('Idempotency-Key');
    abort_if(blank($key), 400, 'The Idempotency-Key header is required.');

    $order = Order::createOrFirst(
        ['user_id' => $request->user()->id, 'idempotency_key' => $key],
        $request->validated(),
    );

    return new OrderResource($order);
}
```

تعتمد `createOrFirst()` على فهرس فريد على `(user_id, idempotency_key)`، فلا يستطيع طلبان متزامنان إنشاء صفّين. يُرجَع الطلب الجديد بالرمز `201`، أما التكرار فيُرجع الطلب نفسه بالرمز `200`. والفكرة ذاتها تنطبق على [إشعارات الدفع (Webhooks)](/ar/blog/معالجة-إشعارات-الدفع-في-لارافيل)، حيث تكون بوابة الدفع هي من يعيد المحاولة.

## التوثيق

- وثّق كل نقطة: الطريقة والمسار والمصادقة وحقول الطلب ومثال الاستجابة ورموز الأخطاء.
- ولّد المرجع من الكود أو من ملف OpenAPI متى أمكن، حتى لا يبتعد التوثيق عن الواقع.
- انشر سجل تغييرات لكل إصدار؛ فهو أكثر ما يقرؤه مطورو التطبيقات.

## الاختبار باستخدام Pest

اختبارات الميزات أرخص طريقة لتثبيت العقد. اختبر رموز الحالة وشكل الاستجابة والتفويض، لا المسار السعيد وحده.

```php
use App\Models\Order;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists only the user\'s orders', function () {
    $user = User::factory()->create();
    $order = Order::factory()->for($user)->create();
    Order::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/v1/orders')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $order->id);
});

it('rejects an order without items', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/orders', [], ['Idempotency-Key' => 'test-1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items']);
});
```

<aside data-callout="tip">

**نصيحة:** أضف لكل نقطة اختبارًا يتأكد أن المستخدم لا يستطيع قراءة بيانات مستخدم آخر أو تعديلها؛ فهذا يلتقط أخطر أنواع أخطاء الواجهات.

</aside>

## الخلاصة

اختر ثلاثة بنود تفتقدها واجهتك الحالية وأصلحها قبل إضافة نقاط جديدة؛ فالاتساق تتراكم فائدته مع الوقت. وإن كانت واجهتك تغذي أعمالًا في الخلفية، فدليلنا عن [تشغيل طوابير Laravel في بيئة الإنتاج](/ar/blog/طوابير-لارافيل-في-بيئة-الإنتاج) يغطي النصف الآخر. تصميم الواجهات هو جوهر خدمة [تطوير واجهات API](/ar/services/تطوير-واجهات-api) لدينا، وإن أردت تقديرًا لواجهة جديدة أو مراجعة لواجهة قائمة، [اطلب عرض سعر](/ar/quote).
