# Mostaql watcher

Watches <https://mostaql.com/projects?category=development&sort=latest> for new projects and delivers them to
CodeFanz (Admin → Mostaql watch), which scores them with your keywords, asks the AI, emails you and fires the n8n event
`project_watch.new_project`. Full feature guide, API contract and n8n payload: `docs/SETUP_RADAR_AND_SOCIAL.md`, Part A.

- **Fetching**: Playwright (Python) drives one headless Chromium with one persistent context (Arabic locale,
  Africa/Cairo time zone, realistic user agent; images, fonts, media, stylesheets and third-party hosts are blocked, except the AWS WAF challenge host Mostaql uses).
  The listing is loaded once per cycle; the detail page is opened only for new projects, a few seconds apart.
- **Parsing**: `mostaql_parser.py`, standard library only, separate from the browser (unit-tested on saved pages).
- **State**: `state/state.sqlite3` (seen ids, first seen, delivered flag). A project counts as delivered only after
  Laravel answered 2xx; failed deliveries are retried next cycle. `state/watcher.lock` keeps a single instance.
- **Politeness**: interval ±15% jitter, exponential backoff on errors (from 5 minutes when Mostaql answers 403/429 or a
  bot challenge, up to 30 minutes). Mostaql sends `Cache-Control: no-cache` and no ETag/Last-Modified, so conditional
  requests are not used.
- **First run**: projects already on the listing are only marked as seen (no flood). `--notify-existing` delivers them,
  `--backfill-pages N` also reads listing pages 2..N.

## Install (systemd --user, no sudo)

```bash
cd tools/mostaql-watcher
./install-user-service.sh
```

The script is idempotent: it creates `.venv`, installs `requirements.txt` (pinned Playwright), runs
`playwright install chromium` (reuses the build cached in `~/.cache/ms-playwright`), copies `.env.example` to `.env` if
missing, checks that Chromium starts, installs `~/.config/systemd/user/mostaql-watcher.service` and (re)starts it.

Then put the values from **Admin → Mostaql watch → Settings → Watcher connection** into `.env`:

```dotenv
LARAVEL_INGEST_URL=https://your-domain/webhooks/mostaql/projects
LARAVEL_HEARTBEAT_URL=https://your-domain/webhooks/mostaql/heartbeat
LARAVEL_SECRET=mqw_…            # "Create secret" / "Rotate secret" shows it once
POLL_INTERVAL=60
```

and `systemctl --user restart mostaql-watcher`. Every other option is documented in `.env.example` (detail fetching,
direct SMTP fallback, optional n8n webhook, state dir, log level).

- Chromium needs system libraries; if it cannot start, run once: `sudo .venv/bin/playwright install-deps chromium`.
- A `--user` service stops at logout unless linger is on: `sudo loginctl enable-linger $USER`.
- Production alternative: copy `deploy/mostaql-watcher.service` to `/etc/systemd/system/`, replace `@WATCHER_DIR@`,
  add `User=<deploy user>` under `[Service]` and change `WantedBy=` to `multi-user.target`.

## Run modes

```bash
.venv/bin/python mostaql_watcher.py                 # daemon (what the service runs), one check every POLL_INTERVAL s
.venv/bin/python mostaql_watcher.py --once          # one check, then exit (cron)
.venv/bin/python mostaql_watcher.py --interval 120  # daemon with another interval (minimum 30 s)
php artisan mostaql:watch --once                    # same, through Laravel (used by the scheduler every 5 minutes)
```

`./mostaql_watcher.py` started with the system Python switches to `.venv/bin/python` by itself. The Laravel scheduler
fallback (`MOSTAQL_WATCH_SCHEDULE=true`) is harmless next to the daemon: the second instance sees the lock and exits.
Logs go to stdout (journald): `journalctl --user -u mostaql-watcher -f`.

## Direct email fallback

With `SMTP_HOST`, `SMTP_FROM` and `SMTP_TO` set, the watcher emails new projects itself (Arabic, right-to-left) when
`NOTIFY_DIRECT_EMAIL=true`, or when Laravel has not accepted a delivery for `DIRECT_EMAIL_AFTER_MINUTES`. Each project
is emailed this way at most once; it is still delivered to Laravel once it is reachable again.

## Tests

```bash
python3 -I -m unittest discover -s tests -t .
```

No browser or network: the parser runs against `tests/fixtures/listing.html` and `detail.html` (trimmed copies of the
real pages). When Mostaql changes its markup, save a fresh page, update the fixture and `mostaql_parser.py`.

## Troubleshooting

| Log line | Meaning / fix |
|---|---|
| `another watcher instance is running; exiting` | normal for the scheduler run while the daemon is active |
| `ingest failed: HTTP 401 invalid_signature` | secret rotated (update `.env`) or the clock is more than 5 minutes off |
| `ingest failed: HTTP 503 not_configured` / `paused` | create the secret in the admin / emergency switch `project_watch_ingest` is on |
| `bot challenge served` / `HTTP 403` / `HTTP 429` | Mostaql throttles: the watcher backs off; consider a larger `POLL_INTERVAL` |
| `no projects found on the listing page` | markup changed or the page was blocked; see Tests above |
| `browser problem (…), relaunching` | Chromium crashed and was restarted automatically |
| `Executable doesn't exist at …ms-playwright…` | run `.venv/bin/playwright install chromium` |

Reset the state (the next run is a "first run" again): stop the service, delete `state/state.sqlite3`.
