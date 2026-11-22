#!/usr/bin/env bash
set -euo pipefail

# Promote a locally developed template to the VPS catalog.
#
#   ./deploy-template.sh <TemplateFolder> [--author ID] [--source-only] [--dry-run] [--yes]
#
# Example: ./deploy-template.sh Directors_Handbook
#
# --source-only syncs the template's files without packaging or catalog submission;
# use it for internal templates that must not appear in the catalog, such as
# HOA_Directors_Survival_Kit (the Authors and Administrators Guides).
#
# 1. Backs up server data and the database.
# 2. Syncs ONLY docs_factory/authorfiles/<ID>/templates/<TemplateFolder>/ to the server,
#    mirroring it (files removed locally are removed from that one folder on the server).
#    Its package folder and ZIP are not synced; the server builds its own.
# 3. On the server, packages the template and submits it to the catalog with the same
#    validation as Package & Publish. Existing catalog entries keep their pub_id and
#    administrator visibility and author withdrawal. Nothing else in authorfiles, publications, or userfiles
#    is touched.
#
# Settings are in scripts/deploy_common.sh. The default author is 1.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=scripts/deploy_common.sh
source "$SCRIPT_DIR/scripts/deploy_common.sh"

usage() {
    echo "Usage: $0 <TemplateFolder> [--author ID] [--source-only] [--dry-run] [--yes]" >&2
    exit 1
}

TEMPLATE=""
AUTHOR="1"
DRY_RUN=0
SOURCE_ONLY=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --author) AUTHOR="${2:-}"; shift 2 ;;
        --dry-run) DRY_RUN=1; shift ;;
        --source-only) SOURCE_ONLY=1; shift ;;
        --yes) ASSUME_YES=1; shift ;;
        -*) usage ;;
        *) [[ -z "$TEMPLATE" ]] || usage; TEMPLATE="$1"; shift ;;
    esac
done

if [[ -z "$TEMPLATE" || "$TEMPLATE" == */* || "$TEMPLATE" == .* ]]; then
    usage
fi
if [[ ! "$AUTHOR" =~ ^[0-9]+$ ]]; then
    echo "Error: --author must be a numeric author id." >&2
    exit 1
fi

SOURCE="$SCRIPT_DIR/docs_factory/authorfiles/$AUTHOR/templates/$TEMPLATE"
if [[ ! -d "$SOURCE" ]]; then
    echo "Error: template folder not found: $SOURCE" >&2
    exit 1
fi
if [[ ! -f "$SOURCE/_publications.json" ]]; then
    echo "Error: $TEMPLATE has no _publications.json manifest." >&2
    exit 1
fi
# Internal templates never go to the catalog; stop before backing up or syncing.
if [[ "$SOURCE_ONLY" != "1" ]] && command -v python3 >/dev/null 2>&1 && python3 - "$SOURCE/_publications.json" <<'PY'
import json, sys
publications = json.load(open(sys.argv[1])).get("publications", [])
sys.exit(0 if publications and all(p.get("type") == "internal" for p in publications) else 1)
PY
then
    echo "Error: $TEMPLATE is marked internal in _publications.json, so it isn't submitted to the catalog." >&2
    echo "To update its files on the server: $0 $TEMPLATE --source-only" >&2
    exit 1
fi

# Before relocation the server's data is still inside the code tree.
start_deploy_connection
AUTHORFILES_ROOT=$(remote "if [ -d $(printf '%q' "$HOAKIT_DATA_ROOT/authorfiles") ]; then echo $(printf '%q' "$HOAKIT_DATA_ROOT/authorfiles"); else echo $(printf '%q' "${DEPLOY_PATH}docs_factory/authorfiles"); fi")
TARGET="$AUTHORFILES_ROOT/$AUTHOR/templates/$TEMPLATE"

RSYNC_TEMPLATE=(rsync -az --delete -e "$(rsync_ssh)"
    --exclude="/${AUTHOR}_${TEMPLATE}/"
    --exclude="/${AUTHOR}_${TEMPLATE}*.zip"
    --exclude=".DS_Store")

echo "Template $TEMPLATE (author $AUTHOR) -> ${DEPLOY_HOST}:$TARGET"
TEMPLATES_PARENT="$AUTHORFILES_ROOT/$AUTHOR/templates"
if ! remote "test -d $(printf '%q' "$TEMPLATES_PARENT")"; then
    if [[ "$DRY_RUN" == "1" ]]; then
        echo "DRY RUN: $TEMPLATES_PARENT does not exist yet; the whole template folder would be copied."
        exit 0
    fi
    remote "mkdir -p $(printf '%q' "$TEMPLATES_PARENT")"
fi
output=$("${RSYNC_TEMPLATE[@]}" --rsync-path="$(rsync_receiver)" -n --itemize-changes "$SOURCE/" "${DEPLOY_HOST}:$TARGET/")
if [[ "$DRY_RUN" == "1" ]]; then
    echo "DRY RUN (nothing is changed):"
    printf '%s\n' "$output"
    echo
    print_deletions "$output"
    exit 0
fi

print_deletions "$output"
if [[ "$SOURCE_ONLY" == "1" ]]; then
    prompt="Sync $TEMPLATE's files to ${DEPLOY_HOST} (no catalog submission)?"
else
    prompt="Sync $TEMPLATE and submit it to the catalog on ${DEPLOY_HOST}?"
fi
confirm "$prompt" || { echo "Cancelled."; exit 1; }

remote_backup "pre-template-$TEMPLATE"

echo "Syncing template source..."
# This includes --source-only: submission validation alone is too late to freeze rsync.
# Run the receiver itself inside the container under the application's writer lock.
RSYNC_RECEIVER="cd $(printf '%q' "$DEPLOY_PATH") && $COMPOSE_CMD$(quote_args exec -T -u www-data web php docs_factory/utilities/catalog_rsync_cli.php "$AUTHOR" "$TEMPLATE")"
if [[ "$DEPLOY_SUDO" == "1" ]]; then
    RSYNC_RECEIVER="sudo -n docker compose --project-directory $(printf '%q' "$DEPLOY_PATH") -f $(printf '%q' "${DEPLOY_PATH}docker-compose.prod.yml")$(quote_args exec -T -u www-data web php docs_factory/utilities/catalog_rsync_cli.php "$AUTHOR" "$TEMPLATE")"
fi
"${RSYNC_TEMPLATE[@]}" --rsync-path="$RSYNC_RECEIVER" "$SOURCE/" "${DEPLOY_HOST}:$TARGET/"
# The app runs as www-data; it writes the package folder and ZIP into this folder.
remote "chown -R $HOAKIT_WEB_OWNER $(printf '%q' "$TARGET") && chmod -R u+rwX,go+rX $(printf '%q' "$TARGET")"

if [[ "$SOURCE_ONLY" == "1" ]]; then
    echo "Template files synced (no catalog submission)."
    exit 0
fi

echo "Packaging and submitting to the catalog..."
remote_compose exec -T -u www-data web php docs_factory/utilities/submit_template_cli.php --author "$AUTHOR" --template "$TEMPLATE"
echo "Template promotion complete."
