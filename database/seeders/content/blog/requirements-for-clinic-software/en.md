Clinic software looks simple from the outside: a calendar, a patient list, a few forms and an invoice. The hard requirements are the ones that do not show up in a demo. They decide whether a patient's allergy is visible at the right moment, whether a signed note can quietly change, and whether one clinic can ever see another clinic's patients.

We learned these requirements by building [Kanaf](/en/portfolio/kanaf), our own Arabic-first clinic management platform for reception, doctors, the laboratory, billing and insurance. This article lists the requirements we would not skip again, and why. It is a software article, not medical or legal advice; where the answer depends on a country's rules, we say so.

<aside data-callout="info">

**Info:** Kanaf is built and tested on our side and is not launched yet. Nothing here describes a client deployment or claims regulatory approval.

</aside>

## One patient, one record

Everything in a clinic hangs off the patient record, so duplicates are expensive. A patient registered twice has two histories, and the doctor sees half of each.

Duplicates are common in Arabic-speaking markets for ordinary reasons. The same name is written as "محمد" in one visit and "Mohamed" or "Muhammad" in another. Family members often share one mobile number. National ID numbers are not always collected at reception.

What works:

- **Normalise before matching.** Compare Arabic names after unifying letter variants (أ إ آ to ا, ة to ه, ى to ي) and removing diacritics.
- **Match on a combination**, such as normalised name, date of birth and phone, and show likely matches at registration time.
- **Suggest, never auto-merge.** A person confirms a merge, the merge is logged, and it can be reversed.

## Scheduling and walk-ins

Clinics rarely run on appointments alone. The schedule has to handle each doctor's working hours per branch, slot lengths that vary by service, walk-ins who join the same queue as booked patients, check-in, no-shows and late arrivals. Reception and the doctor should see the same live queue, so nobody has to walk down a corridor to ask who is next.

Prevent double booking in the database, not only in the interface. Two receptionists clicking the same slot at the same second is a normal Tuesday.

## Signed visit notes can only be amended

A visit note is a draft until the doctor signs it. After that, it must not change. Corrections are added as amendments that record who made them, when and why, and the original stays visible next to them.

Enforce this in the model as well as in the interface:

```php
class VisitNote extends Model
{
    protected static function booted(): void
    {
        static::updating(function (VisitNote $note): void {
            if ($note->getOriginal('signed_at') !== null) {
                throw new LogicException('A signed note cannot be edited. Add an amendment.');
            }
        });

        static::deleting(fn (): never => throw new LogicException('Visit notes are never deleted.'));
    }
}
```

Model events do not fire on mass updates through the query builder, so never update notes in bulk, and consider removing `UPDATE` and `DELETE` privileges on the notes table for the application's database user.

## Allergies before prescribing

Allergies belong in the patient header on every clinical screen, not on a tab someone has to open. Before a prescription is printed, the recorded allergies are shown and the doctor acknowledges them.

Two states are easy to confuse and must stay separate: "no known allergies", which someone asked about and recorded, and "not recorded", which means nobody asked. Showing an empty list for both is how an allergy gets missed.

<aside data-callout="warning">

**Warning:** Showing recorded allergies is not the same as checking drug interactions. Interaction checks need a maintained clinical drug database and change the nature of the product; do not improvise them.

</aside>

## Lab results with reference ranges and critical values

A lab result is a value, a unit and a reference range. Ranges differ by laboratory, method, age and sex, so store the range that applied with each result instead of looking it up later from a table that may have changed.

Results outside the range are flagged. Critical values, as defined by the laboratory's own list, need more: the responsible doctor must acknowledge them, the acknowledgement is recorded with a time, and the clinic decides what happens if nobody acknowledges within its agreed window. Results reach the patient portal only after a doctor releases them.

## Billing with the insurer's share

Clinic invoices are often split. Each line has a patient share and an insurer share, depending on the coverage. The workflow around it includes checking coverage, pre-authorisation for some services, submitting the claim, and recording what the insurer actually paid. When a claim is partly rejected, the difference may move back to the patient, and that change must be visible on the same invoice.

Store amounts as integers in minor units. Refunds and voids need a written reason and are never deletions. Insurer integrations differ by country and by insurer, so plan them as separate work with their own documentation.

## Consent and privacy

Record consent as data: what was agreed, which version of the text, when, and who captured it. Allow withdrawal and keep the history.

Give each role the minimum access it needs. Reception needs contact details and appointments, not visit notes. The cashier needs invoices, not lab results.

## An audit trail of every record view

Medical records need an audit trail of reads, not only of changes. Every time someone opens a patient record, log who, which patient, when and from where. The log is append-only and someone reviews it. Our guide to [audit trails in Laravel](/en/blog/audit-trails-in-laravel) covers making it tamper-evident.

```php
public function show(Patient $patient): PatientResource
{
    $this->authorize('view', $patient);

    RecordView::create([
        'user_id' => auth()->id(),
        'patient_id' => $patient->id,
        'ip' => request()->ip(),
    ]);

    return new PatientResource($patient);
}
```

Log the view where a person actually opens the record, not in a model event that fires for every list query; otherwise the log fills with noise nobody can review.

## Data isolation between clinics

A platform that serves several clinics must make cross-clinic access impossible by default. Every clinical table carries the clinic identifier, queries are scoped automatically, uploaded files are stored per clinic, and tests deliberately try to read another clinic's patient and expect a refusal. Our article on [multi-tenancy in Laravel](/en/blog/multi-tenancy-in-laravel) compares the main approaches.

## The software records; it does not diagnose

Kanaf records what clinicians observe and decide: vital signs, history, examination, coded diagnoses and plans. It does not suggest diagnoses or doses. That is a deliberate product boundary. In many countries, software that recommends diagnoses or treatment can be regulated as a medical device, which brings a very different level of evidence and approval. If you want decision support, treat it as a separate project with its own legal review.

## Rules differ by country

Health data rules, retention periods, consent wording, where data may be hosted and who may see what all differ between Egypt, Saudi Arabia, the UAE and other markets, and they change. We design for the strictest reasonable defaults, but a lawyer who knows the target country must review the product before launch. That review decides, not the software team.

## Where to start

- One patient record with duplicate suggestions and reviewed merges.
- A shared live queue for bookings and walk-ins, with double booking blocked in the database.
- Visit notes that lock on signing and accept amendments only.
- Allergies visible on every clinical screen and acknowledged before prescribing.
- Lab results stored with their reference range, and critical values that require acknowledgement.
- Invoices that split patient and insurer shares, with reasons on every refund and void.
- Consent as data, role-based access, and a read audit trail.
- Clinic isolation enforced in the data layer and proven by tests.
- A local lawyer's review before the first real patient.
