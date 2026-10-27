#!/usr/bin/env bash
# Runs ON THE SERVER, as root, via ./offsite-backup.sh setup. Safe to re-run.
#
# 1. Installs restic (Ubuntu package).
# 2. Creates the repository password file if it doesn't exist. It is never printed.
# 3. Creates the repository in the bucket if it isn't there yet.
# 4. Installs the nightly cron job (2:30 a.m. server time) and log rotation.
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$here/vps_offsite_lib.sh"
umask 077

if [[ "${OFFSITE_SKIP_SYSTEM:-}" != "1" && $EUID -ne 0 ]]; then
    echo "Run as root." >&2
    exit 1
fi

if ! command -v restic >/dev/null 2>&1; then
    echo "Installing restic..."
    apt-get update -q >/dev/null
    DEBIAN_FRONTEND=noninteractive apt-get install -y -q restic >/dev/null
fi
echo "restic: $(restic version)"

if [[ ! -s "$OFFSITE_PASSWORD_FILE" ]]; then
    (umask 077 && openssl rand -base64 33 | tr -d '\n' > "$OFFSITE_PASSWORD_FILE")
    echo "Created the repository password file: $OFFSITE_PASSWORD_FILE"
fi
chmod 600 "$OFFSITE_PASSWORD_FILE"

mkdir -p "$OFFSITE_STATE"
chmod 700 "$OFFSITE_STATE"
load_offsite_env

if output=$(restic cat config 2>&1 >/dev/null); then
    echo "Repository: already set up at $RESTIC_REPOSITORY"
elif grep -qi "wrong password" <<<"$output"; then
    echo "A repository already exists at $RESTIC_REPOSITORY, but the password file doesn't open it." >&2
    echo "Restore the original password into $OFFSITE_PASSWORD_FILE; nothing was changed." >&2
    exit 1
else
    echo "Creating the repository at $RESTIC_REPOSITORY..."
    restic init
fi

if [[ "${OFFSITE_SKIP_SYSTEM:-}" == "1" ]]; then
    exit 0
fi

cron_file=/etc/cron.d/hoakit-offsite-backup
cat > "$cron_file.new" <<CRON
# Nightly off-site backup of HOA Kit data and database (./offsite-backup.sh setup)
30 2 * * * root $here/vps_offsite_backup.sh >> $OFFSITE_LOG 2>&1
CRON
chmod 644 "$cron_file.new"
mv "$cron_file.new" "$cron_file"

cat > /etc/logrotate.d/hoakit-offsite-backup <<ROTATE
$OFFSITE_LOG {
    weekly
    rotate 8
    compress
    missingok
    notifempty
}
ROTATE
chmod 644 /etc/logrotate.d/hoakit-offsite-backup
echo "Nightly job: $cron_file (2:30 a.m. $(cat /etc/timezone 2>/dev/null || date +%Z))"
