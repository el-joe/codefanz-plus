"How long will it take and how much will it cost?" is the first question on every software project, and the honest answer is never a single number. A single number hides everything that matters: what was assumed, what nobody knows yet, and how much room there is for surprises. When the project then runs over, the conversation is about blame instead of about the assumption that broke.

This is how we estimate at CodeFanz. It is not a formula. It is a sequence of steps that turns a brief into a range, a written list of assumptions and a plan for the risky parts, which can then become a fixed price or a time-and-materials budget.

## Break the scope into things you can count

You cannot estimate "an e-commerce app". You can estimate a product listing screen with filters, a cart, a checkout with one payment gateway, and an order history page.

We break the scope down in three passes:

1. **Features**, as the client describes them: "customers can track their orders".
2. **Screens and flows** inside each feature: the order list, the order detail, the tracking timeline, the push notification when the status changes, and the admin screen that changes the status.
3. **Technical pieces** the screens imply: an API endpoint, a background job, a webhook from the courier, a database table.

Count roles and languages too. Every screen that exists for three user roles and in Arabic and English is not one screen. Our guide to [writing a software project brief](/en/blog/writing-a-software-project-brief) covers what a client can prepare to make this step faster.

## Estimate in ranges

Every line gets two numbers, in days of effort:

- **Low:** the work goes as expected and the assumptions hold.
- **High:** realistic problems happen: an unclear requirement, an API that behaves differently from its documentation, a second round of design feedback.

The high number is not the worst case. If you estimate every line at its worst case, the total becomes absurd and nobody believes it.

| Item | Low | High | Note |
| --- | --- | --- | --- |
| Order list and detail (customer app) | 3 | 5 | Two languages, RTL |
| Courier webhook and status mapping | 2 | 6 | Courier documentation not seen yet |
| Admin status screen | 1 | 2 | Existing admin panel |
| Push notification on status change | 1 | 2 | Firebase already set up |

The width of each range is information. A line where high is three times low is a line you do not understand well yet. That is where the next step comes in.

## Name the assumptions and the unknowns

An estimate is only as good as the assumptions written next to it. We list them in plain language, in the same document as the numbers:

- The payment gateway provides a sandbox and webhook documentation.
- The client provides all content in both languages before the content-entry week.
- There are at most three user roles.
- Designs are approved before development of each screen starts.
- The existing data can be exported to CSV with stable IDs.

Unknowns are listed separately: things nobody can answer yet, such as how the legacy system stores customer addresses. Writing them down does two things. It shows the client exactly what the range depends on, and it makes a later change easy to recognise: if an assumption breaks, that is a change to discuss, not a failure to hide.

## Spike the risky parts

When a line has a wide range or depends on an unknown, we propose a short, time-boxed investigation before committing: a spike. Typical candidates are a third-party API we have not used, a data migration from an old system, Arabic search quality, or a performance requirement.

A spike has a fixed length, usually a few days, and a concrete output: a working proof of the risky part, a decision, and a narrower range for that line. It is cheap compared with discovering the problem in month three. For larger projects, a short paid discovery phase does the same for the whole scope.

<aside data-callout="tip">

**Tip:** Ask the question a spike answers in one sentence before starting it, such as "Can we receive courier status updates within a minute?". A spike without a question becomes open-ended research.

</aside>

## Add the work people forget

Feature lists describe what users see. A lot of the effort is in what they do not see, and it is the usual reason estimates run over. We add these as explicit lines rather than hoping they fit inside the features:

- **Integration:** connecting the pieces, environment configuration, third-party accounts and keys, and handling their errors and retries.
- **QA:** automated tests, manual testing in both languages, on real devices and browsers, and fixing what testing finds.
- **Deployment:** staging and production environments, CI, the first release, and app store review time for mobile apps.
- **Data:** migrations, imports and seed content.
- **Collaboration:** meetings, demos, code review and project management.
- **Handover:** documentation, credentials and training.

When these lines are visible, a client can decide to reduce some of them knowingly. When they are hidden, they get cut by accident.

## Add contingency on purpose

Even a good range does not cover everything. Contingency is a separate line, sized by how uncertain the project is: smaller when the work is similar to something we have built before, larger when it depends on unknowns. It is shown, not spread invisibly across every item, and spending it is announced, not discovered.

## From estimate to price

The same estimate can become different commercial plans:

- **Fixed price:** we price close to the high end of the range plus contingency, against a scope and assumptions written into the contract. The supplier carries the overrun risk, so the buffer is part of the price.
- **Time and materials:** we share the range, agree a budget ceiling and review points, and the client prioritises the backlog as the work progresses.
- **Hybrid:** a fixed-price discovery or spike first, then milestones priced once the unknowns are smaller.

Our article on [fixed price or time and materials](/en/blog/fixed-price-vs-time-and-materials) explains when each model fits and how risk is priced into each.

<aside data-callout="info">

**Info:** An estimate is not a promise of the low number. If someone quotes you only the low end of their range, ask what they assumed.

</aside>

## Handling change requests

Change is normal. What matters is that it is handled against the estimate, not around it.

- Compare the request with the written assumptions and scope. Is it new, or a clarification of something already included?
- Estimate the change as a range before any work starts, including its share of QA and deployment.
- Offer a choice: add it with its cost and time, swap it for something of similar size, or move it to a later phase.
- Record the decision and update the estimate, so the document always reflects the current plan.

## Where to start

- Break the scope into features, then screens and flows, then technical pieces.
- Give every line a low and a high number, and look hard at the wide ones.
- Write the assumptions and unknowns next to the numbers.
- Spike anything with a range you do not trust.
- Add integration, QA, deployment, data, collaboration and handover as explicit lines.
- Show contingency as its own line.
- Choose the commercial model after the estimate, not before it.
