# Setting up the Mostaql watch and Social Publishing

This guide turns on the two features that need outside accounts:

- **Mostaql watch** (replaced the Freelance Radar) watches new development projects on Mostaql with a small Python + Playwright watcher, scores them with your keywords and AI, emails you and fires an n8n event.
- **Social Publishing** pushes approved posts to LinkedIn, Facebook, Instagram and X.

Both features already work in code. Until you add credentials, they show an honest "Requires credentials" state.

All credentials go into the **admin panel**, not `.env` (the watcher has its own gitignored `tools/mostaql-watcher/.env`). They are stored in the `settings` table, and the secret fields are encrypted. Never commit them.

---

## 0. Prerequisites (both features)

### 0.1 Background workers must run

AI analysis, new-project emails and publishing run from the queue; the scheduler runs the watcher fallback and social jobs.

**Production:** Supervisor and cron run them. The files are in `deploy/production/`.

- The cron entry runs `php artisan schedule:run` every minute.
- Supervisor runs `php artisan queue:work --queue=default,media,social`.

**Local:** keep these two commands running in terminal tabs:

```bash
php artisan schedule:work
```

```bash
php artisan queue:listen --queue=default,media,social
```

The scheduler entries that matter here (`routes/console.php`):

| Command | Frequency | Purpose |
|---|---|---|
| `mostaql:watch --once` | every 5 min | Watcher fallback; exits at once while the systemd watcher runs (`MOSTAQL_WATCH_SCHEDULE=false` turns it off) |
| `social:publish-due` | every minute | Publish scheduled posts whose time has come |
| `social:refresh-tokens` | every 15 min | Refresh OAuth tokens before they expire |
| `social:fetch-metrics` | every 6 h | Pull likes, comments and reach |

To check that the scheduler is alive, open `/health`, or run:

```bash
php artisan app:check-production
```

### 0.2 A public HTTPS domain (social only)

OAuth callbacks and Instagram image fetching need a public `https://` URL.

- `codefanz.loc` and `localhost` **cannot** complete Meta, LinkedIn or X OAuth.
- Set `APP_URL=https://your-domain.com` and run `php artisan config:cache`.

For local testing only, you can expose the site with a tunnel such as `cloudflared` or `ngrok`. Set `APP_URL` to the tunnel URL while you test.

### 0.3 Emergency controls are off

Go to **Admin → Emergency** (`/admin/emergency`) and make sure these switches are **not** active:

- `social_publishing`
- `project_watch_ingest` (refuses the watcher and stops new-project emails)
- `ai_project_watch` (needed only for AI analysis and proposals)
- `ai_social` (needed only for AI-written post copy)

### 0.4 Permissions

The admin user needs these permissions: `project_watch.view`, `project_watch.manage` (plus `leads.manage` to convert projects to leads), the `social.*` permissions, and `settings.manage`. The Super Admin role has all of them.

---

## Part A — Mostaql watch

### How it works

```
tools/mostaql-watcher (Python 3.12 + Playwright/Chromium, systemd --user or system unit)
  └─ every POLL_INTERVAL s: https://mostaql.com/projects?category=development&sort=latest
       new ids (SQLite state) → detail page (budget, duration, skills, description)
       → POST /webhooks/mostaql/projects   (HMAC-signed, retried until 2xx)
       → POST /webhooks/mostaql/heartbeat  (status / last error, every cycle)
Laravel
  └─ upsert watched_projects by Mostaql id → ProcessNewWatchedProjects (queue "default")
       keyword score → AI analysis (AiGateway, feature "project_watch") → email (NewWatchedProjects)
       → n8n event "project_watch.new_project" for every new project
```

The scheduler also runs `php artisan mostaql:watch --once` every five minutes as a fallback. The watcher holds a file
lock, so that run exits immediately while the daemon is running.

### A1. Create the secret and install the watcher

1. **Admin → Mostaql watch → Settings → Watcher connection → Create secret**. Copy it (shown once).
2. On the server, as the deploy user:

   ```bash
   cd tools/mostaql-watcher
   ./install-user-service.sh        # creates .venv, installs Playwright + Chromium, writes .env from .env.example
   nano .env                        # LARAVEL_INGEST_URL, LARAVEL_HEARTBEAT_URL, LARAVEL_SECRET
   systemctl --user restart mostaql-watcher
   journalctl --user -u mostaql-watcher -f
   ```

   If Chromium cannot start, install its system libraries once: `sudo .venv/bin/playwright install-deps chromium`.
   For a watcher that survives logout/reboot: `sudo loginctl enable-linger <user>`. Details: `tools/mostaql-watcher/README.md`.
3. The settings page shows **Online** with the last heartbeat. On its very first run the watcher only marks the
   projects already listed as seen (no email flood); use `--notify-existing` once if you want them delivered.

### A2. Email

- Recipients: **Notification emails** (comma separated). Empty uses Settings → Contact → email.
- **Email me about**: every new project / only keyword matches / only AI "apply" or "maybe" (a project the AI could not
  analyse falls back to the keyword match). **Combine** puts all projects of one check in a single email.
- Language: Arabic (right-to-left) or English.
- Real delivery needs SMTP in `.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`,
  `MAIL_FROM_ADDRESS`). With `MAIL_MAILER=log` the mails are only written to `storage/logs/laravel.log`.
  Use **Send test email** to check.
- If Laravel itself is down, the watcher can email directly: set `SMTP_*` in the watcher's `.env`; it sends when
  `NOTIFY_DIRECT_EMAIL=true` or after `DIRECT_EMAIL_AFTER_MINUTES` of failed deliveries.

### A3. Keywords and AI

- **Include keywords**: `keyword: weight` per line (`laravel: 35`, `فلاتر: 30`); the keyword score is the sum of the
  matched weights (max 100). Arabic words also match with attached prefixes (`ال`, `و`, `ب`…).
- **Exclude keywords** force the score to 0. **Minimum budget** stops low-budget projects from counting as a match.
- **AI**: when on and the keyword score reaches the **AI threshold**, one structured call returns a fit score, a verdict
  (apply / maybe / skip), an Arabic summary, reasons, risks, a suggested bid, an estimate in days and an Arabic
  proposal draft. **About your skills** is what the AI knows about you. The model, temperature and token limit for the
  "Mostaql watch" feature are chosen in **Admin → AI providers & models**; the gateway fails over across models. If AI
  is unavailable the email still goes out without the AI section.
- On a project page: re-run the analysis, regenerate the proposal (prompt template "Freelance proposal" with the brand
  voice and guardrails), edit and copy the draft, change the status, convert to a lead. Nothing is ever sent to Mostaql.

### A4. Watcher API (signed)

Both endpoints use the n8n signing scheme (`App\Services\Automation\WebhookSigner`):

| Header | Value |
|---|---|
| `X-CodeFanz-Timestamp` | unix seconds; refused when more than 300 s off |
| `X-CodeFanz-Signature` | `sha256=` + hex HMAC-SHA256 of `"{timestamp}.{raw body}"` with the secret |
| `X-CodeFanz-Delivery` | unique id per request (`[A-Za-z0-9._:-]{1,100}`); a reused id answers `409 replayed` |

`POST /webhooks/mostaql/projects`

```json
{
  "projects": [
    {
      "id": 1296652,
      "url": "https://mostaql.com/project/1296652-…",
      "title": "…",
      "brief": "…", "description": "…",
      "client_name": "Mohamad C.", "category": "برمجة، تطوير المواقع والتطبيقات",
      "published_at": "2026-12-02 14:15:03",
      "bids_count": 12,
      "budget_min": 100, "budget_max": 100, "currency": "USD",
      "duration": "2 يومين",
      "skills": ["برمجة أندرويد", "برمجة iOS"],
      "raw": {"project_type": "مبلغ ثابت"}
    }
  ],
  "watcher": {"version": "1.0.0"}
}
```

Only `id`, `url` (`https://mostaql.com/project/<id>…`) and `title` are required; at most 50 projects per request.
Answer: `{"status":"ok","received":1,"created":[1296652],"updated":[]}`. The upsert is idempotent by Mostaql id: a
retried delivery refreshes the listing fields and never notifies twice. Errors: `401 invalid_signature`,
`400 missing_delivery_id | invalid_json`, `409 replayed`, `413 too_large`, `422 validation_failed`,
`503 not_configured | paused` (emergency switch `project_watch_ingest`).

`POST /webhooks/mostaql/heartbeat` — `{"status":"ok|error","last_error":null,"version":"1.0.0","mode":"daemon|once","interval":60,"cycle":{"found":25,"new":1,"delivered":1,"pending":0,"duration_ms":4200,"detail_fetches":1,"finished_at":"…"}}`.

### A5. n8n event `project_watch.new_project`

Subscribe an outbound workflow (**Admin → n8n integrations**) to **New Mostaql project**. It fires once per new
project after scoring and the AI analysis, whether or not it was emailed (`notify` tells you). Deliveries are POSTed
with `X-CodeFanz-Event`, `X-CodeFanz-Delivery` (the run uuid), `X-CodeFanz-Timestamp` and `X-CodeFanz-Signature`
(HMAC-SHA256 of `"{timestamp}.{body}"` with the workflow's own `whsec_…` secret), retried with backoff and logged in
the run log. Body:

```json
{
  "id": "6f1c…-uuid",
  "event": "project_watch.new_project",
  "occurred_at": "2026-12-02T16:23:02+00:00",
  "data": {
    "project": {
      "id": 21, "source": "mostaql", "external_id": 1296599,
      "url": "https://mostaql.com/project/1296599-…", "title": "…", "brief": "…", "description": "…",
      "client_name": "…", "category": "…", "published_at": "2026-12-02T13:02:11+00:00", "bids_count": 4,
      "budget": {"min": 250, "max": 500, "currency": "USD", "label": "$250 – $500"},
      "duration": "10 أيام", "skills": ["Laravel", "n8n"], "status": "new",
      "keywords": {"score": 70, "matched": ["n8n", "أتمتة"], "excluded_by": [], "below_budget": false, "matches": true},
      "ai": {"score": 82, "verdict": "apply", "summary_ar": "…", "reasons": ["…"], "risks": ["…"],
             "suggested_bid": 400, "estimated_days": 10, "model": "openai gpt-4.1-mini", "analyzed_at": "…"},
      "ai_error": null,
      "proposal": {"locale": "ar", "text": "…"},
      "notify": true,
      "admin_url": "https://…/admin/project-watch/projects/21"
    }
  }
}
```

`ai` is `null` when the AI did not run (off, below the threshold, excluded or unavailable — then `ai_error` says why).

### A6. Troubleshooting

| Symptom | Check |
|---|---|
| Settings page says **Offline** | `systemctl --user status mostaql-watcher`, `journalctl --user -u mostaql-watcher`; the heartbeat needs `LARAVEL_HEARTBEAT_URL` + secret |
| `ingest failed: HTTP 401 invalid_signature` | the secret was rotated or the server clock is off by more than 5 minutes |
| `HTTP 503 not_configured` / `paused` | create the secret / turn off the `project_watch_ingest` emergency switch |
| `bot challenge served` / HTTP 403/429 | Mostaql is throttling: the watcher backs off (5 min, doubling to 30 min); raise `POLL_INTERVAL` |
| `no projects found on the listing page` | Mostaql changed its markup: update `mostaql_parser.py` and its fixtures (`python3 -I -m unittest discover -s tests -t .`) |
| Projects arrive but no email | queue worker running? recipients set? notification mode? `MAIL_MAILER` is not `log`? |
| No AI section | AI switched off, keyword score below the AI threshold, or every model unavailable (see the project page and Admin → AI usage) |

---

## Part B — Social Publishing

### How it works

1. Write a post under **Admin → Social → Posts**: one post, with a variant per account.
2. **Submit** it for review.
3. A reviewer **approves** it, or **requests changes**.
4. Either **Schedule** it, or **Publish now**.
5. `social:publish-due` publishes it through the platform API on the `social` queue.
6. Metrics then come back every 6 hours.

Accounts in **Manual mode** never call an API. Their posts become "Ready for export", so you can copy the text and image and post them yourself.

### B1. Register the OAuth callback URLs

Every provider needs the exact callback URL on your public domain:

```
https://YOUR-DOMAIN/admin/social/oauth/linkedin/callback
https://YOUR-DOMAIN/admin/social/oauth/meta/callback
https://YOUR-DOMAIN/admin/social/oauth/x/callback
```

### B2. LinkedIn (company page)

1. Go to <https://www.linkedin.com/developers/apps> and click **Create app**.
   - Link it to your **CodeFanz company page**. A page admin must verify the link.
2. Under **Products**, request **Community Management API**.
   - This grants the scopes the app uses: `r_organization_social`, `w_organization_social` and `rw_organization_admin`.
   - LinkedIn reviews this request, and approval can take several days.
3. Under **Auth**, add the LinkedIn callback URL from B1. Copy the **Client ID** and **Client secret**.
4. Go to **Admin → Settings → Social** (`/admin/settings/social`), section **LinkedIn**, and fill in both fields.
5. Go to **Admin → Social → Accounts** (`/admin/social/accounts`), click **Connect LinkedIn**, sign in, and pick the company page.

If the account shows **Requires app approval**, the product request is still pending. You can post in Manual mode until then.

### B3. Meta (Facebook Page + Instagram Business)

1. Prepare the accounts:
   - The Instagram account must be **Professional (Business or Creator)**.
   - It must be **linked to your Facebook Page**. Set this in Meta Business Suite, under Settings → Linked accounts.
2. Go to <https://developers.facebook.com/apps>, click **Create app**, and choose the type **Business**.
3. Add the products **Facebook Login for Business** and **Instagram Graph API**.
4. Under **Facebook Login → Settings**, add the Meta callback URL from B1 to *Valid OAuth Redirect URIs*.
5. Under **App settings → Basic**:
   - Copy the **App ID** and **App secret**.
   - Add your domain, a privacy-policy URL (use your site's `/en/privacy` page), and an app icon.
6. Under **App Review**, request these permissions:
   - `pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `read_insights`
   - `instagram_basic`, `instagram_content_publish`, `instagram_manage_insights`
   - `business_management`

   In **Development mode**, the app already works for users who have a role on the app, so you can test before review finishes.
7. Switch the app to **Live** once the review is approved.
8. Go to **Admin → Settings → Social**, section **Meta**, and fill in the **App ID** and **App secret**.
9. Go to **Admin → Social → Accounts** and click **Connect Meta**. The Facebook Page and its linked Instagram account each become an account.

Instagram downloads the post image from your site, so the image URL must be publicly reachable over HTTPS. It will fail on `codefanz.loc`.

### B4. X (Twitter)

1. Go to <https://developer.x.com/en/portal/dashboard> and create a Project and an App.
   - Posting needs an API access tier that includes write access. Check the current plans on the portal.
2. Under **User authentication settings**:
   - **App permissions:** Read and write.
   - **Type of App:** Web App (confidential client).
   - **Callback URI:** the X callback URL from B1.
   - **Website URL:** your domain.
3. Copy the **OAuth 2.0 Client ID** and **Client secret**. Don't use the API key and secret; those are the OAuth 1.0a pair.
4. Go to **Admin → Settings → Social**, section **X**, and fill in both fields.
5. Go to **Admin → Social → Accounts** and click **Connect X**.
   - The app uses PKCE with these scopes: `tweet.read`, `tweet.write`, `users.read`, `offline.access`, `media.write`.

### B5. First post end to end

1. Go to **Admin → Social → Posts → Create**.
2. Write the copy, attach a ready image from the Media library, and tick the accounts.
   - Optional: click **Generate with AI**. This needs an AI key and `ai_social` off.
3. **Submit**, then **Approve**. For the approval, use a second admin if your approval rules require one.
4. Click **Publish now**, or **Schedule** for a time a few minutes ahead.
5. Watch the delivery status on the post page. Each variant shows *Published* with a link, or the exact error from the platform.
6. The **Calendar** (`/admin/social/calendar`) shows everything scheduled.
7. **Metrics** (`/admin/social/metrics`) fills in after the next `social:fetch-metrics` run. You can also click **Refresh**.

### B6. Social troubleshooting

| Status or symptom | Meaning and fix |
|---|---|
| Requires credentials | App ID or secret is missing in Settings → Social |
| Requires app approval | The provider has not granted the scopes yet (LinkedIn product, Meta App Review). Wait, or use Manual mode |
| Token expired | Refresh failed. Click **Connect** again for that provider |
| `redirect_uri mismatch` during connect | The callback in the provider console must match `APP_URL` exactly, including `https` and no trailing slash |
| Scheduled post never publishes | Is cron or `schedule:work` running? Is the `social` queue worker running? Is `social_publishing` paused? |
| Instagram fails on image | The image URL is not public, or the image is not a JPEG. Instagram accepts JPEG only, and the app sends your **original upload** through a signed one-hour link. Upload social images as JPEG and use the public domain, not `.loc` |

---

## Quick checklist

### Mostaql watch

- [ ] Secret created on Admin → Mostaql watch → Settings and copied into `tools/mostaql-watcher/.env`
- [ ] Watcher installed (`install-user-service.sh` or the system unit) and the settings page shows **Online**
- [ ] SMTP configured (`MAIL_MAILER=smtp`) and **Send test email** arrives
- [ ] Recipients, notification mode, keywords and AI threshold tuned
- [ ] (optional) n8n workflow subscribed to `project_watch.new_project`

### Social

- [ ] `APP_URL` is the public HTTPS domain and the config cache is rebuilt
- [ ] Three callback URLs registered with LinkedIn, Meta and X
- [ ] Client IDs and secrets saved in Settings → Social
- [ ] Accounts connected and showing **Connected**
- [ ] Test post published to every account

### Both

- [ ] Scheduler (cron) and queue worker (`default,media,social`) running
- [ ] Emergency switches off
