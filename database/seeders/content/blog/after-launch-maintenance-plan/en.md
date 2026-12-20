Launch day feels like the finish line, but software does not stay still after it. Libraries publish security fixes, framework versions reach the end of their support, certificates and domains expire, third-party APIs change, and the first real users find the bugs that testing missed. A product without a maintenance plan does not stay the same; it slowly becomes riskier and more expensive to change.

A good maintenance plan is not a vague promise of "support". It is a written list of routine work, response times and budgets that both sides can check. This is what we put in ours.

## Security patches and dependency updates

A typical Laravel and Next.js product depends on hundreds of packages, directly and indirectly. Some of them will publish security advisories during the product's life. The plan should say how they are found and how fast they are applied.

- **Automated checks.** Run `composer audit` and `npm audit` in CI, and let a tool such as Dependabot or Renovate open pull requests for updates. For Flutter apps, `flutter pub outdated` shows what is behind.
- **A monthly routine.** Patch and minor updates are applied, tested and deployed once a month, so the gap never grows large.
- **Faster for critical advisories.** A vulnerability that affects code paths you actually use is patched within days, not at the next monthly slot.
- **Tests before deploy.** Updates go through the same automated tests and staging environment as feature work. An update without tests is a gamble.

Our [Laravel security checklist](/en/blog/laravel-security-checklist) covers the rest of the security side.

## Framework upgrades and support windows

Every framework version has an end date. Laravel's policy, as stated in its release notes, is that for all Laravel releases bug fixes are provided for 18 months and security fixes for 2 years. In practice that means:

- Laravel 12, released in February 2025, stopped receiving bug fixes in August 2026 and receives security fixes until February 2027.
- Laravel 13, released in March 2026, receives security fixes until March 2028.

PHP, Node.js, Flutter and the databases you use have their own schedules, published on their official sites. App stores also raise their minimum requirements over time, such as the Android API level an app must target to publish updates.

A plan that only applies patches will eventually hit a wall: the version is out of support and there are no more patches to apply. Budget one framework upgrade a year as planned work. Upgrading one major version at a time is far cheaper than jumping three versions under pressure after a security advisory.

<aside data-callout="warning">

**Warning:** Running a framework or language version that no longer receives security fixes means new vulnerabilities in it will never be patched. Treat the end-of-support date as a deadline in the plan, not a suggestion.

</aside>

## Monitoring and alerts

Users should not be the ones who tell you the site is down. A minimal monitoring setup covers:

- **Uptime checks** on the main pages and the API, from outside your hosting.
- **Error tracking** with alerts on new error types, not on every repeat.
- **Queues:** workers alive, failed jobs counted, queue length within limits. Our article on [Laravel queues in production](/en/blog/laravel-queues-in-production) covers this in depth.
- **Scheduled tasks** that report when they succeed, so a task that silently stopped running is noticed.
- **Resources and renewals:** disk space, certificate expiry and domain renewal dates.

Laravel's scheduler can ping a heartbeat monitoring service after each run, which turns "the nightly job did not run" into an alert:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('app:backup-database')
    ->dailyAt('02:00')
    ->pingOnSuccess(config('services.heartbeat.backup_ok'))
    ->pingOnFailure(config('services.heartbeat.backup_failed'));
```

Every alert needs an owner and a channel that person actually reads. An alert that goes to an unread inbox is the same as no alert.

## Backups with restore drills

A backup you have never restored is a hope, not a backup. The plan should state:

- **What is backed up:** the database, uploaded files, and the configuration needed to rebuild the environment.
- **How often and how long:** for example daily backups kept for 30 days, plus monthly ones kept longer; the right numbers depend on how much data the business can afford to lose.
- **Where:** off the main server, in a separate account or provider, encrypted.
- **Restore drills:** on a schedule, someone restores a recent backup into a separate environment, checks the data, and records how long it took.

<aside data-callout="tip">

**Tip:** Time the restore drill and write the result in the runbook. "We can be back in about two hours" is a number the business can plan around; "we have backups" is not.

</aside>

## Bug response times by severity

Not every bug is urgent, and treating them all the same either burns the budget or leaves serious problems waiting. Agree on severity levels and response targets in writing. The targets below are an example to adapt, not a standard:

| Severity | Example | Response target |
| --- | --- | --- |
| Critical | Site down, payments failing, data exposed | Within hours, any day |
| High | A main flow broken for some users | Next business day |
| Medium | A secondary feature misbehaving, with a workaround | Within the current week |
| Low | Cosmetic issues, typos, minor layout problems | Next monthly release |

Define "response" too: acknowledging the report and starting work, not necessarily fixing it. And agree on how bugs are reported, so they do not arrive scattered across chat messages and phone calls.

## A small monthly improvement budget

Real users produce small requests: a new filter, a changed email text, an extra report column. A fixed number of hours per month for small improvements keeps the product moving without a new contract for each change. Agree on what happens to unused hours and on the size limit above which a request becomes its own project.

## Hosting and third-party costs

The plan should list every running cost and who pays it: servers and databases, domains, email sending, SMS, maps or search APIs, payment gateway fees, error tracking and monitoring tools, and developer accounts for the app stores. Many of these grow with usage, so review them every few months.

The accounts themselves should belong to the client, with the development team invited as users. Our [software handover checklist](/en/blog/software-handover-checklist) covers account ownership, credentials and documentation at handover.

## Documentation that stays current

Maintenance changes the system, so the documentation must change with it. Keep a short runbook (how to deploy, roll back, restore a backup and rotate a key), a changelog of what was released and when, and an updated list of third-party services. Updating them is part of each task, not a separate project at the end of the year.

## Where to start

- List every dependency audit, update routine and the timing for critical advisories.
- Write down the end-of-support dates for your framework, language and runtime, and plan the next upgrade.
- Set up uptime checks, error alerts, queue monitoring and heartbeat pings, each with an owner.
- Run a restore drill and record how long it took.
- Agree on severity levels, response targets and one channel for reporting bugs.
- Set a monthly improvement budget.
- List every running cost and confirm the client owns each account.

If you would rather hand this routine to a team that already runs it, our [maintenance and support](/en/services/maintenance-support) service covers it.
