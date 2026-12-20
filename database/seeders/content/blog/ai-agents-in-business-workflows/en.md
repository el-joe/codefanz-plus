"Agent" has become the word attached to almost every AI proposal, and it often arrives before anyone has said which work it should do. The result is a project that starts with a framework and a demo, and only later discovers that the workflow it was meant to improve needs approvals, audit records and data access rules nobody designed.

This article explains what an agent actually is in engineering terms, where agents fit business workflows well and where they do not, and how we design the tools, permissions, approval points and logs that make one safe to run. It assumes you have already scoped the feature; if not, start with [scoping AI features](/en/blog/scoping-ai-features).

## What an agent actually is

Strip away the marketing and an agent is a loop:

1. You send a model a goal, some context and a list of tools it may call.
2. The model either answers or asks to call a tool with specific arguments.
3. Your code runs the tool, if it decides to, and sends the result back.
4. Repeat until the model answers, a step limit is reached, or your code stops it.

The model never touches your database, inbox or payment provider. It only produces a request such as "call `lookup_order` with `order_id: 4471`". Your application decides whether that request runs, with which permissions, and what is returned. That is the most useful fact about agents: every safety property you need lives in ordinary code you control.

It also means an agent is not a different kind of system from a single model call. It is several calls in a row, where each step can be wrong and each wrong step can feed the next one. More steps means more capability and more places to fail.

## Good fits and poor fits

Agents earn their complexity when the path through a task varies from case to case and each step is cheap to check or undo.

**Good fits:**

- **Triage:** read an incoming ticket or email, look up the customer and recent orders, then assign a category, priority and team.
- **Extracting data from documents:** read an invoice or contract, pull the fields, check them against your records, and flag mismatches.
- **Drafting:** gather the facts a reply needs (order status, policy text, previous messages) and write a draft for a person to send.
- **Research:** search internal documents or a product catalogue, compare options and produce a summary with sources.

**Poor fits, at least without review:**

- Refunds, payouts, transfers, price changes or anything else that moves money.
- Deleting records, cancelling contracts or closing accounts.
- Sending messages to customers or partners in your company's name.
- Any action that is irreversible, legally significant or hard to detect when wrong.

The line is not "simple versus complex". It is "cheap to be wrong versus expensive to be wrong". An agent that drafts a refund recommendation for a person to approve is a good fit. An agent that issues the refund is not.

## Start from the workflow, not from "an agent"

The projects that go well start with a workflow diagram, not a framework. Write down the current process step by step, who does each step, which system it touches and how long it takes. Then mark the steps where judgement on unstructured input is the slow part. Those are the candidates.

Often the answer is not an agent at all. If the path is always the same (read document, extract five fields, save), a single model call inside a normal queued job is simpler, cheaper and easier to test. Reach for a loop only when the model genuinely needs to decide what to look up next.

## Design narrow tools with least privilege

Tools are where an agent's power and risk live, so design them as carefully as a public API.

- **One job per tool.** `lookup_order_status(order_id)` is better than `run_sql(query)`. A narrow tool limits what a confused or manipulated model can do.
- **Scope by the user, not the agent.** Each tool runs with the permissions of the person or tenant the run belongs to. If the user cannot see another branch's orders, neither can the agent acting for them.
- **Read and write are separate tools.** Most agents should be read-only plus "create a draft". Real writes go through an approval step.
- **Validate arguments like user input.** The model's arguments are untrusted. Check types, ranges and ownership before running anything.
- **Return only what is needed.** Tool results go back into the model's context. Do not return a full customer record when the task needs a delivery status.

In Laravel we keep tools as small classes behind one interface, so the runner can check permissions and log in one place. The interface below is our own, not a library's:

```php
interface AgentTool
{
    public function name(): string;

    /** Whether this tool changes data and therefore needs approval. */
    public function writes(): bool;

    public function run(array $arguments, User $actingFor): array;
}

final class LookupOrderStatus implements AgentTool
{
    public function name(): string
    {
        return 'lookup_order_status';
    }

    public function writes(): bool
    {
        return false;
    }

    public function run(array $arguments, User $actingFor): array
    {
        $order = Order::query()
            ->whereBelongsTo($actingFor->company)
            ->findOrFail((int) ($arguments['order_id'] ?? 0));

        return ['status' => $order->status->value, 'updated_at' => $order->updated_at->toIso8601String()];
    }
}
```

<aside data-callout="warning">

**Warning:** Anything the agent reads (an email, a PDF, a web page) can contain instructions aimed at the model. Treat tool results as data. The defence is narrow tools and approval on writes, not a cleverer prompt.

</aside>

## Put approval points where mistakes become expensive

When a tool `writes()`, the runner should not execute it. It should store a proposed action with its arguments and the model's reasoning, and stop until a person approves or rejects it. The run then resumes with the outcome as the tool result.

Where those checkpoints go, how the reviewer screen looks and how to avoid reviewer fatigue are covered in [human-in-the-loop AI workflows](/en/blog/human-in-the-loop-ai-workflows). For agents, two extra rules matter:

- **Approve the action, not the conversation.** Show the reviewer exactly what will happen ("Refund 350 EGP to order 4471"), not a transcript they must interpret.
- **Re-check at execution time.** Between proposal and approval, the order may have changed. Validate the action again when it runs.

## Log every step

An agent run without a step log cannot be debugged, audited or improved. For each run, record:

- the goal, the user or tenant, the model and the prompt version;
- every model turn, every tool call with its arguments and result, and how long each took;
- token usage per step;
- any approvals, rejections and who made them;
- how the run ended: answered, stopped at the step limit, failed or cancelled.

Store this in your own tables, not only in a vendor dashboard, and redact personal data you do not need. Set hard limits too: a maximum number of steps, a maximum total of tokens per run and a timeout. Loops that keep calling the same tool are a common failure, and limits turn them into a logged error rather than a surprising bill.

<aside data-callout="tip">

**Tip:** Give each run an ID and show it in any draft or proposed action the agent creates. When a reviewer says "this one is wrong", you can open the full trace in seconds.

</aside>

## Evaluate before rollout

An agent that worked in ten demos has been tested on ten cases. Before real users depend on it, build an evaluation set from real past cases and grade both the final outcome and the path: did it call the right tools, with the right arguments, in a reasonable number of steps? How to build and run that set is covered in [evaluating LLM output](/en/blog/evaluating-llm-output).

Then roll out in stages: shadow mode first (the agent proposes, people work as usual, you compare), then a pilot group with approvals on, and only then wider use. Relax review only where the logs show it is safe.

## Where to start

- Draw the current workflow and mark the one step where judgement on messy input is slow.
- Check whether a single model call in a queued job solves it before building a loop.
- Define three to five narrow tools, read-only first, scoped to the acting user.
- Route every write through an approval step that re-validates at execution.
- Log every step under a run ID, with step, token and time limits.
- Run a real-case evaluation and a shadow period before the pilot.

If you want help choosing the first workflow or reviewing an agent design, our [AI integration team](/en/services/ai-integration) is happy to look at it with you.
