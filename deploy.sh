#!/usr/bin/env bash
set -euo pipefail

# Deploy HOA Directors' Survival Kit to VPS using rsync.
# Usage:
#   ./deploy.sh --dry-run
#   ./deploy.sh --live
# Optional:
#   DEPLOY_HOST=root@104.250.109.41 DEPLOY_PATH=/var/www/html ./deploy.sh --dry-run

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
EXCLUDE_FILE="${SCRIPT_DIR}/deploy-exclude.txt"
SRC_DIR="${SCRIPT_DIR}/"
DEPLOY_HOST="${DEPLOY_HOST:-root@104.250.109.41}"
DEPLOY_PATH="${DEPLOY_PATH:-/var/www/html/}"

if [[ ! -f "${EXCLUDE_FILE}" ]]; then
  echo "Error: exclude file not found: ${EXCLUDE_FILE}" >&2
  exit 1
fi

if [[ "${1:-}" != "--dry-run" && "${1:-}" != "--live" ]]; then
  echo "Usage: $0 --dry-run | --live" >&2
  exit 1
fi

RSYNC_BASE=(rsync -avz --delete --exclude-from="${EXCLUDE_FILE}")

if [[ "$1" == "--dry-run" ]]; then
  echo "Running DRY RUN deploy to ${DEPLOY_HOST}:${DEPLOY_PATH}"
  "${RSYNC_BASE[@]}" -n "${SRC_DIR}" "${DEPLOY_HOST}:${DEPLOY_PATH}"
  exit 0
fi

echo "Running LIVE deploy to ${DEPLOY_HOST}:${DEPLOY_PATH}"
"${RSYNC_BASE[@]}" "${SRC_DIR}" "${DEPLOY_HOST}:${DEPLOY_PATH}"

# rsync preserves the local dev machine's file modes (often 700/600 from a
# restrictive umask); the container bind-mounts this tree directly, so fix
# perms on every deploy or Apache gets AH00529 "ensure it is executable".
echo "Fixing permissions on ${DEPLOY_HOST}:${DEPLOY_PATH}"
ssh "${DEPLOY_HOST}" "find '${DEPLOY_PATH}' -name '.env*' -type f -exec chmod 600 {} + && find '${DEPLOY_PATH}' ! -name '.env*' -exec chmod a+rX {} +"

echo "Deploy complete."
