#!/usr/bin/env bash
# Idempotent CodeFanz ↔ n8n wiring. Creates (first run) or updates + ROTATES (later runs) the four automation workflows in
# Laravel through SaveAutomationWorkflow (bin/provision-codefanz.php), then — WITHOUT printing any secret —
#   - writes CODEFANZ_REPORTS_URL/_SECRET, CODEFANZ_LEAD_NOTE_URL/_SECRET, CODEFANZ_WEBHOOK_SECRET_MOSTAQL/_SALES into n8n/.env (0600)
#   - imports the placeholder credentials (FreeLLMAPI bearer, SMTP, Telegram) ONLY when they do not exist yet
#     (so a key the owner filled in the editor is never overwritten)
#   - restarts n8n so the new env is loaded.
# Old secrets stop working immediately. Usage: ./provision.sh [path-to-laravel]   (default: the parent folder)
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
LARAVEL="$(cd "${1:-$DIR/..}" && pwd)"
UNIT=n8n-codefanz.service
set -a; . "$DIR/.env"; set +a
umask 077
TMP="$N8N_USER_FOLDER/provision-result.json"
CRED="$N8N_USER_FOLDER/credentials-placeholder.json"
mkdir -p "$N8N_USER_FOLDER"
trap 'rm -f "$TMP" "$CRED"' EXIT

php "$DIR/bin/provision-codefanz.php" "$LARAVEL" "$TMP" "${WEBHOOK_URL:-http://127.0.0.1:${N8N_PORT:-5690}/}"

python3 - "$TMP" "$DIR/.env" <<'PY'
import json, re, sys
src, env = sys.argv[1:3]
c = json.load(open(src))
values = {
    'CODEFANZ_REPORTS_URL': c['reports']['endpoint'].rstrip('/') + '/reports',
    'CODEFANZ_REPORTS_SECRET': c['reports']['secret'],
    'CODEFANZ_LEAD_NOTE_URL': c['lead_note']['endpoint'],
    'CODEFANZ_LEAD_NOTE_SECRET': c['lead_note']['secret'],
    'CODEFANZ_WEBHOOK_SECRET_MOSTAQL': c['mostaql']['secret'],
    'CODEFANZ_WEBHOOK_SECRET_SALES': c['sales']['secret'],
}
s = open(env).read()
for k, v in values.items():
    line = k + '=' + v
    s = re.sub(r'^' + k + r'=.*$', lambda m: line, s, flags=re.M) if re.search(r'^' + k + '=', s, re.M) else s.rstrip('\n') + '\n' + line + '\n'
open(env, 'w').write(s)
print('n8n/.env updated: ' + ', '.join(values))
PY
chmod 600 "$DIR/.env"

# Placeholder credentials, only the missing ones (export fails for an unknown id).
python3 - "$CRED" <<'PY'
import json, sys
json.dump([
    {"id": "cfzFreeLlmApiKey", "name": "FreeLLMAPI (bearer)", "type": "httpHeaderAuth",
     "data": {"name": "Authorization", "value": "Bearer CHANGE_ME_FREELLMAPI_KEY"}},
    {"id": "cfzSmtpCredentl1", "name": "CodeFanz SMTP", "type": "smtp",
     "data": {"user": "", "password": "", "host": "smtp.example.com", "port": 587, "secure": False}},
    {"id": "cfzTelegramBot01", "name": "CodeFanz Telegram bot", "type": "telegramApi",
     "data": {"accessToken": "CHANGE_ME_TELEGRAM_BOT_TOKEN"}},
], open(sys.argv[1], "w"))
PY
missing=$(python3 - "$CRED" <<'PY'
import json, sys
print(' '.join(c['id'] for c in json.load(open(sys.argv[1]))))
PY
)
need=()
for id in $missing; do
  if ! "$DIR/n8n-cli.sh" export:credentials --id="$id" --output="$N8N_USER_FOLDER/.probe-$id.json" >/dev/null 2>&1; then need+=("$id"); fi
  rm -f "$N8N_USER_FOLDER/.probe-$id.json"
done
if (( ${#need[@]} )); then
  python3 - "$CRED" "${need[@]}" <<'PY'
import json, sys
path, keep = sys.argv[1], set(sys.argv[2:])
json.dump([c for c in json.load(open(path)) if c['id'] in keep], open(path, 'w'))
PY
  "$DIR/n8n-cli.sh" import:credentials --input="$CRED" 2>&1 | grep -iv "token\|secret\|password" | tail -2
  echo "placeholder credentials imported: ${need[*]}"
else
  echo "credentials already present (left untouched)"
fi

if systemctl --user is-enabled "$UNIT" >/dev/null 2>&1; then systemctl --user restart "$UNIT"; echo "n8n restarted ($UNIT)";
elif [[ -f "$DIR/n8n.pid" ]]; then "$DIR/start.sh" --stop && "$DIR/start.sh" --daemon; fi
echo "done: secrets stored in n8n/.env (not printed). Laravel: Admin → n8n integrations shows the four workflows."
