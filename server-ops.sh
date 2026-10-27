#!/usr/bin/env bash
set -euo pipefail

# Set up and check the server job service behind the Site Administration dashboard's
# Backups & Server Health, Restore Files, and Recent Errors panels.
#
#   ./server-ops.sh setup    Install or update the job service (safe to re-run). Restarts the
#                            app once. Run after ./deploy.sh --live and ./offsite-backup.sh setup.
#   ./server-ops.sh status   Refresh and print the dashboard's status file.
#
# Day to day, administrators use the dashboard; this script is for setup and support.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy_common.sh
source "$SCRIPT_DIR/scripts/deploy_common.sh"

SERVER_SCRIPTS="${DEPLOY_PATH}scripts"
q() { printf '%q' "$1"; }

if ! remote "test -f $(q "$SERVER_SCRIPTS/vps_ops_agent.py")"; then
    echo "The job service isn't on the server yet. Run ./deploy.sh --live first." >&2
    exit 1
fi

case "${1:-}" in
    setup)
        remote "bash $(q "$SERVER_SCRIPTS/vps_ops_setup.sh")"
        ;;
    status)
        remote "python3 $(q "$SERVER_SCRIPTS/vps_ops_agent.py") status && python3 -m json.tool /var/lib/hoakit-ops/status/status.json"
        ;;
    *)
        echo "Usage: $0 setup | status" >&2
        exit 1
        ;;
esac
