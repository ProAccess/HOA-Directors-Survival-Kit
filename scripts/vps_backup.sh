#!/usr/bin/env bash
# Runs ON THE SERVER (streamed over ssh by deploy.sh and deploy-template.sh).
# Snapshots runtime data and the database before a deploy changes anything.
#
#   vps_backup.sh <code_path> <data_root> <backup_root> <keep> <label>
#
# Each snapshot is <backup_root>/<timestamp>-<sequence>-<label>/ containing:
#   data/<userfiles|publications|authorfiles|ai_state|retirements>/ copies; unchanged files are hard links
#                                               to the previous snapshot, so repeated
#                                               snapshots use little extra space
#   database.sql.gz                             mysqldump of DB_NAME from <code_path>/.env
#                                               (hoakit_db_dump, vps_db_dump_lib.sh)
#   COMPLETE                                    written last; only complete snapshots
#                                               are used as a base or kept
# The newest <keep> complete snapshots are kept.
set -euo pipefail

CODE_PATH="${1%/}"
DATA_ROOT="${2%/}"
BACKUP_ROOT="${3%/}"
KEEP="$4"
LABEL="$5"

snapshot=""

finish() {
    local status=$?
    # Remove only a snapshot this run created; never an earlier one.
    if [[ $status -ne 0 && -n "$snapshot" ]]; then
        rm -rf "$snapshot"
    fi
    if [[ $status -ne 0 ]]; then
        echo "Backup FAILED (see above); nothing was changed on the server." >&2
    fi
}
trap finish EXIT

mkdir -p "$BACKUP_ROOT"
chmod 700 "$BACKUP_ROOT"
# Name: <timestamp>-<sequence>-<label>; the sequence keeps names unique and in order
# when backups start within the same second.
stamp=$(date +%Y%m%d-%H%M%S)
for sequence in 01 02 03 04 05 06 07 08 09; do
    if mkdir "$BACKUP_ROOT/$stamp-$sequence-$LABEL" 2>/dev/null; then
        snapshot="$BACKUP_ROOT/$stamp-$sequence-$LABEL"
        break
    fi
done
if [[ -z "$snapshot" ]]; then
    echo "Could not create a snapshot folder in $BACKUP_ROOT" >&2
    exit 1
fi

previous=""
for candidate in $(ls -1d "$BACKUP_ROOT"/*/ 2>/dev/null | sort -r); do
    candidate="${candidate%/}"
    if [[ "$candidate" != "$snapshot" && -f "$candidate/COMPLETE" ]]; then
        previous="$candidate"
        break
    fi
done

for dir in userfiles publications authorfiles ai_state retirements; do
    if [[ -d "$DATA_ROOT/$dir" ]]; then
        source_dir="$DATA_ROOT/$dir"
    elif [[ -d "$CODE_PATH/docs_factory/$dir" ]]; then
        source_dir="$CODE_PATH/docs_factory/$dir" # Not yet relocated out of the code tree
    else
        echo "  $dir: no folder yet"
        continue
    fi
    mkdir -p "$snapshot/data/$dir"
    if [[ -n "$previous" && -d "$previous/data/$dir" ]]; then
        rsync -a --link-dest="$previous/data/$dir/" "$source_dir/" "$snapshot/data/$dir/"
    else
        rsync -a "$source_dir/" "$snapshot/data/$dir/"
    fi
    echo "  $dir: copied from $source_dir"
done

# Database dump: hoakit_db_dump comes from vps_db_dump_lib.sh, which deploy_common.sh
# streams ahead of this script (or which sits beside it on the server).
if ! declare -F hoakit_db_dump >/dev/null; then
    source "$(dirname "${BASH_SOURCE[0]}")/vps_db_dump_lib.sh"
fi
hoakit_db_dump "$CODE_PATH" "$snapshot/database.sql.gz"
echo "  database: database.sql.gz"

touch "$snapshot/COMPLETE"

# Keep the newest $KEEP complete snapshots; remove older ones and abandoned partial ones.
kept=0
for candidate in $(ls -1d "$BACKUP_ROOT"/*/ 2>/dev/null | sort -r); do
    candidate="${candidate%/}"
    if [[ -f "$candidate/COMPLETE" && $kept -lt $KEEP ]]; then
        kept=$((kept + 1))
    else
        rm -rf "$candidate"
    fi
done

echo "Backup saved: $snapshot ($(du -sh "$snapshot" | cut -f1); $kept snapshot(s) kept)"
