#!/usr/bin/env bash
# Installs and starts the Mostaql watcher as a systemd --user service (no sudo). Idempotent:
# creates .venv, installs requirements.txt and Playwright's Chromium when missing, writes the unit, restarts it.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
UNIT_DIR="${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user"

if [[ ! -x "$DIR/.venv/bin/python" ]]; then
  python3 -m venv "$DIR/.venv"
fi
"$DIR/.venv/bin/pip" install --quiet --upgrade pip
"$DIR/.venv/bin/pip" install --quiet -r "$DIR/requirements.txt"
# Downloads Chromium only when this Playwright version's build is not cached in ~/.cache/ms-playwright yet.
"$DIR/.venv/bin/playwright" install chromium

if [[ ! -f "$DIR/.env" ]]; then
  cp "$DIR/.env.example" "$DIR/.env"
  chmod 600 "$DIR/.env"
  echo "Created $DIR/.env from .env.example: set LARAVEL_INGEST_URL and LARAVEL_SECRET (Admin -> Mostaql watch -> Settings)."
fi

# Fails with a clear message when Chromium's system libraries are missing.
if ! "$DIR/.venv/bin/python" - <<'PY'
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    p.chromium.launch().close()
PY
then
  echo "Chromium could not start. Install its system libraries once with:  sudo $DIR/.venv/bin/playwright install-deps chromium" >&2
  exit 1
fi

mkdir -p "$UNIT_DIR"
sed "s#@WATCHER_DIR@#$DIR#g" "$DIR/deploy/mostaql-watcher.service" >"$UNIT_DIR/mostaql-watcher.service"
systemctl --user daemon-reload
systemctl --user enable mostaql-watcher.service >/dev/null
systemctl --user restart mostaql-watcher.service
systemctl --user --no-pager status mostaql-watcher.service | head -5 || true
if [[ "$(loginctl show-user "$USER" -p Linger --value 2>/dev/null)" != "yes" ]]; then
  echo
  echo "NOTE: linger is off for $USER, so the watcher only runs while $USER has a session (it starts at login and stops at logout)."
  echo "      To keep it running at boot without a login run once:  sudo loginctl enable-linger $USER"
fi
