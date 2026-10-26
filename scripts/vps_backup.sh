#!/usr/bin/env bash
# Runs ON THE SERVER (streamed over ssh by deploy.sh and deploy-template.sh).
# Snapshots runtime data and the database before a deploy changes anything.
#
#   vps_backup.sh <code_path> <data_root> <backup_root> <keep> <label>
#
# Each snapshot is <backup_root>/<timestamp>-<sequence>-<label>/ containing:
#   data/<userfiles|publications|authorfiles>/  copies; unchanged files are hard links
#                                               to the previous snapshot, so repeated
#                                               snapshots use little extra space
#   database.sql.gz                             mysqldump of DB_NAME from <code_path>/.env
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
options_file=""

finish() {
    local status=$?
    if [[ -n "$options_file" ]]; then
        rm -f "$options_file"
    fi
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

for dir in userfiles publications authorfiles; do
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

# Database credentials come from the server's .env, passed to mysqldump in a
# private options file so the password never appears in the process list.
# .env values are read literally (unquoted, as on the server); surrounding quotes are removed.
env_value() {
    local line
    line=$(grep -E "^$1=" "$CODE_PATH/.env" | tail -n 1 || true)
    line="${line#*=}"
    line="${line%$'\r'}"
    if [[ "$line" == \"*\" || "$line" == \'*\' ]]; then
        line="${line:1:${#line}-2}"
    fi
    printf '%s' "$line"
}
# MySQL option files strip one pair of surrounding quotes and treat backslash as an
# escape, so wrap the value in quotes and double its backslashes. Inner quotes are
# kept as they are.
option_value() {
    printf '"%s"' "${1//\\/\\\\}"
}

db_name=$(env_value DB_NAME)
if [[ -z "$db_name" ]]; then
    echo "DB_NAME is not set in $CODE_PATH/.env" >&2
    exit 1
fi
if ! command -v mysqldump >/dev/null 2>&1; then
    echo "mysqldump is not installed on the server (install the MySQL client tools)." >&2
    exit 1
fi
db_host=$(env_value DB_HOST)
db_port=$(env_value DB_PORT)
options_file=$(mktemp)
chmod 600 "$options_file"
{
    echo "[client]"
    echo "user=$(option_value "$(env_value DB_USER)")"
    echo "password=$(option_value "$(env_value DB_PASSWORD)")"
    echo "host=$(option_value "${db_host:-127.0.0.1}")"
    echo "port=${db_port:-3306}"
} > "$options_file"
mysqldump --defaults-extra-file="$options_file" --single-transaction --routines --triggers \
    --no-tablespaces "$db_name" | gzip > "$snapshot/database.sql.gz"
echo "  database: $db_name"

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
