تتفق معظم الفرق على أنها يجب أن تكتب اختبارات، لكن عددًا أقل يتفق على ماذا يختبر، وهنا تنحرف مجموعات الاختبارات في الاتجاهين. بعض المشاريع لا تملك أي اختبار للشيفرة التي تحرّك المال. وبعضها يملك مئات الاختبارات التي تتأكد أن Laravel يعيد مجموعة من `hasMany`، فتنكسر مع كل إعادة هيكلة، ومع ذلك تفوتها الثغرة التي تصل إلى الإنتاج.

قاعدتنا بسيطة: اختبر ما سيؤلمك إن انكسر، وفي المستوى الذي سينكسر فيه. يشرح هذا المقال ما يعنيه ذلك في تطبيق Laravel مع Pest، وما نتجاوزه عمدًا، وكيف نستخدم المصانع (Factories) والبدائل المزيفة (Fakes)، وإعداد CI صغيرًا يشغّل كل ذلك مع كل دفع للشيفرة.

## ابدأ بما سيؤلمك

قبل كتابة أي اختبار اسأل: ماذا يحدث إن كانت هذه الشيفرة خاطئة؟ زر في غير مكانه إزعاج. أما عميل يرى فاتورة عميل آخر فحادثة. وزّع وقت الاختبار بحسب ذلك.

في معظم المشاريع تحمل أربعة مجالات معظم الخطر.

### قواعد العمل

القواعد التي تميّز منتجك: من يحق له إلغاء الطلب وحتى متى، ومتى يصبح موعد الحجز غير متاح، وماذا يحدث حين ينتهي الاشتراك. هذه القواعد تتغير كثيرًا وتنكسر بصمت، لأن لا شيء يتعطل حين تكون القاعدة خاطئة. اكتب اختبارًا لكل قاعدة، وسمّه بلغة العمل:

```php
it('does not allow cancelling an order after it has shipped', function () {
    $order = Order::factory()->shipped()->create();

    $this->actingAs($order->customer)
        ->post(route('orders.cancel', $order))
        ->assertForbidden();

    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
});
```

### الصلاحيات وحدود المستأجرين

كل مسار يستقبل معرّفًا فرصة لقراءة شيء يملكه غيرك أو تعديله. اختبر الحالة السلبية: سجّل الدخول بمستخدم آخر، أو بمستخدم من مستأجر آخر، وتوقع 403 أو 404.

```php
it('hides other vendors orders', function () {
    $vendor = Vendor::factory()->create();
    $foreignOrder = Order::factory()->create(); // belongs to another vendor

    $this->actingAs($vendor->owner)
        ->get(route('vendor.orders.show', $foreignOrder))
        ->assertNotFound();
});
```

في التطبيقات متعددة المستأجرين تكون هذه الاختبارات أثمن ما لديك. ويشرح مقالنا عن [تعدد المستأجرين في Laravel](/ar/blog/تعدد-المستأجرين-في-لارافيل) أين يتسرب عزل المستأجرين عادةً.

### المال

الإجماليات والخصومات والضرائب والمبالغ المستردة وتحويل العملات والتقريب. خزّن المبالغ أعدادًا صحيحة بأصغر وحدة للعملة، وثبّت كل قاعدة حساب باختبار. أصناف الحساب الخالصة هي المكان الذي تتألق فيه اختبارات الوحدة (Unit tests)، لأنه لا يوجد HTTP ولا قاعدة بيانات لتجهيزهما:

```php
it('rounds VAT once on the order total', function () {
    $totals = (new OrderTotals(vatPercent: 14))->calculate([3333, 3333, 3334]);

    expect($totals->vat)->toBe(1400)
        ->and($totals->grand)->toBe(11400);
});
```

التقريب لكل سطر على حدة سيعطي هنا 1401. أيّ القاعدتين صحيحة سؤال للمحاسب لا للمطوّر؛ وحين تحصل على الإجابة اكتبها اختبارًا حتى لا يغيّرها أحد عن غير قصد.

### التحقق عند حدود الثقة

اختبر التحقق من المدخلات القادمة من الخارج: النماذج العامة ونقاط API والإشعارات (Webhooks) ورفع الملفات. أنت لا تختبر أن قاعدة `email` في Laravel تعمل، بل تختبر أن القاعدة مطبّقة فعلًا على هذا الحقل في هذه النقطة. ومجموعات البيانات (Datasets) في Pest تجعل ذلك مختصرًا:

```php
it('rejects invalid phone numbers', function (string $phone) {
    $this->actingAs(User::factory()->create())
        ->postJson(route('addresses.store'), [...validAddress(), 'phone' => $phone])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone');
})->with(['', '123', '+20 abc', str_repeat('1', 30)]);
```

## اختبارات الميزات قبل اختبارات الوحدة في HTTP

لكل ما يمر عبر مسار، اكتب اختبار ميزة (Feature test) يرسل طلبًا حقيقيًا عبر الوسطاء والتحقق والسياسة والمتحكم، ثم يفحص الاستجابة وقاعدة البيانات. أما اختبار الوحدة لدالة في متحكم مع محاكاة كل شيء فيختبر في الغالب المحاكاة نفسها.

احتفظ باختبارات الوحدة للشيفرة التي تحمل منطقًا خاصًا بها دون إطار عمل حولها: الحاسبات والمحلّلات وآلات الحالة وكائنات القيمة. وفي مشروع Laravel نموذجي لدينا يفوق عدد اختبارات الميزات عدد اختبارات الوحدة بفارق كبير، وتكشف أخطاء حقيقية أكثر.

## المصانع والحالات

لا تكون الاختبارات مقروءة إلا إذا كان تجهيزها قصيرًا. اجعل لكل نموذج مصنعًا بقيم افتراضية معقولة، وأضف حالات (States) للمواقف التي تهتم بها قواعدك:

```php
public function shipped(): static
{
    return $this->state(fn () => [
        'status' => OrderStatus::Shipped,
        'shipped_at' => now(),
    ]);
}
```

عندها يُقرأ `Order::factory()->shipped()->create()` كالقاعدة التي يخدمها. وتجنّب ملء قاعدة البيانات كاملة لكل اختبار؛ أنشئ فقط ما يحتاجه الاختبار، حتى يشير الاختبار الفاشل إلى شيء واحد.

<aside data-callout="tip">

**نصيحة:** أضف `RefreshDatabase` مرة واحدة لكل اختبارات الميزات في `tests/Pest.php` عبر `pest()->extend(Tests\TestCase::class)->use(Illuminate\Foundation\Testing\RefreshDatabase::class)->in('Feature');`، حتى لا يعتمد أي اختبار على بيانات تركها اختبار آخر.

</aside>

## زيّف ما لا تملكه

يجب ألا تستدعي الاختبارات أبدًا بوابة دفع حقيقية، أو ترسل رسالة SMS حقيقية، أو ترفع ملفًا إلى مخزن حقيقي. البدائل المزيفة في Laravel تستبدل كل اعتمادية خارجية، وتتيح لك التأكد مما كان سيحدث:

```php
it('charges the gateway and sends a receipt', function () {
    Http::preventStrayRequests();
    Http::fake(['api.gateway.test/*' => Http::response(['id' => 'ch_1', 'status' => 'succeeded'])]);
    Queue::fake();
    Notification::fake();

    $order = Order::factory()->pending()->create();

    $this->actingAs($order->customer)
        ->post(route('orders.pay', $order))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    Queue::assertPushed(GenerateInvoice::class);
    Notification::assertSentTo($order->customer, PaymentReceived::class);
});
```

- **`Http::fake`** مع **`Http::preventStrayRequests()`** يجعل أي طلب خارجي غير متوقع يُفشل الاختبار بدل أن يصل إلى الإنترنت بصمت.
- **`Queue::fake`** يتأكد من إرسال المهمة إلى الطابور. واختبر سلوك المهمة نفسها منفصلًا باستدعاء دالة `handle`.
- **`Notification::fake`** و**`Mail::fake`** يتأكدان ممن كان سيُشعَر، دون إرسال أي شيء.
- **`Storage::fake`** مع `UploadedFile::fake()` يختبران رفع الملفات على قرص مؤقت.

زيّف عند حافة تطبيقك لا في داخله. وإن وجدت نفسك تحاكي أصناف الخدمات التي كتبتها أنت، فالاختبار على الأرجح قريب جدًا من التفاصيل الداخلية.

## ما نتجاوزه

- **إطار العمل نفسه.** علاقات Eloquent والتحويلات (Casts) وتسجيل المسارات وقواعد التحقق المدمجة يختبرها Laravel بنفسه.
- **الشيفرة البديهية.** دوال الجلب والموصّلات البسيطة والبُناة التي تكتفي بإسناد الخصائص.
- **الدوال الخاصة.** اختبرها عبر السلوك العام الذي يستخدمها.
- **لقطات HTML كاملة.** تفشل مع كل تعديل في النصوص، وتعلّم الناس تحديث اللقطات دون قراءتها. تأكد من النص أو العنصر المحدد الذي يهمك.
- **نسب التغطية لذاتها.** نسبة التغطية (Coverage) تخبرك بما نُفّذ لا بما فُحص. استخدمها لاكتشاف شيفرة خطرة بلا اختبار، لا كهدف بحد ذاته.

## إعداد CI صغير

لا تحميك الاختبارات إلا إذا عملت مع كل تغيير. ويكفي سير عمل قصير على GitHub Actions لمعظم المشاريع:

```yaml
name: tests
on: [push, pull_request]

jobs:
  pest:
    runs-on: ubuntu-latest
    services:
      mysql:
        image: mysql:8.4
        env:
          MYSQL_DATABASE: testing
          MYSQL_ROOT_PASSWORD: password
        ports: ['3306:3306']
        options: --health-cmd="mysqladmin ping" --health-interval=10s --health-timeout=5s --health-retries=5
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          coverage: none
      - run: composer install --no-interaction --prefer-dist
      - run: composer audit
      - run: cp .env.example .env && php artisan key:generate
      - run: ./vendor/bin/pest --parallel --ci
        env:
          DB_CONNECTION: mysql
          DB_HOST: 127.0.0.1
          DB_DATABASE: testing
          DB_USERNAME: root
          DB_PASSWORD: password
```

شغّل الاختبارات على محرك قاعدة البيانات نفسه المستخدم في الإنتاج. SQLite في الذاكرة أسرع، لكنه يخفي اختلافات في استعلامات JSON وترتيب النصوص (Collation) والأقفال ستظهر لاحقًا. واحمِ الفرع الرئيسي حتى لا يُدمج فيه شيء والبناء أحمر.

## من أين تبدأ

إن لم يكن في المشروع أي اختبار اليوم، فلا تحاول تغطية كل شيء. اكتب هذه أولًا، بهذا الترتيب:

1. اختبار صلاحيات سلبي واحد لكل مسار يستقبل معرّفًا.
2. اختبار لكل عملية حساب مالية.
3. اختبار لكل قاعدة عمل تسببت في خطأ من قبل.
4. اختبارات تحقق للنماذج العامة وواجهة API والإشعارات.
5. سير عمل CI، حتى تستمر الاختبارات في العمل.

هذه المجموعة صغيرة بما يكفي لتُكتب في أيام قليلة، وتكشف الأخطاء الأعلى كلفة. والاختبارات تجعل بقية العمل أكثر أمانًا أيضًا، من [تغييرات الواجهات البرمجية](/ar/blog/قائمة-تحقق-تصميم-واجهات-api-في-لارافيل) إلى عمليات النشر.
