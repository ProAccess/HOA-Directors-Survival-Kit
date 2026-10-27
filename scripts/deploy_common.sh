# Shared settings and helpers for deploy.sh and deploy-template.sh.
# Sourced from those scripts; not run directly. Compatible with bash 3.2 (macOS).
#
# Override any setting through the environment, e.g.
#   DEPLOY_HOST=root@203.0.113.10 ./deploy.sh --dry-run

DEPLOY_HOST="${DEPLOY_HOST:-root@104.250.109.41}"
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/html/}"
DEPLOY_PATH="${DEPLOY_PATH%/}/"
# Runtime data (userfiles, publications, authorfiles) lives here on the server,
# outside the deployed code tree. Must match HOAKIT_DATA_ROOT in docker-compose.prod.yml.
HOAKIT_DATA_ROOT="${HOAKIT_DATA_ROOT:-/srv/hoakit-data}"
HOAKIT_BACKUP_ROOT="${HOAKIT_BACKUP_ROOT:-/srv/hoakit-backups}"
HOAKIT_BACKUP_KEEP="${HOAKIT_BACKUP_KEEP:-10}"
# Off-site (restic) backup state on the server; see offsite-backup.sh.
HOAKIT_OFFSITE_STATE="${HOAKIT_OFFSITE_STATE:-/var/lib/hoakit-offsite}"
# Owner (uid:gid) of runtime files on the server: www-data is 33:33 both on the
# Debian/Ubuntu host and inside the php:apache container.
HOAKIT_WEB_OWNER="${HOAKIT_WEB_OWNER:-33:33}"
DEPLOY_SSH="${DEPLOY_SSH:-ssh}"

COMPOSE_CMD="docker compose -f docker-compose.prod.yml"
DATA_DIRS="userfiles publications authorfiles"
ASSUME_YES="${ASSUME_YES:-0}"

# Quote arguments for the remote shell.
quote_args() {
    local quoted="" arg
    for arg in "$@"; do
        quoted="$quoted $(printf '%q' "$arg")"
    done
    printf '%s' "$quoted"
}

remote() {
    "$DEPLOY_SSH" "$DEPLOY_HOST" "$@"
}

# Run a local script on the server, passing it arguments.
remote_script() {
    local script="$1"
    shift
    "$DEPLOY_SSH" "$DEPLOY_HOST" "bash -s --$(quote_args "$@")" < "$script"
}

# Run a docker compose command in the server's code folder.
remote_compose() {
    remote "cd $(printf '%q' "$DEPLOY_PATH") && $COMPOSE_CMD$(quote_args "$@")"
}

confirm() {
    if [[ "$ASSUME_YES" == "1" ]]; then
        return 0
    fi
    local answer
    read -r -p "$1 Type 'yes' to continue: " answer
    [[ "$answer" == "yes" ]]
}

# Snapshot server data and the database before changing anything. Stops the
# calling script (set -e) if the backup fails.
remote_backup() {
    echo "Backing up server data and database..."
    # The dump helper is streamed with the script, so a new server needs no deployed copy.
    cat "$SCRIPT_DIR/scripts/vps_db_dump_lib.sh" "$SCRIPT_DIR/scripts/vps_backup.sh" |
        "$DEPLOY_SSH" "$DEPLOY_HOST" "bash -s --$(quote_args \
            "$DEPLOY_PATH" "$HOAKIT_DATA_ROOT" "$HOAKIT_BACKUP_ROOT" "$HOAKIT_BACKUP_KEEP" "$1")"
}

# Print rsync's pending deletions (lines starting "*deleting") from itemized output.
print_deletions() {
    local deletions
    deletions=$(printf '%s\n' "$1" | grep '^\*deleting' || true)
    if [[ -z "$deletions" ]]; then
        echo "No files will be deleted on the server."
    else
        echo "These server files will be DELETED:"
        printf '%s\n' "$deletions" | sed 's/^\*deleting */  /'
    fi
}
