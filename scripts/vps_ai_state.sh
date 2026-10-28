#!/usr/bin/env bash
# Runs ON THE SERVER, via deploy.sh. Safe to re-run.
#
# Prepares HOAKIT_DATA_ROOT/ai_state, the web user's own folder for what the app learns and
# tracks about AI calls (call calibration, batch spend ledgers, account status). The app
# reads it at AI_STATE_DIR (docker-compose.prod.yml), so deploys never overwrite it, and
# backups include it with the rest of the data root. The first time, it starts from the
# calibration deployed with the code, so tuning continues from there.
#
# Usage: vps_ai_state.sh <code path> <data root> <web owner uid:gid>
set -euo pipefail

CODE_PATH="${1%/}"
DATA_ROOT="${2%/}"
WEB_OWNER="$3"
dir="$DATA_ROOT/ai_state"

if [[ ! -d "$dir" ]]; then
    mkdir -p "$dir"
    seed="$CODE_PATH/docs_factory/gendocs/legal_packages/cache/extraction_calibration.json"
    if [[ -f "$seed" ]]; then
        cp "$seed" "$dir/extraction_calibration.json"
        echo "  ai_state: created, starting from the deployed calibration"
    else
        echo "  ai_state: created"
    fi
fi
# -h: change links themselves, never what they point to
chown -h -R "$WEB_OWNER" "$dir"
chmod 750 "$dir"
