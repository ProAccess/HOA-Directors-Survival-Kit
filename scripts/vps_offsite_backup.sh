#!/usr/bin/env bash
# Runs ON THE SERVER: nightly from cron (/etc/cron.d/hoakit-offsite-backup, installed by
# ./offsite-backup.sh setup), or on demand with ./offsite-backup.sh run.
#
# 1. Dumps the database to plain SQL (restic compresses and deduplicates it).
# 2. Sends the runtime data folders and the dump to the off-site restic repository.
# 3. Applies retention: 14 daily, 8 weekly, 12 monthly snapshots.
# 4. On Sundays (or with OFFSITE_FORCE_CHECK=1), verifies a 10% sample of stored data.
# The outcome is written to $OFFSITE_STATE/last-result; a failure emails the administrator.
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$here/vps_db_dump_lib.sh"
source "$here/vps_offsite_lib.sh"

umask 077
mkdir -p "$OFFSITE_STATE"
chmod 700 "$OFFSITE_STATE"

exec 9>"$OFFSITE_STATE/lock"
if ! flock -n 9; then
    echo "$(date '+%F %T') Another off-site backup is already running; skipping."
    exit 0
fi

# Keep this run's output for the alert email, while still printing it.
run_log="$OFFSITE_STATE/last-run.log"
exec > >(tee "$run_log") 2>&1

step="starting"
started=$(date +%s)
finish() {
    local status=$?
    local when
    when=$(date '+%F %T %Z')
    if [[ $status -eq 0 ]]; then
        echo "$when OK ($(($(date +%s) - started))s)" > "$OFFSITE_STATE/last-result"
        echo "$when Off-site backup complete."
    else
        echo "$when FAILED while $step (exit $status)" > "$OFFSITE_STATE/last-result"
        echo "$when Off-site backup FAILED while $step."
        sleep 1 # let tee finish writing the run log
        send_offsite_alert "Off-site backup FAILED on $(hostname)" \
            "The nightly off-site backup failed while $step.

Last output:
$(tail -n 40 "$run_log" 2>/dev/null)

Check: ./offsite-backup.sh status
Server log: $OFFSITE_LOG"
    fi
}
trap finish EXIT

echo "$(date '+%F %T') Off-site backup starting."
step="loading the off-site settings"
load_offsite_env

step="dumping the database"
hoakit_db_dump "$HOAKIT_CODE_PATH" "$OFFSITE_STATE/database.sql"

step="uploading to the off-site repository"
restic backup --host "$OFFSITE_HOST" --tag "$OFFSITE_TAG" \
    "$HOAKIT_DATA_ROOT" "$OFFSITE_STATE/database.sql"

step="removing expired snapshots"
# shellcheck disable=SC2086 # OFFSITE_KEEP holds several options
restic forget --host "$OFFSITE_HOST" --tag "$OFFSITE_TAG" $OFFSITE_KEEP --prune

if [[ "$(date +%u)" == "7" || "${OFFSITE_FORCE_CHECK:-}" == "1" ]]; then
    step="verifying a sample of the stored data"
    restic check --read-data-subset=10%
fi
