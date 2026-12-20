The classic Laravel deploy is `git pull`, `composer install`, `php artisan migrate`, done. It works until the day it does not: for a minute, half-updated vendor files serve errors to real customers, or a migration locks a table while orders pile up, or a bad release goes out and nobody knows how to get the previous one back quickly.

Zero-downtime deployment is not one tool. It is a handful of habits: build the new release beside the live one, switch to it in a single step, keep the database compatible with both versions, and know exactly how to go back. This article walks through the sequence we use on Laravel servers we manage ourselves.

## Release directories instead of in-place deploys

Deploying in place means changing the files the live site is serving. For the duration of `composer install` or an asset build, the application is a mix of old and new code.

The alternative is a release directory per deploy and a `current` symlink that the web server points to:

```text
/var/www/app
├── current -> releases/20261220113000
├── releases/
│   ├── 20261218090000
│   └── 20261220113000
└── shared/
    ├── .env
    └── storage/
```

Each deploy builds a complete new release. Only when it is ready does `current` switch to it. `.env` and `storage` live in `shared/` and are linked into every release, so sessions, logs and uploaded files survive deploys.

## Building the release off to the side

Everything slow happens in the new directory, while the old release keeps serving traffic:

```bash
set -euo pipefail

APP=/var/www/app
RELEASE="$APP/releases/$(date +%Y%m%d%H%M%S)"

git clone --depth 1 --branch main "$REPO_URL" "$RELEASE"
cd "$RELEASE"

ln -s "$APP/shared/.env" .env
rm -rf storage && ln -s "$APP/shared/storage" storage

composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
npm ci && npm run build
```

`--no-dev` keeps test and debug packages off production, and `--optimize-autoloader` builds a class map so PHP does not search the file system for classes. If your CI already builds front-end assets, copy the build output into the release instead of running Node on the server.

One detail is easy to miss: users who loaded a page just before the switch may request JavaScript chunks by their old hashed names. If old assets disappear at the switch, those users see broken pages. Serving assets from a CDN that keeps previous files, or copying the previous `public/build` into the new release, avoids it.

## Backward-compatible migrations

Migrations run before the switch, while the old code is still serving requests. So every migration must work with both the old code and the new code. This is the expand and contract pattern:

1. **Expand.** Add new columns or tables, nullable or with defaults. Never rename or drop anything the old code uses.
2. **Migrate the code.** Deploy code that writes to both old and new columns and reads from the new one. Backfill existing rows in a queued job or a command, in batches.
3. **Contract.** In a later deploy, once nothing reads the old column, drop it.

Renaming a column therefore takes two or three deploys instead of one. That is the price of never stopping the site, and it is usually worth it.

Watch for migrations that lock large tables. Adding an index or changing a column type on a table with millions of rows can block writes for minutes, depending on the database engine and version. Test such migrations against a copy of production data before running them live.

<aside data-callout="warning">

**Warning:** Take a database backup before every deploy that includes migrations, and make sure you know how to restore it. A backup taken automatically at 3 a.m. does not cover the orders placed between then and the deploy.

</aside>

## The switch

Once the release is built and migrations have run, cache the configuration and switch:

```bash
php artisan migrate --force
php artisan optimize

ln -s "$RELEASE" "$APP/current_tmp"
mv -T "$APP/current_tmp" "$APP/current"

sudo systemctl reload php8.3-fpm
php artisan queue:restart
```

A few details matter here.

- **`php artisan optimize`** caches configuration, events, routes and views. Run it inside the new release, before the switch, so the first request is already fast.
- **`ln -sfn` is not atomic.** It removes the old link and then creates a new one, leaving a short gap. Creating a temporary link and renaming it with `mv -T` replaces the link in one operation.
- **OPcache and the realpath cache.** With `opcache.validate_timestamps=0` on production, PHP-FPM keeps the old compiled code until it is reloaded. Reloading is graceful: running requests finish, and new ones use the new code. In Nginx, pass `$realpath_root` rather than `$document_root` in `SCRIPT_FILENAME`, so PHP sees the resolved release path instead of the symlink.
- **`queue:restart`** tells workers to exit after their current job; Supervisor starts them again on the new code. Remember that jobs queued by the old code will be handled by the new code, so keep job constructor arguments compatible across one release. Our article on [Laravel queues in production](/en/blog/laravel-queues-in-production) covers the worker setup.

## Health check after the switch

Laravel ships a health route at `/up` that returns 200 if the application boots. Call it right after the switch, through the real web server:

```bash
curl --fail --silent --max-time 10 https://example.com/up > /dev/null || echo "Health check failed"
```

To check more than booting, listen for the `DiagnosingHealth` event and throw an exception if the database or cache is unreachable. Wire a failed check to an automatic or one-command rollback, and keep watching your error tracker for the next fifteen minutes.

## Rollback that does not touch migrations

Rolling back is switching `current` to the previous release, reloading PHP-FPM and restarting the queue. It takes seconds because the old release is still on disk. Keep the last five releases and delete older ones.

Do not run `migrate:rollback` as part of a code rollback. Because migrations only expand the schema, the old code already works with the new database. Down migrations usually drop columns, and with them any data written since the deploy. If a migration itself is the problem, fix it forward with a new migration, or restore from the backup as a deliberate, separate decision.

## When maintenance mode is still right

Some changes cannot be made backward compatible: a data transformation that must happen atomically, a major framework upgrade with a changed session format, or a migration you know will lock a critical table. In those cases, a few planned minutes of maintenance are more honest than a deploy that half-works:

```bash
php artisan down --render="errors::503" --retry=60 --with-secret
```

`--with-secret` gives you a bypass URL to check the site before you run `php artisan up`. Announce the window in advance and pick a time with the least traffic.

## Where to start

- Move to release directories with a shared `.env` and `storage`.
- Build dependencies and assets inside the new release, never in the live one.
- Write migrations in expand and contract steps; back up before migrating.
- Switch with `mv -T`, reload PHP-FPM, restart the queue.
- Check `/up` after every deploy, and practise a rollback before you need one.

Platforms and tools such as Laravel Cloud, Laravel Forge or Deployer implement most of these steps for you; the principles stay the same. If you want help setting up a deployment pipeline for an existing application, our [cloud and DevOps](/en/services/cloud-devops) team can review it with you, and it belongs in any [after-launch maintenance plan](/en/blog/after-launch-maintenance-plan).
