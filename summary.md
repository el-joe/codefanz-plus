# CodeFanz — deployment summary (codefanz.com)

**Status:** live at https://codefanz.com (HTTP 200 on /en, /health = ok, valid Let's Encrypt cert incl. n8n.codefanz.com).

## Server layout (this VPS, 31.97.78.38)
Nginx + PHP-FPM 8.5 + MySQL 8.4 + Redis (store only) + Supervisor + cron. TLS: Let's Encrypt via certbot (auto-renew with `certbot.timer`). Copies of the live server configs (no secrets) are in `deploy/server/`. Secrets (DB passwords, n8n keys/tokens) are in `/root/.deploy-secrets/` and each app's git-ignored `.env`; back them up off the server. Never change `APP_KEY` or `N8N_ENCRYPTION_KEY`.

| Piece | Detail |
|---|---|
| App | /var/www/codefanz-plus, Laravel 13, run as www-data, APP_ENV=production, DB `codefanz` (user `codefanz`), assets built, migrated + seeded (system data only) |
| Web | /etc/nginx/sites-enabled/codefanz.com (phpMyAdmin at /_phpmyadmin kept behind basic auth), rate-limit zones in conf.d/codefanz-http.conf |
| Cron | /etc/cron.d/codefanz → `schedule:run` every minute (radar:fetch every 5 min, radar:digest 08:00, social, SEO, payments, heartbeat) |
| Supervisor | `codefanz:` queue workers default(2) / media / social; `codefanz-n8n` (port 5700, autostart off until you create the owner account) |
| n8n | dedicated instance in `n8n-server/` (SQLite, 127.0.0.1:5700, editor only reachable from localhost: `ssh -L 5700:127.0.0.1:5700 root@server` → http://127.0.0.1:5700). Start: `supervisorctl start codefanz-n8n` (already started) |

## Freelancer reader (Freelance Radar)
Verified live: Freelancer.com public API answers HTTP 200 and the project's `FreelancerConnector` parsed the results. The scheduler runs `radar:fetch` every 5 minutes, but the platform shows **Needs credentials** until you add a token.
1. Create the Super Admin (password at the hidden prompt, 2FA enforced on first login): `cd /var/www/codefanz-plus && php artisan app:create-super-admin --name="…" --email=…`
2. Admin → Radar → Settings: paste your **Freelancer OAuth token** (https://developers.freelancer.com), set the search query (e.g. `laravel flutter`), keep kill switch `radar_collection` on.
3. Optional: Telegram bot token + chat ID (alerts/digest), OpenAI/Anthropic key (AI scoring, kill switch `ai_radar`), Upwork API (needs partner approval). Mostaql / PeoplePerHour work by forwarding alert emails to the "Radar alert email" inbound endpoint.

## To finish (third-party integrations, all in Admin → Settings, stored encrypted)
- **Mail:** currently `MAIL_MAILER=log`. Set real SMTP in `.env` (MAIL_MAILER/HOST/PORT/USERNAME/PASSWORD) then `php artisan optimize`; add SPF/DKIM/DMARC DNS records.
- Payments, AI providers, social apps, Google (GA4/Search Console), Telegram, n8n webhook URLs + secrets (see docs/QA_CHECKLIST.md §5).
- Admin → Settings → SEO → Search indexing = **Allow** when ready to go public; then `php artisan app:check-production` (will fail on mail until SMTP is set).
- n8n: open the editor via tunnel, create owner, build workflows; outbound webhooks are configured in Admin → Automation (point at https://n8n.codefanz.com/webhook/…).
- To add an editor IP to the public n8n URL: edit `/etc/nginx/sites-available/n8n.codefanz.com` (`allow <ip>;`), reload nginx.
- Deploy updates: `git pull && composer install --no-dev -o && npm ci && npm run build && php artisan migrate --force && php artisan optimize && php artisan queue:restart` (chown www-data on storage/bootstrap/cache).
