#!/usr/bin/env bash
# Run any n8n CLI command with n8n/.env loaded, e.g. ./n8n-cli.sh list:workflow
# CLI commands that start a task runner (execute) need their own broker port while the service runs: the caller's
# N8N_RUNNERS_BROKER_PORT wins over .env, and defaults to 5791 (service: 5691).
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BROKER="${N8N_RUNNERS_BROKER_PORT:-5791}"
set -a; . "$DIR/.env"; set +a
export N8N_RUNNERS_BROKER_PORT="$BROKER"
exec "$DIR/node_modules/.bin/n8n" "$@"
