A software project handover is the point where the vendor transfers everything needed to own, run and change the product to the client. It includes the source code with its history, every account and domain in the client's name, credentials passed on securely, environment and deployment documentation, tested backups, a list of third-party services, and training for the people who will use and support the system.

Launch day is when the project stops being the vendor's work in progress and becomes your business asset, and the handover decides whether that transfer is real. This software project handover checklist lists what you, as the client, should receive and verify before you sign off the final milestone.

None of it is exotic. The problems come from items that were never written down: a domain registered on a developer's personal account, a payment gateway tied to the agency's email, a database that has backups nobody has ever tried to restore. Each of these is easy to fix during the project and painful to fix a year later.

## Source code and repository

- **Your own repository.** The code should live in a Git repository under your organisation's account (GitHub, GitLab, Bitbucket or similar), with the vendor invited as collaborators, not the other way round.
- **Full history.** You should receive the repository with its commit history, not a zip file of the final state. History explains why decisions were made and makes future debugging far easier.
- **Every component.** Web app, mobile app, admin panel, background workers, infrastructure scripts. Ask for a list of repositories and confirm each one is in your account.
- **Build instructions.** A README that tells a new developer how to install dependencies and run the project locally.

## Infrastructure and account ownership

The rule is simple: every account the product depends on should be owned by you, with the vendor granted access that you can revoke.

| Asset | Owned by | Check |
| --- | --- | --- |
| Domain names | Your company | Registrar account in your name, auto-renew on |
| DNS | Your company | You can log in and see the records |
| Hosting and cloud accounts | Your company | Billing on your payment method |
| App Store and Google Play accounts | Your company | Apps published under your developer account |
| Email sending service | Your company | Domain verified under your account |

If the mobile app is part of the project, our [App Store and Google Play release checklist](/en/blog/app-store-release-checklist) covers the store accounts and signing keys in more detail.

<aside data-callout="warning">

**Warning:** If anything is still in the vendor's name at launch, agree on a written transfer date. Domains and store accounts are the items most often left behind.

</aside>

## Credentials handed over securely

Credentials should never arrive in an email, a chat message or a spreadsheet attachment. A shared vault in a password manager is the minimum. Then:

- **Rotate after handover.** Change passwords, regenerate API keys and revoke tokens the vendor used during development, unless they remain on a support contract and you choose to keep their access.
- **Personal admin accounts.** Each person gets their own login. Shared "admin@" accounts make it impossible to see who did what.
- **Two-factor authentication** on every console that supports it, registered to your team's devices.

## Configuration and deployment

### Environment documentation

Every environment variable the application needs should be listed in a committed example file with placeholder values, plus a note on what each one does and where its real value comes from. For a Laravel project that is `.env.example`:

```bash
APP_URL=https://example.com
DB_DATABASE=app
MAIL_MAILER=smtp
# Payment gateway: keys from the merchant dashboard (owned by the client)
PAYMENT_API_KEY=
SMS_PROVIDER_TOKEN=
```

### Deployment runbook

A short document a competent developer who has never seen the project could follow: how to deploy, how to roll back, how to run migrations, how queues and scheduled tasks are started, and how to put the site into maintenance mode. If deployment runs through CI, the runbook explains the pipeline and where its secrets live.

## Data, backups and restore

Backups only matter if they can be restored. Ask for:

- Where backups are stored, how often they run and how long they are kept.
- Who can access them, and confirmation the storage is in your account.
- **Evidence of a tested restore:** the database restored into a separate environment and the application working against it. Then repeat this on a schedule.

## Architecture and third-party services

### Architecture overview

One or two pages and a diagram are enough: the main components, how they talk to each other, where data is stored, and which parts are most complex or fragile. Include the main technology versions so future upgrades can be planned.

### Third-party services list

Products rarely run alone. List every external service with its purpose and who owns the account:

- Payment gateways and merchant accounts
- SMS and OTP providers
- Email delivery
- Maps and geolocation APIs
- Push notifications, analytics and crash reporting
- AI or search APIs, if used

For each, note where the keys are configured and what breaks if the account is suspended or a card on file expires.

### Licences

Paid packages, fonts, themes, icon sets and stock media should be licensed to you or transferable to you. Ask for the licence keys and invoices.

## Operations: monitoring, analytics and admin

- **Monitoring and alerts:** uptime checks, error tracking and server resource alerts, sent to people on your side as well as the vendor's.
- **Analytics:** the property owned by your account, with the vendor as a user.
- **Admin accounts:** a list of every privileged role in the application and who holds it.
- **Logs:** where they are, how long they are retained, and how to search them.

Our [cloud and DevOps service](/en/services/cloud-devops) can set up or audit this layer if it does not exist yet.

## Support, warranty and known issues

- **Warranty terms in writing:** what counts as a defect, how long the warranty runs, and the expected response for urgent problems. How this works often depends on the contract model; see [fixed price or time and materials](/en/blog/fixed-price-vs-time-and-materials).
- **Support or maintenance agreement**, if any, with its scope and how to request work.
- **Known issues list:** bugs and limitations that were consciously deferred. An honest list is a sign of a mature team.
- **Recommended next steps:** pending dependency upgrades, technical debt and security items.

## Training your team

The people who will run the product need a walkthrough, not just a document: the admin panel, common support tasks, how to add content in both languages, and what to do when something fails. Record the sessions so new staff can watch them later, and keep a short written guide alongside.

## Where to start

Copy this list into your project tracker at the start of the project, not the end, and assign an owner to each line. Most items cost minutes while the team is still engaged. If you are planning a project and want a handover built in from day one, [get in touch with us](/en/contact).
