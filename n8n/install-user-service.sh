#!/usr/bin/env bash
# Installs and starts the CodeFanz n8n as a systemd --user service "n8n-codefanz.service" (no sudo). Idempotent.
# The unit name is unique on purpose: this machine runs other per-project n8n instances (n8n.service, …).
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
UNIT=n8n-codefanz.service
UNIT_DIR="${XDG_CONFIG_HOME:-$HOME/.config}/systemd/user"
mkdir -p "$UNIT_DIR"
sed "s#@N8N_DIR@#$DIR#g" "$DIR/deploy/n8n-codefanz.service" >"$UNIT_DIR/$UNIT"
# stop a nohup instance started by start.sh --daemon, if any
"$DIR/start.sh" --stop >/dev/null 2>&1 || true
systemctl --user daemon-reload
systemctl --user enable --now "$UNIT"
systemctl --user --no-pager status "$UNIT" | head -5 || true
if [[ "$(loginctl show-user "$USER" -p Linger --value 2>/dev/null)" != "yes" ]]; then
  echo
  echo "NOTE: linger is off for $USER, so n8n only runs while $USER has a session (it starts at login and stops at logout)."
  echo "      To keep it running at boot without a login run once:  sudo loginctl enable-linger $USER"
fi
