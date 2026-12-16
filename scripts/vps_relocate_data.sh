#!/usr/bin/env bash
# Runs ON THE SERVER (streamed over ssh by `deploy.sh --relocate-data`), once.
# Moves runtime data out of the deployed code tree into <data_root>, where
# docker-compose.prod.yml mounts it back at the same container paths.
#
#   vps_relocate_data.sh <code_path> <data_root> <web_owner uid:gid>
#
# Safe to re-run: folders already in <data_root> are left alone. Stops without
# changing anything if a folder has files in BOTH places.
set -euo pipefail

CODE_PATH="${1%/}"
DATA_ROOT="${2%/}"
WEB_OWNER="$3"
DATA_DIRS="userfiles publications authorfiles"

cd "$CODE_PATH"
if ! grep -q 'HOAKIT_DATA_ROOT' docker-compose.prod.yml; then
    echo "The server's docker-compose.prod.yml has no data mounts yet. Run ./deploy.sh --live first." >&2
    exit 1
fi

has_files() {
    [[ -d "$1" && -n "$(ls -A "$1")" ]]
}

# Plan every folder before changing anything.
to_move=""
for dir in $DATA_DIRS; do
    in_code="$CODE_PATH/docs_factory/$dir"
    in_data="$DATA_ROOT/$dir"
    if [[ -d "$in_data" ]]; then
        if has_files "$in_code"; then
            echo "Both $in_code and $in_data contain files. Resolve this by hand; nothing was changed." >&2
            exit 1
        fi
        echo "  $dir: already in $in_data"
    elif has_files "$in_code"; then
        echo "  $dir: will move to $in_data"
        to_move="$to_move $dir"
    else
        echo "  $dir: will create an empty $in_data"
    fi
done

echo "Stopping the app while data moves..."
docker compose -f docker-compose.prod.yml stop web

mkdir -p "$DATA_ROOT"
chmod 755 "$DATA_ROOT"
for dir in $to_move; do
    mv "$CODE_PATH/docs_factory/$dir" "$DATA_ROOT/$dir"
done
for dir in $DATA_DIRS; do
    if [[ ! -d "$DATA_ROOT/$dir" ]]; then
        mkdir "$DATA_ROOT/$dir"
        chown "$WEB_OWNER" "$DATA_ROOT/$dir"
    fi
    # Empty mount point inside the code tree
    mkdir -p "$CODE_PATH/docs_factory/$dir"
done

echo "Starting the app with data mounted from $DATA_ROOT..."
docker compose -f docker-compose.prod.yml up -d

# Confirm the container sees each data folder through its mount.
for dir in $DATA_DIRS; do
    marker=".hoakit-mount-check-$$"
    touch "$DATA_ROOT/$dir/$marker"
    seen=0
    for attempt in 1 2 3 4 5 6 7 8 9 10; do
        if docker compose -f docker-compose.prod.yml exec -T web test -f "/var/www/html/docs_factory/$dir/$marker"; then
            seen=1
            break
        fi
        sleep 3
    done
    rm -f "$DATA_ROOT/$dir/$marker"
    if [[ $seen -ne 1 ]]; then
        echo "The container does not see $DATA_ROOT/$dir. Check: docker compose -f docker-compose.prod.yml logs web" >&2
        exit 1
    fi
    echo "  $dir: mounted from $DATA_ROOT/$dir"
done
echo "Runtime data now lives in $DATA_ROOT."
