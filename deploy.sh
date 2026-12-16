#!/usr/bin/env bash
set -euo pipefail

# Deploy HOA Directors' Survival Kit code to the VPS.
#
#   ./deploy.sh --dry-run                Preview the code sync; changes nothing.
#   ./deploy.sh --live [--yes]           Back up server data and database, sync code,
#                                        apply database migrations, check the site.
#   ./deploy.sh --relocate-data [--yes]  One time: move runtime data out of the code
#                                        tree into HOAKIT_DATA_ROOT on the server.
#
# --yes skips the confirmation prompt. Settings (host, paths, backup retention) are in
# scripts/deploy_common.sh and can be overridden through the environment, e.g.
#   DEPLOY_HOST=root@203.0.113.10 ./deploy.sh --dry-run
#
# Code moves to the server through this script. Runtime data (userfiles, publications,
# authorfiles) never does: it is excluded from the sync and, once relocated, lives
# outside the synced folder. Templates reach the catalog through ./deploy-template.sh.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy_common.sh
source "$SCRIPT_DIR/scripts/deploy_common.sh"

EXCLUDE_FILE="${SCRIPT_DIR}/deploy-exclude.txt"
SRC_DIR="${SCRIPT_DIR}/"
MODE="${1:-}"
if [[ "${2:-}" == "--yes" ]]; then
    ASSUME_YES=1
fi

if [[ "$MODE" != "--dry-run" && "$MODE" != "--live" && "$MODE" != "--relocate-data" ]]; then
    echo "Usage: $0 --dry-run | --live [--yes] | --relocate-data [--yes]" >&2
    exit 1
fi

# Refuse to run unless every runtime data folder is excluded from the sync, so an
# edited exclude file can never let --delete reach server data.
if [[ ! -f "$EXCLUDE_FILE" ]]; then
    echo "Error: exclude file not found: ${EXCLUDE_FILE}" >&2
    exit 1
fi
for dir in $DATA_DIRS; do
    if ! grep -qxF "docs_factory/$dir/" "$EXCLUDE_FILE"; then
        echo "Error: deploy-exclude.txt must contain the line 'docs_factory/$dir/' (server runtime data)." >&2
        exit 1
    fi
done

start_deploy_connection
RSYNC_BASE=(rsync -az --delete --exclude-from="${EXCLUDE_FILE}" -e "$(rsync_ssh)"
    --rsync-path="$(rsync_receiver)")

preview_sync() {
    "${RSYNC_BASE[@]}" -n --itemize-changes "${SRC_DIR}" "${DEPLOY_HOST}:${DEPLOY_PATH}"
}

check_site() {
    if remote "curl -fsS -o /dev/null http://127.0.0.1/index.php"; then
        echo "Site responds."
    else
        echo "WARNING: the site did not respond. Check: docker compose -f docker-compose.prod.yml logs web" >&2
        return 1
    fi
}

if [[ "$MODE" == "--dry-run" ]]; then
    echo "DRY RUN: code sync to ${DEPLOY_HOST}:${DEPLOY_PATH} (nothing is changed)"
    output=$(preview_sync)
    printf '%s\n' "$output"
    echo
    print_deletions "$output"
    exit 0
fi

if [[ "$MODE" == "--relocate-data" ]]; then
    echo "One-time move of runtime data on ${DEPLOY_HOST}:"
    echo "  ${DEPLOY_PATH}docs_factory/{${DATA_DIRS// /,}} -> ${HOAKIT_DATA_ROOT}/"
    echo "The app is stopped for a moment while folders move, then restarted."
    confirm "Move runtime data now?" || { echo "Cancelled."; exit 1; }
    remote_backup "pre-relocation"
    remote_script "$SCRIPT_DIR/scripts/vps_ai_state.sh" "$DEPLOY_PATH" "$HOAKIT_DATA_ROOT" "$HOAKIT_WEB_OWNER"
    remote_script "$SCRIPT_DIR/scripts/vps_relocate_data.sh" "$DEPLOY_PATH" "$HOAKIT_DATA_ROOT" "$HOAKIT_WEB_OWNER"
    check_site
    exit 0
fi

# --live
echo "Checking what a deploy to ${DEPLOY_HOST}:${DEPLOY_PATH} would change..."
output=$(preview_sync)
changes=$(printf '%s\n' "$output" | grep -c '^[<>c*]' || true)
echo "$changes file(s) to update or delete."
print_deletions "$output"
confirm "Deploy code to ${DEPLOY_HOST}?" || { echo "Cancelled."; exit 1; }

remote_backup "pre-deploy"

echo "Syncing code..."
"${RSYNC_BASE[@]}" "${SRC_DIR}" "${DEPLOY_HOST}:${DEPLOY_PATH}"

# rsync preserves the local dev machine's file modes (often 700/600 from a
# restrictive umask); the container bind-mounts this tree directly, so fix
# perms on every deploy or Apache gets AH00529 "ensure it is executable".
echo "Fixing permissions..."
remote "find $(printf '%q' "$DEPLOY_PATH") -name '.env*' -type f -exec chmod 600 {} + && find $(printf '%q' "$DEPLOY_PATH") ! -name '.env*' -exec chmod a+rX {} +"

# The server's own AI state folder must exist before the app is next (re)started
remote_script "$SCRIPT_DIR/scripts/vps_ai_state.sh" "$DEPLOY_PATH" "$HOAKIT_DATA_ROOT" "$HOAKIT_WEB_OWNER"

if ! running_services=$(remote_compose ps --status running --services); then
    echo "Could not check the app container over SSH. Code was synced, but migrations and final checks were not run." >&2
    exit 1
fi
if ! grep -qx web <<<"$running_services"; then
    echo "The app container is not running, so migrations were not applied. On a new server" >&2
    echo "this is expected: start the app (see Day-One Setup), then run ./deploy.sh --live again." >&2
    exit 1
fi
echo "Regenerating Composer autoloader..."
if ! remote_compose exec -T web composer dump-autoload --no-dev --optimize --no-interaction; then
    echo "Composer autoloader regeneration FAILED. Code was synced, but migrations and final checks were not run." >&2
    exit 1
fi
echo "Applying database migrations..."
if ! remote_compose exec -T web php migrate.php apply; then
    echo "Migrations FAILED. The code is deployed; fix the migration and run:" >&2
    echo "  From an appropriately privileged shell on ${DEPLOY_HOST}:" >&2
    echo "  cd $(printf '%q' "$DEPLOY_PATH") && ${COMPOSE_CMD} exec web php migrate.php apply" >&2
    exit 1
fi

check_site

# Build a sample document in each format, as a member's publish would (as the web user,
# without HOME), so a template or toolchain problem shows up now rather than for a member.
echo "Checking document conversion (PDF, web page, Word)..."
if ! remote_compose exec -T -u www-data web env -u HOME php docs_factory/utilities/render_check.php; then
    echo "WARNING: the code is deployed, but the conversion check above failed: members can't create" >&2
    echo "documents in that format until it's fixed. See Troubleshooting in the Server Deployment" >&2
    echo "Technical Reference." >&2
    exit 1
fi

offsite=$(remote "cat $(printf '%q' "$HOAKIT_OFFSITE_STATE/last-result") 2>/dev/null" || true)
echo "Last off-site backup: ${offsite:-not set up (see ./offsite-backup.sh)}"
echo "Deploy complete."
