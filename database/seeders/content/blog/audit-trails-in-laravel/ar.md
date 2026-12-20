معظم تطبيقات Laravel تسجّل ما تغيّر، إن سجّلت شيئًا أصلًا. لكن في أنظمة العيادات وأدوات المحاسبة وأنظمة الموارد البشرية ولوحات الإدارة المليئة بالبيانات الشخصية، هذا نصف القصة فقط. فالسؤال الذي يُطرح بعد أي حادثة أو في أي مراجعة امتثال يكون عادةً: «من فتح هذا السجل، ومتى، ولماذا؟»، وسجلّ التعديلات وحده لا يجيب عنه.

ولا قيمة لسجل التدقيق (Audit trail) إلا إذا وثق به الناس، ولن يثقوا به إلا إذا استحال على أي أحد أن يعدّله أو يحذفه بصمت، بما في ذلك تطبيقك نفسه. نشرح في هذا المقال سجل التدقيق غير القابل للتعديل (Append-only) الذي نبنيه في مشاريع Laravel التي تتعامل مع سجلات حساسة: ماذا نخزّن، وكيف نجعل الجدول يرفض التغيير، وأين يُكتب القيد داخل الطلب، وكيف يعمل الوصول الطارئ، والاختبارات التي تثبت أن كل ذلك صامد.

## سجّل القراءة لا الكتابة فقط

الحزم التي تلتقط أحداث Eloquent مثل `updated` و`deleted` تمنحك تاريخ التعديلات مجانًا. لكن قراءة ملف مريض أو تصدير قائمة عملاء أو الاطلاع على راتب موظف كثيرًا ما تكون أكثر حساسية، ولا تطلق أي حدث في النموذج.

لذلك تعامل مع سجل التدقيق على أنه سجل وصول، والتعديل نوع واحد من أنواع الوصول. هذه الأفعال التي نسجّلها في معظم المشاريع:

- **viewed**: شخص فتح سجلًا حساسًا واحدًا.
- **exported**: شخص نزّل قائمة أو ملفًا يحوي سجلات كثيرة.
- **created** و**updated** و**deleted**: التعديلات المعتادة، مع الفروق في حالة التحديث.
- **break_glass**: شخص استخدم الوصول الطارئ خارج صلاحياته المعتادة.

لا تسجّل كل صفحة قائمة أو نتيجة بحث؛ فالسجل الذي يحفظ كل شيء يدفن القيود المهمة. سجّل الأفعال على النماذج التي حددتها حساسةً فقط.

## ماذا تخزّن

كل قيد يجيب عن خمسة أسئلة: من، وفعل ماذا، وبأي سجل، ولماذا، ومن أين.

```php
Schema::create('audit_entries', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('actor_id')->nullable()->index(); // no foreign key, see below
    $table->string('action', 40);
    $table->string('subject_type');
    $table->unsignedBigInteger('subject_id');
    $table->string('reason')->nullable();
    $table->json('changes')->nullable();
    $table->ipAddress('ip')->nullable();
    $table->timestamp('created_at')->useCurrent();

    $table->index(['subject_type', 'subject_id', 'created_at']);
});
```

لا يوجد عمود `updated_at` لأن الصفوف لا تُحدَّث أبدًا. ولا يوجد مفتاح أجنبي (Foreign key) على `actor_id`؛ فقيد مع `nullOnDelete()` سيجعل قاعدة البيانات تحدّث صفوف التدقيق عند حذف مستخدم، وهذا بالضبط ما يجب أن يرفضه الجدول. احتفظ بالمعرّف؛ فالسجل يجب أن يعيش أطول من الحساب.

أما الفروق (Diff) فتحتاج إلى عناية. يجب ألا تحتوي أبدًا على كلمات مرور أو رموز وصول أو أسرار المصادقة الثنائية أو أي شيء لا تعرضه على الشاشة. نحن نبنيها اعتمادًا على الحقول المخفية في النموذج نفسه، حتى تبقى القاعدة في مكان واحد:

```php
final class Audit
{
    public static function record(string $action, Model $subject, ?string $reason = null, ?array $changes = null): void
    {
        AuditEntry::create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'reason' => $reason,
            'changes' => $changes,
            'ip' => request()->ip(),
        ]);
    }

    public static function diff(Model $model): array
    {
        return collect($model->getChanges())
            ->except([...$model->getHidden(), 'updated_at'])
            ->map(fn ($new, $key) => ['from' => $model->getPrevious()[$key] ?? null, 'to' => $new])
            ->all();
    }
}
```

وللحقول الحساسة غير المخفية، مثل الرقم القومي، خزّن حقيقة أن الحقل تغيّر فقط، دون القيم نفسها.

## فرض عدم التعديل

### داخل التطبيق

يجب أن يرفض النموذج التحديث والحذف رفضًا صريحًا:

```php
class AuditEntry extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit entries are append-only.'));
    }
}
```

وتأكد كذلك من عدم وجود أي مسار أو إجراء في لوحة الإدارة أو أمر في الطرفية يعدّل القيود. هذا ضروري لكنه لا يكفي، لأن `AuditEntry::query()->update([...])` والاستعلامات الخام تتجاوز أحداث النموذج تمامًا.

### داخل قاعدة البيانات

الضمان الحقيقي يأتي من قاعدة البيانات. في PostgreSQL يجب ألا يكون مستخدم قاعدة البيانات الذي يعمل به التطبيق مالكًا للجدول، وأن تُسحب منه صلاحية تغييره:

```sql
REVOKE UPDATE, DELETE, TRUNCATE ON audit_entries FROM app_user;
```

وفي MySQL تصبح الصلاحيات على مستوى الجدول مربكة حين يملك المستخدم صلاحيات على قاعدة البيانات كلها، لذا نستخدم المشغّلات (Triggers) بدلًا منها:

```sql
CREATE TRIGGER audit_entries_no_update BEFORE UPDATE ON audit_entries
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_entries is append-only';

CREATE TRIGGER audit_entries_no_delete BEFORE DELETE ON audit_entries
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_entries is append-only';
```

الأمر `TRUNCATE` لا يطلق المشغّلات في MySQL، فلا تمنح مستخدم التطبيق صلاحية `DROP` التي يحتاجها هذا الأمر. وشغّل الترحيلات (Migrations) بمستخدم منفصل أعلى صلاحية.

<aside data-callout="warning">

**تنبيه:** من يملك صلاحية كاملة على قاعدة البيانات يستطيع إعادة كتابة التاريخ رغم كل ذلك. إن كنت تحتاج إلى حماية حتى من مسؤولي النظام لديك، فأرسل القيود أيضًا إلى تخزين منفصل لا يقبل إلا الكتابة مرة واحدة، وقيّد من يملك بيانات الدخول إليه.

</aside>

## داخل المعاملة نفسها أم بعد تأكيدها؟

في حالة التعديل، اكتب قيد التدقيق داخل المعاملة (Transaction) نفسها التي تحمل التعديل:

```php
DB::transaction(function () use ($request, $patient) {
    $patient->update($request->validated());
    Audit::record('updated', $patient, changes: Audit::diff($patient));
});
```

إما أن يُحفظ الصفّان معًا أو لا يُحفظ أيّ منهما. أما تسجيله في مهمة على الطابور أو بعد تأكيد المعاملة (After commit) فيجعل الطلب أسرع قليلًا لكنه يفتح ثغرة: إن توقف العامل، أو فقد الطابور المهمة، أو انتهت العملية بين التأكيد والإرسال، يبقى التعديل موجودًا دون أي أثر لمن قام به. طلب أبطأ ببضعة أجزاء من الثانية مشكلة أصغر بكثير من فجوة في سجل التدقيق. الطوابير ممتازة للإشعارات والتقارير، كما شرحنا في [طوابير Laravel في بيئة الإنتاج](/ar/blog/طوابير-لارافيل-في-بيئة-الإنتاج)، لكنها ليست لهذا الغرض.

أما في حالة القراءة، فسجّل القيد قبل إعادة البيانات. إن فشل الإدخال فشل الطلب ولم يُعرض السجل. يبدو هذا صارمًا، لكن حالة «عرضنا البيانات ولم نتمكن من تسجيل ذلك» هي بالضبط ما يسأل عنه المدققون.

## الوصول الطارئ (Break-glass)

الأنظمة الحقيقية فيها طوارئ: طبيب يغطي مريضًا من عيادة أخرى ليلًا، أو مسؤول دعم يجب أن يصلح حسابًا خارج منطقته. منعهم لا يفيد أحدًا، والسماح لهم بصمت يُفرغ السجل من معناه. الوصول الطارئ يجمع الأمرين: يسمح بالدخول، ويشترط ذكر السبب، ويجعل الاستخدام ظاهرًا.

```php
public function breakGlass(Request $request, Patient $patient): RedirectResponse
{
    $data = $request->validate(['reason' => ['required', 'string', 'min:15', 'max:500']]);

    Gate::authorize('breakGlass', $patient);

    Audit::record('break_glass', $patient, $data['reason']);
    $request->session()->put("break_glass.{$patient->id}", now()->addMinutes(30)->timestamp);

    // Notify the record owner or the security lead here.

    return to_route('patients.show', $patient);
}
```

بعد ذلك تقبل الدالة `view` في السياسة (Policy) منحة وصول طارئ لم تنتهِ مدتها من الجلسة. راجع كل قيد وصول طارئ أسبوعيًا، واقصر صلاحية `breakGlass` على الأدوار التي تحتاجها فعلًا.

## الاستعلام ومدة الاحتفاظ

الفهرس المركّب يجيب سريعًا عن سؤال «من تعامل مع هذا السجل؟»، والفهرس على `actor_id` يجيب عن «ماذا فعل هذا الشخص الشهر الماضي؟». ابنِ الشاشتين في لوحة الإدارة للقراءة فقط، وسجّل أيضًا أن أحدًا اطّلع على سجل التدقيق.

أما مدة الاحتفاظ بالقيود فليست قرارًا تقنيًا. السجلات الطبية والمالية وسجلات التوظيف كثيرًا ما تخضع لمدد احتفاظ قانونية تختلف من بلد إلى آخر ومن قطاع إلى آخر، ويحددها محامٍ أو الجهة الرقابية المختصة. أما تقنيًا فخطّط للنمو من البداية: قسّم الجدول شهريًا أو انقل القيود القديمة إلى تخزين أرخص، ونفّذ أي حذف عبر دور منفصل في قاعدة البيانات ومن خلال مهمة موثّقة، لا من داخل التطبيق. وإن كنت تخدم عدة عملاء من قاعدة بيانات واحدة فأضف المستأجر إلى كل قيد وكل فهرس، كما في دليلنا عن [تعدد المستأجرين في Laravel](/ar/blog/تعدد-المستأجرين-في-لارافيل).

## اختبارات تثبت ذلك

تظهر قيمة سجل التدقيق في اليوم الذي يحدث فيه خطأ، وهو أسوأ يوم لتكتشف أنه لم يُكتب قط. بضعة اختبارات في Pest تغطي الضمانات المهمة:

```php
it('records who viewed a patient', function () {
    $doctor = User::factory()->create();
    $patient = Patient::factory()->create();

    $this->actingAs($doctor)->get(route('patients.show', $patient))->assertOk();

    expect(AuditEntry::where('action', 'viewed')->sole())
        ->actor_id->toBe($doctor->id)
        ->subject_id->toBe($patient->id);
});

it('never stores hidden attributes in a diff', function () {
    $user = User::factory()->create();
    $user->update(['name' => 'New name', 'password' => 'new-secret-password']);

    expect(Audit::diff($user))->toHaveKey('name')->not->toHaveKey('password');
});

it('refuses to change an entry', function () {
    $entry = AuditEntry::create(['action' => 'viewed', 'subject_type' => 'patient', 'subject_id' => 1]);

    expect(fn () => $entry->update(['reason' => 'edited']))->toThrow(LogicException::class);
});
```

وأضف اختبارًا واحدًا على محرك قاعدة البيانات الحقيقي ينفّذ أمر `UPDATE` خامًا ويتوقع فشله. هذا الاختبار يكشف اليوم الذي يعيد فيه أحدهم إنشاء الجدول دون المشغّلات.

## من أين تبدأ

- اكتب قائمة بالنماذج التي تحمل بيانات حساسة، والأفعال عليها التي تستحق التسجيل.
- أنشئ الجدول دون `updated_at` ودون مفاتيح أجنبية، وأضف الحماية في النموذج.
- اسحب صلاحيتي `UPDATE` و`DELETE` في PostgreSQL أو أضف المشغّلات في MySQL، وشغّل الترحيلات بمستخدم منفصل.
- سجّل التعديلات داخل المعاملة نفسها، والقراءات قبل إرسال الاستجابة.
- أضف الوصول الطارئ مع سبب إلزامي ومراجعة أسبوعية.
- اتفق على مدة الاحتفاظ مع المسؤول قانونيًا، ثم اكتب الاختبارات.
