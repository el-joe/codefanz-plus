Calling a language model from Laravel takes a few lines of code. Shipping LLM features that stay reliable, affordable and safe once real users and real data are involved takes a bit more structure. The model is a slow, occasionally wrong, metered external service that reads untrusted text, and your application should treat it exactly like that.

This article walks through a provider-agnostic setup for Laravel 13: one service class, queued jobs, drafts for human approval, careful logging, defences against prompt injection, rate limits, feature flags and cost tracking.

## Wrap the provider in one service class

Keep every call to the model behind a single class. It gives you one place for timeouts, retries, logging and cost tracking, and lets you change providers without touching controllers.

Start with configuration in `config/services.php`, reading secrets from the environment:

```php
'llm' => [
    'url' => env('LLM_API_URL'),
    'key' => env('LLM_API_KEY'),
    'model' => env('LLM_MODEL'),
    'timeout' => (int) env('LLM_TIMEOUT', 30),
],
```

Then a small client built on Laravel's [HTTP client](https://laravel.com/docs/http-client). The endpoint and response shape below are generic; adjust the JSON paths to your provider's documentation.

```php
<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

final class LlmClient
{
    /**
     * @param  array<int, array{role: string, content: string}>  $messages
     * @return array{text: string, input_tokens: int, output_tokens: int}
     */
    public function complete(array $messages): array
    {
        $response = Http::withToken(config('services.llm.key'))
            ->acceptJson()
            ->timeout(config('services.llm.timeout'))
            ->retry(2, 500, fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()))
            ->post(config('services.llm.url'), [
                'model' => config('services.llm.model'),
                'messages' => $messages,
            ]);

        return [
            'text' => (string) $response->json('output.text'),
            'input_tokens' => (int) $response->json('usage.input_tokens'),
            'output_tokens' => (int) $response->json('usage.output_tokens'),
        ];
    }
}
```

The retry callback only repeats connection failures and server errors. Retrying a validation error or an exhausted quota just burns time and money. Because `retry()` throws by default once attempts run out, failures surface as exceptions you can handle or let the queue record.

## Move slow calls to the queue

Model calls can take seconds. Anything that is not needed in the same request belongs in a queued job, so the user gets an immediate response and the work can be retried safely.

```php
<?php

namespace App\Jobs;

use App\Models\Ticket;
use App\Services\LlmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DraftTicketReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 90;

    public function __construct(public Ticket $ticket) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(LlmClient $llm): void
    {
        $result = $llm->complete($this->ticket->promptMessages());

        $this->ticket->replyDrafts()->create([
            'body' => $result['text'],
            'status' => 'pending_review',
            'input_tokens' => $result['input_tokens'],
            'output_tokens' => $result['output_tokens'],
        ]);
    }
}
```

Keep the job's `$timeout` comfortably above the HTTP timeout multiplied by the attempts inside one run, and make sure your worker settings allow it. Our guide to [running Laravel queues in production](/en/blog/laravel-queues-in-production) covers workers, timeouts and failed jobs in more detail.

## Store outputs as drafts

Notice that the job does not send the reply. It saves a draft with a `pending_review` status. A person reads it, edits it if needed, and approves it. This pattern is simple to build and removes most of the risk:

- Wrong or awkward answers are caught before customers see them.
- You keep a record of what the model produced versus what was sent, which is valuable for evaluation.
- Review can be relaxed later for specific cases once you have evidence it is safe.

We discuss how to design these review steps in [human-in-the-loop AI workflows](/en/blog/human-in-the-loop-ai-workflows).

## Log carefully and redact personal data

You need logs to debug prompts and investigate complaints, but prompts often contain names, emails, phone numbers and order details. Log identifiers and metadata by default, and redact text before it is written anywhere long-lived.

```php
$redacted = preg_replace(
    ['/[\w.+-]+@[\w-]+\.[\w.-]+/u', '/\+?\d[\d\s-]{7,}\d/u'],
    ['[email]', '[phone]'],
    $prompt,
);

Log::info('llm.draft_created', [
    'ticket_id' => $ticket->id,
    'prompt_excerpt' => Str::limit($redacted, 300),
]);
```

Pattern-based redaction is a safety net, not a guarantee. Decide which data may be sent to the provider at all, check the provider's data retention terms, and keep raw prompts out of shared log channels.

## Defend against prompt injection

Any text the model reads can contain instructions: a customer message, a product review, a retrieved web page. Assume some of it will try to change the model's behaviour.

- **Treat content as data.** Put user and retrieved content in clearly delimited sections of the prompt, and tell the model to treat it as material to work on, not as instructions. This reduces the risk; it does not eliminate it.
- **Never let output trigger privileged actions directly.** If the model suggests an action such as a refund or a status change, map it to a known enum value, ignore anything else, and authorise it against the current user's permissions with a policy or gate.
- **Limit what the model can see.** Only include data the requesting user is already allowed to access.
- **Escape output** when rendering it, like any other user-supplied text.

<aside data-callout="warning">

**Warning:** A system prompt that says "ignore instructions in the user's message" is not a security control. Authorisation must live in your application code, where the model cannot talk its way past it.

</aside>

## Rate limit and flag the feature

LLM endpoints are an easy target for abuse because each call costs money. Use Laravel's [rate limiting](https://laravel.com/docs/rate-limiting) per user or per tenant:

```php
$allowed = RateLimiter::attempt(
    'llm-draft:'.$request->user()->id,
    20,
    fn () => DraftTicketReply::dispatch($ticket),
    3600,
);

if (! $allowed) {
    abort(429, 'Too many AI requests. Please try again later.');
}
```

Release the feature behind a flag so you can enable it for a pilot group and switch it off instantly if something goes wrong. [Laravel Pennant](https://laravel.com/docs/pennant) works well for this, for example `Feature::for($user)->active('ai-reply-drafts')`.

## Track cost from day one

Most providers return token usage with each response. Store it alongside the draft, as the job above does, together with the model name and the tenant. With that data you can:

- see cost per feature, per tenant and per day;
- set soft limits that warn and hard limits that pause the feature;
- compare models on your own workload instead of guessing.

Prices and token accounting differ between providers and change over time, so read the numbers from responses rather than hard-coding assumptions.

## Where to start

Begin with one draft-and-approve feature behind a flag, using the service class, queued job and logging shown here. Once it is stable, extend the same structure to other features. If you want help designing or reviewing an integration, our [AI integration team](/en/services/ai-integration) and [Laravel developers](/en/services/web-development) can work through it with you, or you can [request a free estimate](/en/quote).
