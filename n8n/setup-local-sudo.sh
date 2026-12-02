#!/usr/bin/env bash
# OPTIONAL one-time LOCAL setup that needs root (agents have no sudo). Idempotent. Run:  sudo /var/www/codefanz-plus/n8n/setup-local-sudo.sh
#  1. enables proxy proxy_http proxy_wstunnel headers rewrite
#  2. installs deploy/000-n8n.codefanz.loc.conf (sorts before codefanz.loc.conf)
#  3. adds "127.0.0.1 n8n.codefanz.loc" to /etc/hosts
#  4. configtest + reload Apache
#  5. (optional, pass --linger) keeps the user's systemd --user n8n-codefanz service running without a login session
# Afterwards set in n8n/.env: N8N_HOST=n8n.codefanz.loc, WEBHOOK_URL / N8N_EDITOR_BASE_URL=http://n8n.codefanz.loc/,
# N8N_PROXY_HOPS=1, restart n8n, and re-run ./provision.sh so Laravel posts to the new webhook URLs.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC="$DIR/deploy/000-n8n.codefanz.loc.conf"
DST=/etc/apache2/sites-available/000-n8n.codefanz.loc.conf
[[ -f "$SRC" ]] || { echo "missing $SRC" >&2; exit 1; }

a2enmod -q proxy proxy_http proxy_wstunnel headers rewrite
install -m 0644 -o root -g root "$SRC" "$DST"
a2ensite -q 000-n8n.codefanz.loc
grep -qE '^[[:space:]]*127\.0\.0\.1[[:space:]].*\bn8n\.codefanz\.loc\b' /etc/hosts || echo '127.0.0.1 n8n.codefanz.loc' >> /etc/hosts
apache2ctl configtest
systemctl reload apache2
if [[ "${1:-}" == "--linger" && -n "${SUDO_USER:-}" ]]; then loginctl enable-linger "$SUDO_USER"; echo "linger enabled for $SUDO_USER"; fi
echo "OK: http://n8n.codefanz.loc -> 127.0.0.1:5690"
curl -s -o /dev/null -w "n8n.codefanz.loc/healthz -> HTTP %{http_code}\n" http://n8n.codefanz.loc/healthz || true
