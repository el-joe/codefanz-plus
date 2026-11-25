An AI feature that disappoints is often not badly coded but badly scoped: someone saw a demo, picked a model, and only later asked what the feature was supposed to change for the people using it. If you scope an AI feature properly before writing code, you avoid most of that pain, and you end up with a smaller, sharper build that is far easier to test.

This guide walks through the questions we ask before any integration work starts, and ends with a one-page brief you can copy into your own planning documents.

## Start from the decision, not the model

Every useful AI feature supports a specific decision or task. "Add AI to the support dashboard" is not a scope. "Help agents pick the right reply template for an incoming ticket in under a minute" is.

Write down three things in plain language:

- **The task:** what a person is doing today, step by step, without AI.
- **The slow or error-prone step:** where time, money or quality is actually lost.
- **The change you expect:** what that person will do differently once the feature exists.

If you cannot name the slow step, you are not ready to build. You may still have a good idea, but it needs a conversation with the people doing the work first, not a prompt.

### Who uses the output?

The same model output means very different things depending on who reads it. A suggested product description reviewed by a merchandiser carries little risk. An automated refund decision shown to a customer carries a lot. Ask:

- Is the output read by an internal team member, a customer, or another system?
- Can the reader tell when it is wrong?
- What happens if they act on a wrong answer?

The answers decide how much review, logging and explanation the feature needs. They often matter more than which model you pick.

## Check data readiness

Models are only as useful as the context you can give them. Before committing, look honestly at the data the feature depends on.

- **Language:** Is the content Arabic, English, or mixed? Are there dialect variations, transliterated Arabic ("Arabizi"), or product names written both ways? A feature that works on clean English text can behave very differently on a WhatsApp-style Arabic message.
- **Location:** Where does the data live today? A database you control, a third-party CRM, PDFs on a shared drive? Every extra source adds integration work and freshness questions.
- **Quality:** Are the records complete, consistent and current? If the help-centre articles are outdated, a retrieval feature will confidently repeat outdated answers.
- **Privacy:** Does the content include personal data, financial details or anything covered by your contracts or local regulations? Decide early what may be sent to an external provider, what must be masked, and what must never leave your infrastructure.

If the content is bilingual, our guide to [RAG for Arabic and English content](/en/blog/rag-for-arabic-and-english-content) covers the retrieval side in depth.

## Choose the interaction pattern

Most practical AI features fall into a handful of patterns. Naming the pattern early makes the rest of the scope much clearer.

| Pattern | What the model does | Typical review |
| --- | --- | --- |
| Draft | Writes a first version a person edits | Always reviewed before use |
| Suggest | Proposes options a person chooses from | Person picks, can ignore |
| Classify | Assigns a label or route to an item | Spot checks, confidence thresholds |
| Extract | Pulls structured fields from unstructured text | Validation rules, review on failure |

Draft and suggest patterns keep a person in control and are the safest starting point. Classify and extract can run with less supervision, but only once you have measured how often they are wrong. Our article on [human-in-the-loop AI workflows](/en/blog/human-in-the-loop-ai-workflows) goes deeper into designing those review steps.

<aside data-callout="tip">

**Tip:** If you cannot decide between two patterns, choose the one where a human sees the output first. You can remove review later once you have evidence; adding it after users have learned to trust an unreviewed feature is much harder.

</aside>

## Define success before you build

"It feels good in the demo" is not a success criterion. Agree on what "good" means while everyone is still neutral about the result.

### Build a small evaluation set

Collect real examples of the inputs the feature will see, including the awkward ones: short messages, mixed languages, typos, missing fields. For each example, write down what a good output looks like, or at least what an unacceptable one looks like. A few dozen carefully chosen cases are more useful than thousands of random ones.

This set becomes your regression test. Every prompt change, model upgrade or retrieval tweak gets run against it. We cover how to structure it in [evaluating LLM output](/en/blog/evaluating-llm-output).

### Pick measures people understand

Choose measures tied to the task, not to the model: "the agent accepted the suggested template without edits", "the extracted invoice total matched the document", "the summary contained no facts absent from the source". Keep them few enough that the team actually looks at them.

## Treat cost and latency as design inputs

Cost and response time are not details to optimise after launch. They shape the design.

- **Latency:** A suggestion that appears while the user is still typing needs a very different architecture from a nightly batch summary. If the call is slow, the feature probably belongs in a background job with a notification, not a spinner.
- **Cost:** Estimate how often the feature runs and how much context each call carries. Long documents, chat history and retrieved passages all add up. Decide whether every user gets the feature, or whether it is limited by plan, role or volume.
- **Model choice:** Once you know the latency and cost envelope, you can compare models against your evaluation set, rather than against benchmarks that may not reflect your content.

## Plan for the model being wrong

It will be wrong sometimes. The scope should say what happens then.

- **Fallbacks:** If the call fails or times out, the user should still be able to finish the task manually.
- **Low confidence:** For classification or extraction, decide what happens when the model is unsure: route to a person, ask a clarifying question, or leave the field empty.
- **Visible uncertainty:** Show sources, mark generated text clearly, and make it easy to report a bad answer.
- **Reversibility:** Anything the feature changes should be easy to undo, and nothing important should happen without a check outside the model.

## A one-page AI feature brief

Before development starts, fill in this brief and get it agreed by the product owner and the engineering lead.

| Section | Question to answer |
| --- | --- |
| Task | Which task or decision does this support? |
| Users | Who sees the output, and can they spot errors? |
| Pattern | Draft, suggest, classify or extract? |
| Data | Sources, languages, freshness, owner |
| Privacy | What may be sent out, what is masked, what stays in |
| Success | Measures and the evaluation set location |
| Budgets | Acceptable latency and expected volume |
| Failure | Fallback, low-confidence handling, undo |
| Review | Who approves output, and when review can relax |
| Launch | Pilot group, feature flag, rollback plan |

If a section is empty, that is the next conversation to have, not something to discover during development.

## Where to start

Pick one task, one user group and one pattern. Build the evaluation set, write the brief, and only then open the editor. If you would like a second pair of eyes on the scope, our [AI integration team](/en/services/ai-integration) is happy to review it with you, or you can [request a free estimate](/en/quote).
