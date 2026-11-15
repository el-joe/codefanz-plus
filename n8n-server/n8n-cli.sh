#!/usr/bin/env bash
# Run any n8n CLI command with ./.env loaded, e.g. ./n8n-cli.sh list:workflow
# The broker port is moved off the service's (5702) so `execute` can run while the service is up.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
set -a; . "$DIR/.env"; set +a
export N8N_RUNNERS_BROKER_PORT="${N8N_CLI_BROKER_PORT:-5703}"
exec "$DIR/node_modules/.bin/n8n" "$@"
