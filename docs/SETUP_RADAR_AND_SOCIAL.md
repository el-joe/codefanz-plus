# Setting up Freelance Radar and Social Publishing

This guide turns on the two features that need outside accounts:

- **Freelance Radar** collects projects from Freelancer, Upwork, Mostaql and PeoplePerHour, scores them, and alerts you on Telegram.
- **Social Publishing** pushes approved posts to LinkedIn, Facebook, Instagram and X.

Both features already work in code. Until you add credentials, they show an honest "Requires credentials" state.

All credentials go into the **admin panel**, not `.env`. They are stored in the `settings` table, and the secret fields are encrypted. Never commit them.

---

## 0. Prerequisites (both features)

### 0.1 Background workers must run

Collection, scoring, alerts and publishing all run from the scheduler and the queue.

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
| `radar:fetch` | every 5 min | Pull new projects from API platforms |
| `radar:digest` | daily at `RADAR_DIGEST_TIME` (default `08:00`) | Telegram digest of mid-score projects |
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
- `radar_collection`
- `ai_radar` (needed only for AI scoring and proposals)
- `ai_social` (needed only for AI-written post copy)

### 0.4 Permissions

The admin user needs these permissions: `radar.manage`, `radar.view`, the `social.*` permissions, and `settings.manage`. The Super Admin role has all of them.

---

## Part A — Freelance Radar

### A1. Telegram alerts (do this first)

1. In Telegram, open **@BotFather**, send `/newbot`, and follow the prompts. Copy the **bot token**. It looks like `1234567890:AA…`.
2. Choose where alerts go and get its chat ID:
   - **Personal chat:** send any message to your new bot. Then open `https://api.telegram.org/bot<TOKEN>/getUpdates` in a browser and copy `message.chat.id`.
   - **Group:** add the bot to the group, send a message, and use `getUpdates` the same way. Group IDs are negative, for example `-100123…`.
   - **Channel:** add the bot as an **admin** of the channel. You can use `@yourchannel` as the ID.
3. Go to **Admin → Settings → Radar** (`/admin/settings/radar`), section **Telegram**, and fill in:
   - **Telegram bot token**
   - **Telegram chat ID**
4. Go to **Admin → Radar → Settings** (`/admin/radar/settings`) and click **Send test message**. A test message should arrive in Telegram within a few seconds.

### A2. Freelancer.com (API)

1. Sign in at <https://accounts.freelancer.com/settings/develop> and create an app.
2. Generate an **OAuth access token** for your own account. It needs the basic read scope for projects.
3. Go to **Admin → Settings → Radar**, section **Freelancer**, and fill in:
   - **Freelancer API OAuth token**
   - **Freelancer search query**, for example `laravel flutter php`
4. Go to **Admin → Radar** (`/admin/radar`), find the Freelancer platform, make sure it is **Enabled**, and click **Fetch now**.
   - The platform card shows "Last run", the number of projects found, and any error.

### A3. Upwork (API)

Upwork only gives API keys to approved developers.

1. Apply at <https://www.upwork.com/developer/keys/apply>. Choose a GraphQL API key and describe the use, for example "internal job search for our agency".
2. Once approved, copy the **Client ID** and **Client secret**.
3. Go to **Admin → Settings → Radar**, section **Upwork**, and fill in:
   - **Upwork API client ID**
   - **Upwork API client secret**
   - **Upwork search query**
4. Go to **Admin → Radar**, enable Upwork, and click **Fetch now**.

Until the key is approved, the Upwork platform shows "Requires credentials". That is expected.

### A4. Mostaql and PeoplePerHour (alert emails via n8n)

These platforms have no public API. The radar reads their **saved-search alert emails** instead.

1. On each site, create a saved search for your skills and turn on **email alerts**. Use a mailbox that you use only for this.
2. In the CodeFanz admin, open **Automation** (`/admin/automation`) and click **New inbound endpoint**:
   - **Action:** *Radar: import a platform alert email*
   - Save it, then click **Generate secret**. Copy the **webhook URL** (`/webhooks/n8n/{key}`) and the **secret**.
3. In **n8n**, build this flow:
   - **IMAP Email trigger** connected to the alerts mailbox.
   - A **Code/Function** node that builds the JSON body:

     ```json
     {
       "from": "{{ $json.from }}",
       "subject": "{{ $json.subject }}",
       "html": "{{ $json.html }}",
       "text": "{{ $json.text }}",
       "received_at": "{{ $json.date }}"
     }
     ```
   - The same node signs the request:
     - `timestamp` = current Unix time.
     - `signature` = `"sha256=" + HMAC_SHA256(secret, timestamp + "." + rawBody)`.
   - An **HTTP Request** node: `POST` to the webhook URL with these headers:
     - `Content-Type: application/json`
     - `X-CodeFanz-Timestamp: <timestamp>`
     - `X-CodeFanz-Signature: <signature>`
     - `X-CodeFanz-Delivery: <a unique id, e.g. the email Message-ID>`
4. Forward one real alert email through the flow. Then check that:
   - The workflow's **runs** list in **Admin → Automation** shows success.
   - New projects appear under **Admin → Radar**.

How the email is handled:

- The sender's domain decides which parser runs (Mostaql or PeoplePerHour).
- Emails from other senders are rejected.
- A replayed or unsigned request returns `401`.

### A5. Tune scoring

Go to **Admin → Radar → Settings**. You can adjust:

- **Weights:** skills, budget, client, freshness, competition, language.
- **Thresholds:**

  | Threshold | Default | What happens |
  |---|---|---|
  | Immediate | 90 | Instant Telegram alert |
  | Normal | 75 | Regular alert |
  | Digest | 60 | Included in the daily digest |

- **Keywords**, **target budgets**, and **languages**.

Click **Rescore** to apply new weights to projects already collected.

For AI scoring and AI-written proposals, an AI provider key must be set under **Admin → Settings → Integrations** (OpenAI or Anthropic), and `ai_radar` must be off in Emergency.

### A6. Radar troubleshooting

| Symptom | Check |
|---|---|
| Nothing is ever fetched | Is `schedule:work` or cron running? Is the platform enabled? Is `radar_collection` paused? |
| Platform card shows an error | The message comes from the API. Usually an expired or invalid token, so regenerate it |
| No Telegram messages | Run the **Send test message** button. Was the bot added to the group or channel (as admin for channels)? Is the chat ID correct? |
| Too many or too few alerts | Raise or lower the thresholds in Radar → Settings |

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

### Radar

- [ ] Telegram bot token and chat ID saved, and the test message arrives
- [ ] Freelancer token and query saved, and **Fetch now** works
- [ ] Upwork key applied for, then saved once approved
- [ ] n8n IMAP flow posts signed alert emails to `/webhooks/n8n/{key}`
- [ ] Scoring weights and thresholds tuned

### Social

- [ ] `APP_URL` is the public HTTPS domain and the config cache is rebuilt
- [ ] Three callback URLs registered with LinkedIn, Meta and X
- [ ] Client IDs and secrets saved in Settings → Social
- [ ] Accounts connected and showing **Connected**
- [ ] Test post published to every account

### Both

- [ ] Scheduler (cron) and queue worker (`default,media,social`) running
- [ ] Emergency switches off
