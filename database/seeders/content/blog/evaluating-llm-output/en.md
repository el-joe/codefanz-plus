Every team that ships an AI feature goes through the same moment: someone tries a few prompts, reads the answers, and says "it looks good". That is a demo, not an evaluation. To verify LLM outputs, you check each answer in layers: first its structure, then its facts against your own data, then its quality against a written rubric, with a person reviewing what is risky. Evaluating LLM output means running those checks over the same fixed set of realistic inputs, against criteria you wrote down in advance, and doing it again every time something changes.

This article walks through building a test set that reflects your real traffic, including Arabic, English and mixed text, deciding what "correct" means, automating the checks you can, and keeping humans on the parts you cannot. It assumes you already know what the feature should do; if not, start with [how to scope an AI feature before writing code](/en/blog/scoping-ai-features).

## Why "it looks good" is not evaluation

Spot-checking fails for predictable reasons. The person testing usually writes clean, well-formed inputs, while real users send typos, voice-note transcripts and half-finished sentences. They remember the impressive answers and forget the odd ones. And nobody reruns the same checks after a prompt tweak, so a fix for one problem quietly breaks another.

Language models are also non-deterministic and sensitive to small changes. A reworded instruction, a new model version or a different temperature can change behaviour in places you did not touch. Without a fixed test set, you have no way to tell whether a change made things better or worse.

## How to verify LLM outputs, layer by layer

The same checks work in two places: offline, on a test set before you ship, and at runtime, on each answer before a user or a downstream system relies on it. Order them from cheapest and most reliable to most expensive:

1. **Structure.** Is the output valid JSON, with the fields you expect, in the right language and within the length limit? Reject or retry anything that fails; never pass unparsed text to your code.
2. **Facts against your own data.** Every order number, price, date or product the model mentions should exist in your database or in the source documents you gave it. This is a lookup, not a judgement, and it catches most invented details.
3. **Grounding.** For answers built on retrieved content, check that each claim can be traced to a passage you supplied. An answer that cites nothing it was given is a warning sign.
4. **Quality against a rubric.** Tone, completeness and helpfulness need a written rubric, scored by a second model call or a person.
5. **Human review for high-stakes output.** Anything that sends money, changes a record or reaches a customer unedited should pass a person until the numbers show it is safe.

Log the input, the output and the result of each check. Failures in production become your next test cases. The rest of this article shows how to build that test set and automate the first layers.

## Build a test set from real inputs

The best test cases come from the inputs your feature actually receives, or will receive.

- **Collect real examples.** Pull support tickets, search queries, product descriptions or form submissions from your own system. Anonymise them first: remove names, phone numbers, emails, addresses and order details that identify a person.
- **Cover your languages honestly.** In the Arab world that means Modern Standard Arabic, dialects such as Egyptian or Gulf Arabic, English, and the mixed messages people actually write, like an Arabic sentence with an English product name or Arabic written in Latin letters.
- **Add edge cases deliberately.** Empty or very long inputs, inputs in an unexpected language, messages containing instructions aimed at the model, numbers in both Arabic-Indic and Western digits, and requests the feature should refuse.
- **Keep it small enough to read.** A few dozen well-chosen cases that you understand beat thousands you never look at. Grow the set as production reveals new failures.

Store cases as data, next to your code, so they are versioned with the prompts they test:

```json
[
    {
        "id": "refund-broken-item-ar",
        "input": "طلبت سماعة ووصلتني مكسورة، عايز أرجعها وأسترد فلوسي",
        "expect": {
            "language": "ar",
            "category": "refund",
            "must_mention": [],
            "max_length": 300
        }
    },
    {
        "id": "order-status-mixed",
        "input": "Hi, order 48213 لسه ما وصلش but tracking says delivered",
        "expect": {
            "language": "ar",
            "category": "delivery",
            "must_mention": ["48213"],
            "max_length": 300
        }
    }
]
```

## Define criteria before you look at output

Write the rubric first, so you judge outputs against a standard rather than against your mood. For each case or category, decide:

| Criterion | Example question | How to check |
|---|---|---|
| Format | Is the output valid JSON with the required keys? | Automated |
| Language | Does the reply match the customer's language? | Automated |
| Required facts | Does it keep the order number and amount? | Automated |
| Forbidden content | Does it promise refunds or quote prices it should not? | Automated |
| Accuracy | Is every claim supported by the source data? | Human or model-graded |
| Tone | Is it polite and appropriate for the brand? | Human or model-graded |

Prefer criteria with a clear yes or no. "Is the summary good?" is hard to grade consistently; "Does the summary state the customer's main request?" is not.

## Automate the checks you can

Structural checks are cheap, fast and fully reliable, so run them first. In a Laravel project you can express them as a Pest test that loads the case file and asserts on each result:

```php
use App\Ai\TicketSummarizer;

$cases = json_decode(file_get_contents(__DIR__.'/cases/tickets.json'), true, 512, JSON_THROW_ON_ERROR);

it('returns a well-formed summary', function (array $case) {
    $result = app(TicketSummarizer::class)->summarize($case['input']);

    expect($result)->toHaveKeys(['summary', 'category', 'language'])
        ->and($result['language'])->toBe($case['expect']['language'])
        ->and($result['category'])->toBe($case['expect']['category'])
        ->and(mb_strlen($result['summary']))->toBeLessThanOrEqual($case['expect']['max_length']);

    foreach ($case['expect']['must_mention'] as $fact) {
        expect($result['summary'])->toContain($fact);
    }
})->with(collect($cases)->mapWithKeys(fn (array $case) => [$case['id'] => [$case]])->all())
  ->group('evals');
```

`TicketSummarizer` stands in for your own service class. Because these tests call a real model, they are slow and cost money, so keep them in their own group and run them with `vendor/bin/pest --group=evals` rather than on every commit. Your normal test suite should still fake the HTTP layer with `Http::fake()`.

<aside data-callout="tip">

**Tip:** Use exact-match checks such as `must_mention` only for facts that must appear verbatim, like order numbers or amounts. For anything worded freely, use a rubric instead.

</aside>

## Model-graded checks, with caution

For qualities like accuracy or tone, a second model call can act as a grader: you give it the input, the output, the source data and a narrow rubric, and ask for a pass or fail with a short reason. This scales better than human review, but treat it carefully:

- Graders share many of the same blind spots as the model being graded, especially in dialect Arabic.
- Ask one specific question per grading call, not a general score out of ten.
- Regularly compare the grader's verdicts with human verdicts on the same cases. If they disagree often, fix the rubric before trusting the grader.

## Keep humans on a sample

Some judgements still need a person who knows the business and the language. Have a reviewer read a sample of outputs for each run, especially new cases and anything the grader marked as borderline. If your feature already has a review step, its rejections are your best source of new test cases; our guide to [human-in-the-loop AI workflows](/en/blog/human-in-the-loop-ai-workflows) covers how to capture them.

## Run evals on every change

Treat the test set as a regression suite. Run it whenever you change a prompt, switch or upgrade a model, adjust temperature or other parameters, or change the retrieval logic that feeds the model. Record for each run:

- the prompt version and model identifier,
- pass or fail per case and per criterion,
- notes on any new failure.

Comparing runs side by side shows whether a change helped overall or only fixed the case you were looking at. A simple table in your database or a CSV in the repository is enough to start; what matters is that results are kept over time rather than overwritten.

## Where to start

Pick one AI feature, collect twenty to thirty real anonymised inputs across your languages, write the rubric, and automate the structural checks this week. Add model-graded and human checks once the basics run reliably. If you would like help setting up evaluation for an existing feature, our [AI integration](/en/services/ai-integration) team is happy to [discuss it](/en/contact).
