Multi-tenancy in Laravel starts with one decision that is expensive to reverse: where the line between one customer's data and another's actually lives. Every SaaS product that serves more than one company has to answer it, and the answer shapes migrations, reporting, backups, pricing and the way you test.

This guide compares the three common isolation strategies, shows how to identify the current tenant, and walks through the code that keeps a shared-table design honest. It is written for teams building B2B products on Laravel who want to choose deliberately rather than by accident.

## Three isolation strategies

### Shared tables with a tenant_id

Every tenant-owned table gets a `tenant_id` column, and every query filters on it. One database, one schema, one set of migrations. This is the simplest to operate and the cheapest to run, and it is where most products start. The risk is obvious: a single forgotten `where` clause shows one customer's data to another.

### A schema or database per tenant

Each tenant gets its own database (or its own schema, on engines that support schemas well). The application switches connection once it knows who the tenant is. Isolation is much stronger, because a query simply cannot reach another tenant's rows. The price is operational: migrations must run once per tenant, connection management gets more involved, and cross-tenant reporting needs a separate pipeline.

### Separate deployments

Each tenant gets its own copy of the application and its own infrastructure. This is the strongest isolation and the heaviest to operate. It usually makes sense only for a handful of large customers with contractual or regulatory requirements, often alongside a shared platform for everyone else.

## Comparing the options

| Concern | Shared tables | Database per tenant | Separate deployments |
|---|---|---|---|
| Isolation | Logical, enforced in code | Physical at the database level | Full, including infrastructure |
| Running cost | Lowest | Grows with tenant count | Highest |
| Migrations | Run once | Run per tenant, need orchestration | Run per deployment |
| Reporting across tenants | Plain SQL | Needs aggregation or a warehouse | Needs a separate pipeline |
| Backup and restore per tenant | Hard, needs filtered export | Straightforward | Straightforward |
| Noisy neighbours | Shared load, needs care | Shared server, separate data | None |

There is no universally right column. A product with many small tenants and simple compliance needs is usually well served by shared tables. A product selling to a smaller number of companies who ask "can you restore just our data from last Tuesday?" may justify a database per tenant.

<aside data-callout="tip">

**Tip:** You can mix strategies. Start with shared tables for everyone, and keep the tenant-resolution layer clean enough that moving one large customer to a dedicated database later is a configuration change, not a rewrite.

</aside>

## Identifying the tenant

Before you can isolate anything, each request has to resolve to exactly one tenant. Common approaches:

- **Subdomain**: `acme.example.com`. Clear for users and easy to resolve in middleware.
- **Custom domain**: `portal.acme.com`. Customers like it, but you need domain verification and automated TLS certificates.
- **Path prefix**: `example.com/acme/...`. Simple to deploy, though it complicates route definitions.
- **Header or token claim**: common for APIs and mobile apps, where the token itself identifies the tenant.

Whichever you choose, resolve the tenant once, early, in middleware, and store it in a single place the rest of the application reads from. A small scoped service works well, because scoped bindings are reset between requests and between queued jobs:

```php
final class CurrentTenant
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }
}

// AppServiceProvider::register()
$this->app->scoped(CurrentTenant::class);
```

## Enforcing isolation in shared tables

With shared tables, the rule "every query filters by tenant" must not depend on developers remembering it. A trait with a global scope and a `creating` hook makes the safe path the default:

```php
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $query): void {
            $tenantId = app(CurrentTenant::class)->id();

            // Fail closed: no tenant means no rows, never all rows.
            $tenantId === null
                ? $query->whereRaw('1 = 0')
                : $query->where($query->qualifyColumn('tenant_id'), $tenantId);
        });

        static::creating(function (Model $model): void {
            $model->tenant_id ??= app(CurrentTenant::class)->id();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
```

Add `use BelongsToTenant;` to every tenant-owned model. Admin tools that genuinely need cross-tenant access call `withoutGlobalScope('tenant')` explicitly, which makes those places easy to find in review. Remember that global scopes only apply to Eloquent; raw `DB::table()` queries bypass them, so keep those rare and review them carefully. A composite index that starts with `tenant_id` on large tables keeps the extra filter cheap.

## Context outside the request

### Queues

A queued job runs in a worker process that never saw the original request. Pass the tenant explicitly and restore it at the start of `handle()`:

```php
class GenerateInvoicePdf implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $tenantId, public int $invoiceId) {}

    public function handle(CurrentTenant $current): void
    {
        $current->set(Tenant::findOrFail($this->tenantId));

        $invoice = Invoice::findOrFail($this->invoiceId);
        // Build and store the PDF...
    }
}
```

The same applies to scheduled commands that loop over tenants: set the context for each tenant, do the work, move on.

### Caches and file storage

Cache keys need the tenant in them, for example `tenant:{$id}:dashboard-stats`; otherwise the first tenant to warm the cache serves its numbers to everyone. Files follow the same rule: store under a prefix such as `tenants/{$id}/invoices/`, and generate download URLs only after checking the file belongs to the current tenant.

## Testing for leaks

Isolation bugs rarely show up in normal manual testing, because testers usually use one account at a time. Write tests that deliberately create two tenants and assert that one cannot see the other:

```php
it('does not leak invoices between tenants', function () {
    [$tenantA, $tenantB] = Tenant::factory()->count(2)->create();

    app(CurrentTenant::class)->set($tenantA);
    $invoice = Invoice::factory()->create();

    app(CurrentTenant::class)->set($tenantB);

    expect(Invoice::count())->toBe(0)
        ->and(Invoice::find($invoice->id))->toBeNull();
});
```

Add HTTP-level tests too: log in as a user of tenant B and request tenant A's resource URLs, expecting a 404 or 403.

## Build it yourself or use a package?

Mature community packages exist, such as `stancl/tenancy` and `spatie/laravel-multitenancy`, and they cover tenant identification, database switching and queue awareness in different ways. Read their documentation and compare how each fits your chosen strategy. For shared tables, a small in-house trait like the one above is often enough; for database-per-tenant, a package can save real effort. Either way, the design decision comes first.

Products such as [Mohaaseb](/en/portfolio/mohaaseb), a multi-tenant cloud ERP, and [removed-project](/en/portfolio/removed-project), a multi-tenant e-commerce SaaS, show how central this choice is once tenants depend on the platform daily. Tenancy also interacts with plans and limits, which we cover in [subscription billing for SaaS](/en/blog/subscription-billing-for-saas).

## Where to start

Pick the strategy that matches your customers and compliance needs today, resolve the tenant in one place, enforce isolation by default, and write the leak tests before the second customer signs up. If you want a second opinion on your architecture, our [web development](/en/services/web-development) team is happy to talk it through.
