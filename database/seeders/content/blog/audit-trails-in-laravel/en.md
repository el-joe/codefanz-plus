Most Laravel applications log what changed, if they log anything at all. For clinics, finance tools, HR systems and admin panels full of personal data, that is only half the story. The question that comes up after an incident, or in a compliance review, is usually "who opened this record, when, and why?", and a log of edits cannot answer it.

An audit trail is only useful if people trust it, and they will only trust it if nobody can quietly edit or delete it, including your own application. This article describes the append-only audit trail we build into Laravel projects that handle sensitive records: what to store, how to make the table refuse changes, where the write belongs in the request, how emergency access works, and the tests that prove it all holds.

## Record reads, not only writes

Packages that hook into Eloquent's `updated` and `deleted` events give you a change history for free. But reading a patient file, exporting a customer list or viewing a salary is often more sensitive, and it fires no model event.

So treat the audit trail as a record of access, with changes as one kind of access. The actions we record on most projects:

- **viewed**: a person opened a single sensitive record.
- **exported**: a person downloaded a list or a file containing many records.
- **created**, **updated**, **deleted**: the usual changes, with a diff for updates.
- **break_glass**: a person used emergency access outside their normal permissions.

Do not record every list page or search result; a trail that logs everything buries the entries that matter. Record actions on the models you have marked as sensitive.

## What to store

Each entry answers five questions: who, did what, to which record, why, and from where.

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

There is no `updated_at`, because rows are never updated. There is also no foreign key on `actor_id`. A constraint with `nullOnDelete()` would make the database update audit rows when a user is deleted, which is exactly what the table must refuse. Keep the ID; the trail should outlive the account.

The diff needs care. It must never contain passwords, tokens, two-factor secrets or anything else you would not print on a screen. We build it from the model's own hidden attributes, so the rule lives in one place:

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

For fields that are sensitive but not hidden, such as a national ID number, store only the fact that the field changed, not its values.

## Enforcing append-only

### In the application

The model should refuse updates and deletes outright:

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

Also make sure there is no route, admin panel action or console command that edits entries. That is necessary but not enough: `AuditEntry::query()->update([...])` and raw queries skip model events entirely.

### In the database

The real guarantee comes from the database. In PostgreSQL, the application's database user should not own the table, and should lose the right to change it:

```sql
REVOKE UPDATE, DELETE, TRUNCATE ON audit_entries FROM app_user;
```

In MySQL, table-level privileges are awkward when the application user already has privileges on the whole schema, so we use triggers instead:

```sql
CREATE TRIGGER audit_entries_no_update BEFORE UPDATE ON audit_entries
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_entries is append-only';

CREATE TRIGGER audit_entries_no_delete BEFORE DELETE ON audit_entries
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_entries is append-only';
```

`TRUNCATE` does not fire triggers in MySQL, so do not give the application user the `DROP` privilege it requires. Run migrations with a separate, more privileged user.

<aside data-callout="warning">

**Warning:** Anyone with full database access can still rewrite history. If you need protection against your own administrators, ship entries to separate write-once storage as well, and restrict who holds those credentials.

</aside>

## Same transaction or after commit?

For changes, write the audit entry inside the same transaction as the change itself:

```php
DB::transaction(function () use ($request, $patient) {
    $patient->update($request->validated());
    Audit::record('updated', $patient, changes: Audit::diff($patient));
});
```

Either both rows commit or neither does. Recording it in a queued job or an after-commit callback keeps requests slightly faster but opens a gap: if the worker is down, the queue loses the job or the process dies between commit and dispatch, the change exists with no record of who made it. A request that is a few milliseconds slower is a much smaller problem than a hole in the trail. Queues are excellent for notifications and reports, as we cover in [Laravel queues in production](/en/blog/laravel-queues-in-production), but not for this.

For reads, record the entry before returning the data. If the insert fails, the request fails and the record is not shown. That sounds strict, but "we showed the data and could not record it" is the case auditors ask about.

## Break-glass access

Real systems have emergencies: a doctor covering another clinic's patient at night, or a support lead who must fix an account outside their region. Blocking them helps nobody; letting them in silently defeats the trail. Break-glass access does both: it lets the person in, requires a reason, and makes the use visible.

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

The policy's `view` method then accepts an unexpired break-glass grant from the session. Review every break-glass entry weekly, and limit the `breakGlass` ability to roles that need it.

## Querying and retention

The composite index answers "who touched this record?" quickly, and the `actor_id` index answers "what did this person do last month?". Build both screens into the admin panel, read-only, and record that someone viewed the trail too.

How long to keep entries is not a technical decision. Health, financial and employment records often have legal retention periods, and those differ by country and sector; a lawyer or your regulator decides them. Technically, plan for growth from the start: partition by month or move old entries to cheaper storage, and run any purge with a separate database role through a documented job, not through the application. If you serve several clients from one database, add the tenant to every entry and every index, as in our guide to [multi-tenancy in Laravel](/en/blog/multi-tenancy-in-laravel).

## Tests that prove it

The trail matters most on the day something goes wrong, which is a bad day to discover it was never written. A few Pest tests cover the important guarantees:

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

Add one test against the real database engine that runs a raw `UPDATE` and expects it to fail. That test catches the day someone recreates the table without the triggers.

## Where to start

- List the models that hold sensitive data, and the actions on them worth recording.
- Create the table without `updated_at` or foreign keys, and add the model guards.
- Revoke `UPDATE` and `DELETE` (PostgreSQL) or add triggers (MySQL), and run migrations as a separate user.
- Record changes in the same transaction, and reads before the response.
- Add break-glass access with a required reason and a weekly review.
- Agree on retention with whoever is legally responsible, then write the tests.
