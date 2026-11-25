Most AI features that fail in production do not fail because the model is weak. They fail because nobody decided which outputs a person must see before they reach a customer, a ledger or a public page. A human-in-the-loop workflow makes that decision explicit: the model drafts, a person with the right authority reviews, and the system records who approved what and why.

This guide covers where review is non-negotiable, the patterns that keep it practical, what a good reviewer screen looks like, and how to stop the process from turning into a rubber stamp. If you are still deciding whether an AI feature is worth building at all, start with [how to scope an AI feature before writing code](/en/blog/scoping-ai-features) and come back here once you know what the model will produce.

## Where a human must stay in the loop

Not every output needs a reviewer. Tagging internal support tickets or suggesting a search query can run unattended, because a wrong answer is cheap and easy to correct. The line moves once an output becomes hard to reverse or is seen by someone outside the team. Keep a person in the loop for:

- **Publishing.** Product descriptions, blog posts, translated pages and anything indexed by search engines. Once it is public, it has been read.
- **Money.** Refund decisions, price changes, invoice adjustments, credit limits. A model should propose; a person should commit.
- **Customer-facing messages.** Replies to complaints, account notices and anything sent in the company's name, in Arabic or English.
- **Legal and compliance text.** Contract clauses, policy wording, HR letters. The model can summarise and draft, but accountability stays with a named person.

A useful test: if this output were wrong, who would have to apologise, and to whom? If the answer is "a manager, to a customer", it needs review.

## Review patterns that scale

### Draft, review, approve

The default pattern. The model writes a draft, it enters a review queue, and only an approved item moves on. It is simple to reason about and easy to audit. Its weakness is volume: if every item waits for a person, the queue becomes the bottleneck.

### Confidence-based routing

Route items by risk rather than treating them all the same. Signals can come from the task itself (an amount above a threshold, a message to a VIP account, a mention of a lawyer) or from automated checks on the output (missing required fields, failed validation, low retrieval scores). Low-risk items can be approved automatically; anything flagged goes to a person. Be careful with a model's own stated confidence: it is a weak signal on its own and should never be the only gate.

### Sampling audits

For items that are auto-approved, a reviewer still checks a random sample every week. Sampling catches slow drift, such as a model that has started using the wrong tone in Arabic replies, before it becomes a pattern customers notice.

## Statuses and permissions

A review workflow is a small state machine. Model it as one instead of scattering booleans across tables.

| Status | Meaning | Who moves it forward |
|---|---|---|
| `draft` | Generated, not yet submitted | System or author |
| `in_review` | Waiting for a reviewer | Reviewer |
| `approved` | Accepted, safe to publish or execute | Final state |
| `rejected` | Declined with a reason; may be regenerated | Author |

In Laravel, a backed enum keeps the allowed transitions in one place:

```php
enum DraftStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::InReview],
            self::InReview => [self::Approved, self::Rejected],
            self::Rejected => [self::Draft],
            self::Approved => [],
        }, true);
    }
}
```

### Never let the AI approve itself

The most important rule is that generation and approval use separate permissions. The queued job that calls the model should be able to create drafts and nothing else. Approval belongs to a human user and is checked by a gate or policy:

```php
Gate::define('approve-ai-draft', function (User $user, AiDraft $draft): bool {
    return $user->is_reviewer
        && $draft->status === DraftStatus::InReview
        && $draft->requested_by !== $user->id;
});
```

The last condition is optional, but for money and legal text it is worth requiring a second person: whoever asked for the draft should not be the one who approves it. Equally, never expose an "approve" tool to the model in an agent setup. If the model can call it, it will eventually call it.

## Designing the reviewer screen

Reviewers are the slowest and most expensive part of the system, so the interface deserves real design effort.

- **Show the sources.** If the draft is based on an order, a policy document or retrieved passages, show them beside the draft. A reviewer cannot judge a claim without seeing where it came from.
- **Diff against the original.** For rewrites, translations and edits, highlight what changed rather than asking the reviewer to reread everything.
- **One-click actions.** Accept, edit-then-accept and reject should each be a single action, with keyboard shortcuts for heavy users.
- **Ask for a reason on rejection.** A short list of reasons (wrong facts, wrong tone, missing information, policy issue) plus an optional note. These reasons are the most valuable data the workflow produces.
- **Respect direction.** Arabic drafts must render right-to-left, with mixed English terms and numbers displayed correctly, or reviewers will miss errors.

<aside data-callout="tip">

**Tip:** Store the reviewer's edited version separately from the model's draft. The difference between the two tells you exactly what the model keeps getting wrong.

</aside>

## Audit trail and versioning

For every item, keep an append-only history: the input, the prompt version, the model identifier, the raw output, each edit, each status change, who made it and when. Never overwrite the original draft. When a customer asks why they received a particular message, or an auditor asks who approved a refund, the answer should be one query away. Laravel's model events or a dedicated `draft_events` table both work; what matters is that rows are added, never updated.

## Close the feedback loop

Rejections and edits are free evaluation data. Group them by reason each week, and turn recurring failures into test cases that run whenever you change a prompt or a model. Our guide to [evaluating LLM output](/en/blog/evaluating-llm-output) explains how to build that test set and run it as a regression suite. Over time, categories with a consistently clean record can move from full review to sampling, and categories that keep failing can be pulled back.

## Avoiding reviewer fatigue

A reviewer who approves hundreds of near-identical items will eventually stop reading. Signs of fatigue include approval times dropping to a few seconds and rejection rates falling to almost nothing. To counter it:

- Route only items that genuinely need judgement; automate the rest with checks and sampling.
- Cap queue sessions and rotate reviewers across task types.
- Occasionally insert known-bad items and see whether they are caught. Treat misses as a process signal, not a disciplinary one.
- Batch similar items so reviewers build context instead of switching constantly.

## Where to start

Pick one AI output that is customer-facing or touches money, put it behind a draft, review and approve flow with separate permissions, and log every decision. Expand automation only where the review history shows it is safe. If you want help designing this for your product, our [AI integration](/en/services/ai-integration) team can [talk it through with you](/en/contact).
