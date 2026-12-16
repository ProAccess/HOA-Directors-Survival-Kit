# Shared settings and helpers for deploy.sh and deploy-template.sh.
# Sourced from those scripts; not run directly. Compatible with bash 3.2 (macOS).
#
# Override any setting through the environment, e.g.
#   DEPLOY_HOST=root@203.0.113.10 ./deploy.sh --dry-run

if [[ -z "${DEPLOY_HOST:-}" ]]; then
    DEPLOY_HOST="ubuntu@208.113.215.158"
    DEPLOY_SUDO="${DEPLOY_SUDO:-1}"
else
    DEPLOY_SUDO="${DEPLOY_SUDO:-0}"
fi
case "$DEPLOY_SUDO" in
    0|1) ;;
    *) echo "Error: DEPLOY_SUDO must be 0 or 1." >&2; exit 1 ;;
esac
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
DEPLOY_SSH_CONTROL=""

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

start_deploy_connection() {
    local control_dir
    control_dir=$(mktemp -d /tmp/hoakit-ssh.XXXXXXXX) || return 1
    DEPLOY_SSH_CONTROL="$control_dir/socket"
    if ! "$DEPLOY_SSH" -M -S "$DEPLOY_SSH_CONTROL" -o ControlPersist=no -N -f "$DEPLOY_HOST"; then
        rmdir "$control_dir"
        DEPLOY_SSH_CONTROL=""
        echo "Error: could not establish the deployment SSH connection." >&2
        return 1
    fi
    trap 'stop_deploy_connection' EXIT
}

stop_deploy_connection() {
    if [[ -n "$DEPLOY_SSH_CONTROL" ]]; then
        if ! "$DEPLOY_SSH" -S "$DEPLOY_SSH_CONTROL" -O exit "$DEPLOY_HOST" >/dev/null 2>&1; then
            echo "Warning: could not close the deployment SSH connection." >&2
        fi
        if [[ -S "$DEPLOY_SSH_CONTROL" ]]; then
            rm "$DEPLOY_SSH_CONTROL"
        fi
        rmdir "$(dirname "$DEPLOY_SSH_CONTROL")" || echo "Warning: could not remove the SSH control directory." >&2
    fi
}

rsync_ssh() {
    if [[ -n "$DEPLOY_SSH_CONTROL" ]]; then
        printf '%s -S %s -o ControlMaster=no' "$DEPLOY_SSH" "$DEPLOY_SSH_CONTROL"
    else
        printf '%s' "$DEPLOY_SSH"
    fi
}

remote() {
    if [[ -n "$DEPLOY_SSH_CONTROL" ]]; then
        if [[ "$DEPLOY_SUDO" == "1" ]]; then
            "$DEPLOY_SSH" -S "$DEPLOY_SSH_CONTROL" -o ControlMaster=no "$DEPLOY_HOST" "sudo -n bash -c $(printf '%q' "$*")"
        else
            "$DEPLOY_SSH" -S "$DEPLOY_SSH_CONTROL" -o ControlMaster=no "$DEPLOY_HOST" "$@"
        fi
    elif [[ "$DEPLOY_SUDO" == "1" ]]; then
        "$DEPLOY_SSH" "$DEPLOY_HOST" "sudo -n bash -c $(printf '%q' "$*")"
    else
        "$DEPLOY_SSH" "$DEPLOY_HOST" "$@"
    fi
}

# Run a local script on the server, passing it arguments.
remote_script() {
    local script="$1"
    shift
    remote "bash -s --$(quote_args "$@")" < "$script"
}

# Remote rsync runs under sudo when requested.
rsync_receiver() {
    if [[ "$DEPLOY_SUDO" == "1" ]]; then
        printf 'sudo -n rsync'
    else
        printf 'rsync'
    fi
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
        remote "bash -s --$(quote_args \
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
