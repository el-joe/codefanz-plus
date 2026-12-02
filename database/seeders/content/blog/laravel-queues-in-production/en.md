Laravel queues look simple on a laptop: dispatch a job, run `php artisan queue:work`, watch it finish. Running Laravel queues in production is a different job. Workers die, deploys ship new code to old processes, a slow API call keeps a job alive longer than you expected, and suddenly an invoice goes out twice or an order sits unprocessed overnight.

This guide walks through the decisions that make queues boring in production: picking a driver, supervising workers, tuning the worker flags, getting timeouts right, writing idempotent jobs, and knowing what to do when something fails.

## Choose a queue driver

Laravel ships with several drivers. For most of the platforms we build, the choice comes down to two:

| Driver | Good fit | Watch out for |
| --- | --- | --- |
| `database` | Low to moderate volume, small teams, one less service to run | Polling load on your main database as volume grows |
| `redis` | Higher throughput, many queues, needs Horizon | Redis becomes critical infrastructure: persistence and memory matter |

The `database` driver is a perfectly reasonable starting point; new Laravel applications already include the `jobs`, `job_batches` and `failed_jobs` migrations. Move to Redis when queue traffic starts to compete with your application queries, or when you want the dashboard and auto-balancing that [Laravel Horizon](https://laravel.com/docs/horizon) provides. Horizon is optional and Redis-only, so don't plan around it if you stay on the database driver.

Whichever you choose, use separate named queues (`high`, `default`, `emails`) so a flood of low-priority work cannot starve the jobs your customers are waiting on.

## Keep workers alive with a supervisor

`queue:work` is a long-running process. Something has to start it on boot, restart it when it exits, and run several copies. The Laravel docs use Supervisor; systemd works just as well if your team already manages services with it.

```ini
[program:laravel-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/app/artisan queue:work redis --queue=high,default --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=4
redirect_stderr=true
stdout_logfile=/var/www/app/storage/logs/worker.log
stopwaitsecs=3600
```

Two settings deserve attention. `numprocs` is how many workers run in parallel. `stopwaitsecs` should be longer than your longest job, otherwise Supervisor kills a worker mid-job when you stop it.

### Worker flags that matter

- `--queue=high,default` processes queues in priority order.
- `--tries=3` is the default number of attempts; a job's own `$tries` property overrides it.
- `--backoff=10` waits before retrying a failed job. Jobs can define their own schedule.
- `--max-time=3600` makes the worker exit after an hour so the supervisor starts a fresh one. This keeps memory leaks in check.
- `--sleep=3` controls how long an idle worker waits before polling again.
- `--timeout=60` is the maximum seconds a single job may run before the worker is killed.

## Get retry_after and timeout right

This is the most common source of duplicate jobs. Each connection in `config/queue.php` has a `retry_after` value: how many seconds the queue waits before assuming a reserved job was lost and handing it to another worker. A job's `$timeout` (or `--timeout`) is how long the worker lets it run before killing it.

If a job is allowed to run longer than `retry_after`, a second worker can pick up the same job while the first is still working on it. The rule from the documentation is simple: **`retry_after` must always be larger than your longest timeout**, with a few seconds of margin.

<aside data-callout="warning">

**Warning:** Amazon SQS does not use `retry_after`; it relies on the queue's visibility timeout, which you configure in AWS. Keep the same relationship there.

</aside>

## Restart workers on every deploy

Workers load your application once and keep it in memory. After a deploy they keep running the old code until they restart. Add this to your deploy script after migrations:

```bash
php artisan queue:restart
```

It tells each worker to finish its current job and exit gracefully; the supervisor then starts new workers on the new code. The restart signal is stored in the cache, so make sure your cache driver is shared and persistent across deploys.

## Write idempotent jobs

Every job will eventually run more than once: a timeout, a retry after a network error, a worker killed during a deploy. Design for it.

- **Check a natural key before acting.** If the order already has an `invoice_sent_at`, return early.
- **Use `ShouldBeUnique`** to prevent a second copy of a job from being queued while one is pending, with `uniqueId()` returning something like the order ID.
- **Use the `WithoutOverlapping` middleware** to stop two copies of a job for the same resource from running at the same time.
- **Use database constraints.** A unique index on `payments.provider_reference` is the last line of defence against double processing.

Here is a job that brings these ideas together:

```php
<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\InvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendOrderInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public Order $order) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->order->id))->releaseAfter(30)];
    }

    public function handle(InvoiceService $invoices): void
    {
        if ($this->order->invoice_sent_at !== null) {
            return;
        }

        $invoices->sendFor($this->order);
        $this->order->update(['invoice_sent_at' => now()]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Invoice failed', ['order' => $this->order->id, 'error' => $exception?->getMessage()]);
    }
}
```

`backoff()` returns an escalating schedule, so the first retry happens after 10 seconds and later ones wait longer. With a 60-second timeout, a `retry_after` of 90 leaves a safe margin.

## Handle failures deliberately

When a job exhausts its attempts, Laravel calls its `failed()` method and writes a row to the `failed_jobs` table with the payload and exception. Use `failed()` to notify someone or mark the record, not to retry silently.

```bash
php artisan queue:failed
php artisan queue:retry all
php artisan queue:retry 5b1e7c3a-1f2d-4c1b-9a8e-2d6f0c9b7e11
php artisan queue:prune-failed --hours=168
```

Retry only after you've fixed the cause; retrying a job that fails for a code bug just refills the table. Schedule `queue:prune-failed` so the table doesn't grow forever.

## Monitor what you can't see

A queue that silently stops is worse than one that fails loudly. At minimum:

- Alert on failed jobs, either from the `failed()` method or by watching the `failed_jobs` count.
- Watch queue size. If the `default` queue keeps growing, you need more workers or faster jobs.
- Log job start and finish for business-critical work so you can answer "did this order get processed?".

If you run Redis, Horizon gives you throughput, wait times and failed jobs in one dashboard, plus worker configuration in code. On the database driver, a simple scheduled command that counts pending and failed jobs and alerts above a threshold goes a long way.

## Batches for grouped work

When you need to know that a group of jobs finished, for example importing a large spreadsheet in chunks, use [job batching](https://laravel.com/docs/queues#job-batching). Jobs use the `Batchable` trait, and you dispatch them with `Bus::batch([...])` along with `then`, `catch` and `finally` callbacks. Batch state lives in the `job_batches` table, so progress bars and "import finished" notifications become straightforward.

## Where to start

If your workers run today, check three things this week: that `retry_after` is larger than your longest timeout, that `queue:restart` runs on every deploy, and that your most important job can safely run twice. Queues are part of the infrastructure behind our [web development](/en/services/web-development) and [cloud and DevOps](/en/services/cloud-devops) work; for the API side of the same systems, see our [Laravel API design checklist](/en/blog/laravel-api-design-checklist). If you want a second pair of eyes on your setup, [get in touch](/en/contact).
