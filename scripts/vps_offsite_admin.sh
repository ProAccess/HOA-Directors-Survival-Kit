#!/usr/bin/env bash
# Runs ON THE SERVER via ./offsite-backup.sh status | verify | test-alert.
#
#   status      Last result and the snapshots in the off-site repository.
#   verify      Restores the newest snapshot to a scratch folder and checks it:
#               every data file matches the live data unless changed since the
#               backup, and the database dump is complete. The scratch folder is
#               removed afterwards.
#   test-alert  Sends a test alert email.
#   restic ...  Runs restic with the repository settings loaded (used by vps_ops_agent.py).
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$here/vps_offsite_lib.sh"
umask 077

case "${1:-}" in
    status)
        echo "Last result: $(cat "$OFFSITE_STATE/last-result" 2>/dev/null || echo 'no backup has run yet')"
        load_offsite_env
        restic snapshots --host "$OFFSITE_HOST" --tag "$OFFSITE_TAG" --compact
        restic stats --mode raw-data | grep -iE 'total size|total uncompressed size|compression ratio|snapshots' || true
        ;;
    verify)
        load_offsite_env
        target="$OFFSITE_STATE/restore-test"
        rm -rf "$target"
        trap 'rm -rf "$target"' EXIT
        echo "Restoring the newest snapshot to $target..."
        restic restore latest --host "$OFFSITE_HOST" --tag "$OFFSITE_TAG" --target "$target" >/dev/null

        restored_data="$target$HOAKIT_DATA_ROOT"
        restored_dump="$target$OFFSITE_STATE/database.sql"
        if [[ ! -d "$restored_data" || ! -f "$restored_dump" ]]; then
            echo "FAILED: the snapshot is missing the data folder or the database dump." >&2
            exit 1
        fi
        files=$(find "$restored_data" -type f | wc -l | tr -d ' ')
        # Compare with the live data; files changed since the backup are listed, not failed.
        differences=$(diff -rq "$restored_data" "$HOAKIT_DATA_ROOT" 2>&1 || true)
        if [[ -z "$differences" ]]; then
            echo "Data: $files files restored; identical to the live data."
        else
            echo "Data: $files files restored. Differences from the live data (expected only for files changed since the backup):"
            printf '%s\n' "$differences" | sed "s#$target##g" | head -n 20 | sed 's/^/  /'
        fi
        if ! tail -n 1 "$restored_dump" | grep -q '^-- Dump completed'; then
            echo "FAILED: the restored database dump is incomplete." >&2
            exit 1
        fi
        tables=$(grep -c '^CREATE TABLE' "$restored_dump" || true)
        echo "Database: dump complete, $tables tables."
        echo "Restore test passed."
        ;;
    test-alert)
        load_offsite_env
        send_offsite_alert "Test alert from $(hostname)" \
            "This is a test of the off-site backup failure alert. No action is needed."
        echo "Test alert sent to ${ALERT_EMAIL:-the administrator address in config.php}."
        ;;
    restic)
        # For the dashboard job service (vps_ops_agent.py): runs restic with the repository
        # settings loaded. Arguments are passed through as-is, never through a shell.
        shift
        load_offsite_env
        exec restic "$@"
        ;;
    *)
        echo "Usage: $0 status | verify | test-alert | restic <arguments>" >&2
        exit 1
        ;;
esac
