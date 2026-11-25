Disappointing estimates often start with a disappointing brief. When a developer receives "we need an app like Uber, but for laundry", they can only guess, and guesses come back as wide ranges, padded numbers or a long list of questions. A good software project brief does not need technical language or a hundred pages. It needs to describe the problem, the people, the flows and the constraints clearly enough that a team can turn it into work they can estimate.

This guide is for founders and product owners preparing to approach a development team. It covers what to include, what to leave out, how to turn vague wishes into estimable requirements, and what happens to your brief once it reaches the developers.

## What a good brief contains

### The problem and the goal

Start with why the project exists, in two or three paragraphs. What is broken or missing today, who suffers from it, and what will be different once the software is live? "Our branch managers reconcile stock in spreadsheets every night and errors reach customers" tells a team more than "we need an inventory system".

### Users and roles

List every type of person who will use the system and what each one can do: customers, vendors, delivery drivers, branch managers, accountants, super admins. Roles and permissions drive a large share of the work, and they are often discovered late if nobody writes them down.

### Core flows

Describe the main journeys step by step, in plain language. For example: a customer browses products, adds to cart, chooses delivery or pickup, pays, and receives an SMS confirmation. Five to ten core flows usually describe most of a product. You do not need screens for each one, but you do need the steps and the outcome.

### Priorities: must, should, could

Split features into three groups:

- **Must have:** without these, the product cannot launch.
- **Should have:** important, but launch could happen without them.
- **Could have:** nice ideas for later.

This single split gives developers room to propose a realistic first release. If you are building a SaaS product, our guide on [scoping a SaaS MVP](/en/blog/scoping-a-saas-mvp) goes deeper into deciding what belongs in version one.

### Integrations

Name every external system the product must talk to: payment gateways, SMS or WhatsApp providers, shipping companies, accounting software, an existing ERP or CRM, maps, analytics. If you already have accounts or contracts with specific providers, say which ones. Each integration has its own documentation, sandbox and quirks, and an unnamed integration is one of the most common sources of surprise cost.

### Languages and direction

State which languages the product supports at launch, and whether that applies to the public site, the admin panel, emails and notifications too. Arabic means right-to-left layouts, Arabic typography and translated content, and it affects design and testing across the whole product. Decide whether Arabic and English are equal from day one or whether one comes later.

### Platforms

Web only, or also iOS and Android? A responsive website, a separate admin dashboard, a customer app, a driver app? Each platform is a separate deliverable with its own testing and release process. Our [services overview](/en/services) shows how these usually split between web, mobile and API work.

### Content and data migration

Who writes the product descriptions, policy pages and onboarding text? Is there existing data to import, such as customers, products, orders or balances, and in what format? Migration from an old system is often underestimated; say what exists, roughly how much, and how clean it is.

### Non-functional requirements

These describe how the system should behave rather than what it does:

- **Performance:** expected users or orders at launch and in a year, peak periods such as Ramadan or sale seasons.
- **Security and compliance:** sensitive data, payment handling, any regulations or internal policies you must follow.
- **Hosting:** preferred cloud provider, data residency requirements, or an existing server you must use.
- **Availability and support:** what happens if the system is down at night, and who maintains it after launch.

### Deadline, budget and what already exists

Give a target date and explain what drives it (a season, an investor meeting, a contract). Share a budget range; it is not a negotiation weakness, it lets the team propose a scope that fits instead of the ideal one you cannot afford. Finally, list what already exists: designs, a brand guide, an old system, an API, a domain, app store accounts.

## What to leave out

- **Technology choices you are not sure about.** Unless you have a real reason, let the team recommend the stack.
- **Pixel-level design detail** for a first estimate. Flows and priorities matter more.
- **Every future idea.** Put them in a short "later" list so they do not inflate the first estimate.
- **Internal politics and history** that do not affect what gets built.

## Vague versus estimable requirements

The difference between a wide range and a useful estimate is usually specificity. Compare:

| Vague | Estimable |
|---|---|
| Users can pay online | Customers pay by card and wallet through one named gateway; cash on delivery for orders under a set amount |
| The app supports Arabic | Full Arabic and English with RTL layout on web and mobile; admin panel in English only at launch |
| Admins can manage everything | Admins can create, edit and archive products, approve vendors, and issue refunds up to a limit |
| Send notifications | SMS on order confirmation and dispatch; push notifications for promotions; email receipts |
| Reports | Daily sales by branch and payment method, exportable to Excel |

You do not need to get every row right. Even a rough version of the right-hand column removes most of the guessing.

<aside data-callout="tip">

**Tip:** For every feature, ask yourself "how would I know it works?". If you can describe a test, you have described a requirement.

</aside>

## Attachments that help

- **Sketches or wireframes**, even photographed from paper, for the most important screens.
- **Competitor or reference products**, with a note on what you like and what you do not. "Like this app's checkout, not its onboarding" is useful.
- **Sample data**: an export of current products, a sample invoice, a real report you use today.
- **Process documents** or diagrams of how the work happens now.

## How developers turn a brief into an estimate

A team typically breaks your flows into features, features into tasks, and estimates each task, then adds time for design, integrations, testing, deployment and project management. Where the brief is unclear, they either ask or add a range to cover the risk. That is why vague briefs produce wide estimates. The commercial model matters too; our comparison of [fixed price and time and materials](/en/blog/fixed-price-vs-time-and-materials) explains how the level of certainty in your brief affects which one fits.

## Questions to expect

Be ready for questions like these, and consider answering them in the brief:

- Who approves decisions and content on your side, and how quickly?
- What happens to an order if payment fails or the customer cancels?
- Do you need audit logs, data exports or role-based access for staff?
- Who will own the source code, servers and app store accounts?
- What does success look like three months after launch?

## Where to start

Write one page covering the problem, users, core flows and must-haves, then add the rest section by section. When it is ready, you can [request a free estimate](/en/quote) or [get in touch](/en/contact) to talk it through with our team.
