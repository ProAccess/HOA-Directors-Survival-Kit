# Shared settings for the off-site (restic) backup scripts that run on the server.
# Sourced, not run directly. Every setting can be overridden through the environment.

HOAKIT_CODE_PATH="${HOAKIT_CODE_PATH:-/var/www/html}"
HOAKIT_CODE_PATH="${HOAKIT_CODE_PATH%/}"
HOAKIT_DATA_ROOT="${HOAKIT_DATA_ROOT:-/srv/hoakit-data}"
HOAKIT_DATA_ROOT="${HOAKIT_DATA_ROOT%/}"
# Repository location and storage keys (written once by the administrator, mode 600):
#   RESTIC_REPOSITORY=s3:https://<endpoint>/<bucket>
#   AWS_ACCESS_KEY_ID=<keyID>
#   AWS_SECRET_ACCESS_KEY=<applicationKey>
#   ALERT_EMAIL=<address>        (optional; defaults to $admin_email in config.php)
#   OFFSITE_TIMEZONE=America/Los_Angeles  (optional; defaults to server timezone)
OFFSITE_ENV_FILE="${OFFSITE_ENV_FILE:-/root/.hoakit-offsite.env}"
# Encryption password for the repository. Without it the backups cannot be restored,
# so the administrator keeps a copy in a password manager.
OFFSITE_PASSWORD_FILE="${OFFSITE_PASSWORD_FILE:-/root/.hoakit-restic-password}"
# Working folder: database dump, restic cache, last result, lock, logs.
OFFSITE_STATE="${OFFSITE_STATE:-/var/lib/hoakit-offsite}"
OFFSITE_LOG="${OFFSITE_LOG:-/var/log/hoakit-offsite-backup.log}"
OFFSITE_HOST="hoakit-vps"
OFFSITE_TAG="nightly"
OFFSITE_KEEP="--keep-daily 14 --keep-weekly 8 --keep-monthly 12"

# Export the repository settings from OFFSITE_ENV_FILE. Lines are read as plain
# KEY=VALUE text (never executed); unknown keys are ignored.
load_offsite_env() {
    if [[ ! -f "$OFFSITE_ENV_FILE" ]]; then
        echo "Off-site settings not found: $OFFSITE_ENV_FILE" >&2
        return 1
    fi
    if [[ ! -s "$OFFSITE_PASSWORD_FILE" ]]; then
        echo "Repository password file missing: $OFFSITE_PASSWORD_FILE (run: ./offsite-backup.sh setup)" >&2
        return 1
    fi
    local key value
    while IFS='=' read -r key value || [[ -n "$key" ]]; do
        value="${value%$'\r'}"
        if [[ "$value" == \"*\" || "$value" == \'*\' ]]; then
            value="${value:1:${#value}-2}"
        fi
        case "$key" in
            RESTIC_REPOSITORY | AWS_ACCESS_KEY_ID | AWS_SECRET_ACCESS_KEY | ALERT_EMAIL | OFFSITE_TIMEZONE)
                export "$key=$value" ;;
        esac
    done < "$OFFSITE_ENV_FILE"

    if [[ -z "${RESTIC_REPOSITORY:-}" ]]; then
        echo "RESTIC_REPOSITORY is not set in $OFFSITE_ENV_FILE" >&2
        return 1
    fi
    if [[ "$RESTIC_REPOSITORY" == s3:* && (-z "${AWS_ACCESS_KEY_ID:-}" || -z "${AWS_SECRET_ACCESS_KEY:-}") ]]; then
        echo "AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY must be set in $OFFSITE_ENV_FILE" >&2
        return 1
    fi
    export RESTIC_PASSWORD_FILE="$OFFSITE_PASSWORD_FILE"
    export RESTIC_CACHE_DIR="$OFFSITE_STATE/cache"
}

# Email the administrator through the app container's mail relay. Never fails the caller.
send_offsite_alert() {
    local subject="$1" body="$2"
    local args=(--subject "$subject")
    if [[ -n "${ALERT_EMAIL:-}" ]]; then
        args+=(--to "$ALERT_EMAIL")
    fi
    if ! (cd "$HOAKIT_CODE_PATH" && printf '%s\n' "$body" |
        docker compose -f docker-compose.prod.yml exec -T -u www-data web \
            php docs_factory/utilities/send_alert_cli.php "${args[@]}"); then
        echo "Alert email could not be sent." >&2
    fi
}
