#!/usr/bin/env bash
set -euo pipefail

# Manage the off-site backup of the VPS (encrypted restic snapshots in object storage).
#
#   ./offsite-backup.sh setup       Install restic, create the repository and its password
#                                   file, and schedule the nightly job. Safe to re-run.
#   ./offsite-backup.sh run         Run a backup now.
#   ./offsite-backup.sh status      Last result and the stored snapshots.
#   ./offsite-backup.sh verify      Restore the newest snapshot to a scratch folder and check it.
#   ./offsite-backup.sh test-alert  Send a test failure alert email.
#
# The bucket and its keys are configured once in /root/.hoakit-offsite.env on the server
# (see the Server Deployment Technical Reference, "Off-site backups"). The scripts this
# runs are delivered by ./deploy.sh --live. Settings are in scripts/deploy_common.sh.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy_common.sh
source "$SCRIPT_DIR/scripts/deploy_common.sh"

SERVER_SCRIPTS="${DEPLOY_PATH}scripts"
q() { printf '%q' "$1"; }

if ! remote "test -x $(q "$SERVER_SCRIPTS/vps_offsite_backup.sh")"; then
    echo "The off-site backup scripts aren't on the server yet. Run ./deploy.sh --live first." >&2
    exit 1
fi

case "${1:-}" in
    setup)
        remote "$(q "$SERVER_SCRIPTS/vps_offsite_setup.sh")"
        echo
        echo "IMPORTANT: copy the repository password into your password manager. Without it the"
        echo "off-site backups cannot be restored. Show it once with:"
        echo "  From an appropriately privileged shell on ${DEPLOY_HOST}:"
        echo "  cat /root/.hoakit-restic-password"
        ;;
    run)
        remote "$(q "$SERVER_SCRIPTS/vps_offsite_backup.sh") 2>&1 | tee -a /var/log/hoakit-offsite-backup.log"
        ;;
    status | verify | test-alert)
        remote "$(q "$SERVER_SCRIPTS/vps_offsite_admin.sh") $1"
        ;;
    *)
        echo "Usage: $0 setup | run | status | verify | test-alert" >&2
        exit 1
        ;;
esac
