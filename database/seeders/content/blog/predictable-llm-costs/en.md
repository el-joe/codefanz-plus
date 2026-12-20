The first month of an LLM feature in production rarely matches the estimate. Sometimes it is cheaper than feared. More often one tenant, one long document type or one retry loop quietly multiplies the bill, and nobody notices until the invoice arrives. The problem is rarely the price per token. It is that nothing in the system knows what a request will cost before it runs, or stops it when it should not.

This article covers what drives LLM cost, the design choices that lower it, and the controls we put in place so cost stays predictable per user and per tenant: budgets, reservations before each run, and alerts. We do not quote prices here. They differ between providers, change often, and belong in your provider's pricing page, read at the time you decide.

## What actually drives cost

Almost every provider bills by tokens, with input and output tokens priced separately and output usually costing more per token. So the cost of a request is roughly:

- **Input tokens:** system prompt, instructions, examples, retrieved documents, chat history and the user's message.
- **Output tokens:** everything the model writes, including any reasoning tokens the provider bills for.
- **Number of calls:** retries, multi-step agents, a second "check the answer" call, and any fallback to another model.

In practice the surprises come from input, not output. Chat features resend the whole conversation on every turn, so cost per message grows as the conversation grows. Retrieval features that pass ten long chunks "to be safe" pay for those chunks on every question. Retries after timeouts pay for the full input again. And agents multiply all of this by the number of steps.

So the first step is measurement. Store the usage the provider returns with every response, together with the feature, model, tenant and user. Our article on [adding LLM features to Laravel safely](/en/blog/adding-llm-features-to-laravel-safely) shows where that fits in a service class. Without that data, every optimisation below is a guess.

## Choose the smallest model that passes your evaluation

Many teams send every task to the largest model they have access to. Classification, extraction, language detection, short summaries and routing usually work well on smaller, cheaper and faster models. Keep the large model for tasks that need it, such as long reasoning or nuanced writing.

The way to decide is not a benchmark table. Run your own evaluation set, described in [evaluating LLM output](/en/blog/evaluating-llm-output), against two or three models and pick the cheapest that meets the bar. Keep the model name in configuration per feature, so changing it is a config change plus an evaluation run, not a code change.

## Make the input smaller and reusable

### Trim context

- Cap chat history: keep the last few turns plus a short running summary instead of the whole thread.
- Retrieve fewer, better chunks. If your evaluation shows three chunks perform as well as ten, send three.
- Remove boilerplate from documents before sending them: navigation, footers, repeated legal text.

### Use prompt caching

Several providers offer prompt caching: when the beginning of a request is identical to a recent one, that prefix is billed at a reduced rate and often processed faster. To benefit, put the stable parts first (system prompt, instructions, examples, a shared document) and the variable parts last (the user's question). The details, such as minimum length, how long the cache lives and whether you must mark the cached section explicitly, differ by provider, so check the documentation for yours.

### Batch work that is not urgent

Nightly summaries, bulk product descriptions, re-tagging an archive and evaluation runs do not need an answer in seconds. Some providers offer a batch API that processes requests asynchronously at a lower price. Even without one, running such work in a queued job at a controlled rate keeps it from competing with interactive traffic for your rate limits.

## Limit the output

Always set a maximum output length on every call. It protects you from a model that rambles or repeats itself, and it gives each request a known worst case. Ask for structured output (JSON with defined fields) where possible; it is shorter than prose and easier to validate.

Set limits on retries as well. One retry on a timeout is reasonable. Three retries with exponential backoff on every error, inside a job that itself retries three times, can turn one failed request into many paid ones.

## Cache answers you have already paid for

If many users ask the same question about the same content, you do not need to pay for the answer every time. Cache by a hash of everything that affects the result: model, prompt version, normalised input and the IDs and versions of retrieved documents.

```php
$key = 'llm:faq:'.hash('sha256', implode('|', [
    $model, $promptVersion, $normalisedQuestion, $sourceVersions,
]));

$answer = Cache::remember($key, now()->addDay(), fn () => $assistant->answer($question));
```

Do not cache anything personal or tenant-specific under a shared key, and include the content version so an updated help article does not keep serving old answers.

## Budgets per user and per tenant

Rate limits (requests per minute) stop abuse. Budgets (money per month) stop cost surprises. You need both.

Store budgets in your smallest currency unit, or in a unit of your own such as micro-dollars, as integers. Give each tenant a monthly budget based on their plan, and optionally a lower per-user limit inside it. Decide what happens when a budget is exhausted: block the feature, fall back to a smaller model, or allow overage that is billed. That is a product decision, not just a technical one; make it before launch.

### Reserve the maximum, then refund the difference

The reliable way to enforce a budget is to reserve the worst-case cost before the call and settle afterwards. The worst case is known: estimated input tokens plus the maximum output you set, priced at your configured rate for that model.

```php
public function run(Tenant $tenant, int $maxCost, Closure $call): mixed
{
    $reserved = DB::transaction(function () use ($tenant, $maxCost) {
        $budget = LlmBudget::whereBelongsTo($tenant)->lockForUpdate()->firstOrFail();

        if ($budget->remaining < $maxCost) {
            return false;
        }

        $budget->decrement('remaining', $maxCost);

        return true;
    });

    if (! $reserved) {
        throw new BudgetExceeded($tenant);
    }

    try {
        $result = $call();
    } catch (Throwable $e) {
        LlmBudget::whereBelongsTo($tenant)->increment('remaining', $maxCost);

        throw $e;
    }

    $refund = max(0, $maxCost - $result->actualCost);
    LlmBudget::whereBelongsTo($tenant)->increment('remaining', $refund);

    return $result;
}
```

`LlmBudget`, `BudgetExceeded` and `actualCost` are illustrative names. The point is the shape: the row lock prevents two parallel requests from both spending the last of the budget, the reservation makes the worst case impossible to exceed, and the refund keeps the accounting accurate. Compute `actualCost` from the usage the provider returns, not from your estimate. If a request fails, decide whether to refund everything or charge the input that was billed; check how your provider bills failed requests.

<aside data-callout="tip">

**Tip:** Keep a ledger row for every reservation and settlement instead of only updating a balance. When a tenant asks why their AI credits ran out, you can show them exactly which features used what.

</aside>

## Monitoring and alerts

Usage data is only useful if someone looks at it. Build a simple dashboard with cost per day, per feature, per model and per tenant, plus the average and the highest cost per request. Then alert on change, not only on totals:

- daily spend above a set multiple of the trailing average;
- a single tenant or user consuming an unusual share of the day;
- a rise in average input tokens per request, which often means a prompt or retrieval change sent more context;
- a rise in retries or failed calls.

Also set the spending limits and notifications your provider's console offers, as a last line of defence that does not depend on your own code being correct.

<aside data-callout="warning">

**Warning:** A provider-level spending limit can stop every feature for every customer at once. Treat it as a backstop set above your own budgets, not as your main control.

</aside>

## Where to start

- Log usage, model, feature and tenant for every call before optimising anything.
- Set a maximum output length and a retry limit on every call.
- Evaluate a smaller model for each feature and keep the model in configuration.
- Order prompts so stable content comes first, and check your provider's caching rules.
- Move non-urgent work to queued or batch processing.
- Add tenant budgets with reservation and refund, and alerts on unusual spend.

If you are planning an LLM feature for a SaaS product and want the cost model designed in from the start, our [AI integration team](/en/services/ai-integration) can help.
