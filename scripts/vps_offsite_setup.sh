#!/usr/bin/env bash
# Runs ON THE SERVER, as root, via ./offsite-backup.sh setup. Safe to re-run.
#
# 1. Installs restic (Ubuntu package).
# 2. Creates the repository password file if it doesn't exist. It is never printed.
# 3. Creates the repository in the bucket if it isn't there yet.
# 4. Installs the nightly systemd timer (2:30 a.m. configured time) and log rotation.
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
source "$here/vps_offsite_lib.sh"
source "$here/vps_offsite_schedule.sh"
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

timezone="${OFFSITE_TIMEZONE:-$(timedatectl show -p Timezone --value)}"
install_offsite_schedule "$here" "$OFFSITE_LOG" "$timezone" /etc/systemd/system /etc/cron.d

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
