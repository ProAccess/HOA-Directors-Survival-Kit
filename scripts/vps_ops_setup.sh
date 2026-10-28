#!/usr/bin/env bash
# Runs ON THE SERVER, as root, via ./server-ops.sh setup. Safe to re-run.
#
# Installs the job service behind the Site Administration dashboard's backup, restore,
# and error panels (scripts/vps_ops_agent.py):
#   /var/lib/hoakit-ops/requests/   the web app drops requests here (owned by the web user)
#   /var/lib/hoakit-ops/status/     results and status the web app reads (root-owned)
#   /var/lib/hoakit-ops/work/       scratch space for restores (root-owned)
#   hoakit-ops.path/.service        runs queued requests as soon as they arrive
#   hoakit-ops-status.timer         refreshes status and recent errors hourly
#   hoakit-housekeeping.timer       queues the daily cleanup (docs_factory/utilities/housekeeping.php)
# docker-compose.prod.yml mounts /var/lib/hoakit-ops into the app container at
# /var/hoakit-ops (outside the web root); the app is restarted once to pick it up.
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CODE_PATH="$(dirname "$here")"
OPS_DIR="${HOAKIT_OPS_DIR:-/var/lib/hoakit-ops}"
WEB_OWNER="${HOAKIT_WEB_OWNER:-33:33}"

if [[ "${OPS_SKIP_SYSTEM:-}" != "1" && $EUID -ne 0 ]]; then
    echo "Run as root." >&2
    exit 1
fi
if ! grep -q '/var/hoakit-ops' "$CODE_PATH/docker-compose.prod.yml"; then
    echo "The server's docker-compose.prod.yml has no dashboard mount yet. Run ./deploy.sh --live first." >&2
    exit 1
fi

mkdir -p "$OPS_DIR/requests" "$OPS_DIR/status/jobs" "$OPS_DIR/work"
chmod 755 "$OPS_DIR" "$OPS_DIR/status" "$OPS_DIR/status/jobs"
chmod 711 "$OPS_DIR/work" # Restore staging folders inside are handed to the web user
chmod 700 "$OPS_DIR/requests"
if [[ "${OPS_SKIP_SYSTEM:-}" != "1" ]]; then
    chown root:root "$OPS_DIR" "$OPS_DIR/status" "$OPS_DIR/status/jobs" "$OPS_DIR/work"
    chown "$WEB_OWNER" "$OPS_DIR/requests"
fi
echo "Job folders ready in $OPS_DIR"

if [[ "${OPS_SKIP_SYSTEM:-}" == "1" ]]; then
    exit 0
fi

agent="$here/vps_ops_agent.py"
cat > /etc/systemd/system/hoakit-ops.path <<UNIT
[Unit]
Description=HOA Kit dashboard job queue

[Path]
DirectoryNotEmpty=$OPS_DIR/requests
Unit=hoakit-ops.service

[Install]
WantedBy=multi-user.target
UNIT
cat > /etc/systemd/system/hoakit-ops.service <<UNIT
[Unit]
Description=HOA Kit dashboard jobs (backups, restores, status)

[Service]
Type=oneshot
ExecStart=/usr/bin/python3 $agent process
TimeoutStartSec=6h
Nice=10
UNIT
cat > /etc/systemd/system/hoakit-ops-status.service <<UNIT
[Unit]
Description=HOA Kit dashboard status refresh

[Service]
Type=oneshot
ExecStart=/usr/bin/python3 $agent status
Nice=10
UNIT
cat > /etc/systemd/system/hoakit-ops-status.timer <<UNIT
[Unit]
Description=Refresh HOA Kit dashboard status hourly

[Timer]
OnCalendar=hourly
Persistent=true

[Install]
WantedBy=timers.target
UNIT
cat > /etc/systemd/system/hoakit-housekeeping.service <<UNIT
[Unit]
Description=Queue the HOA Kit daily cleanup

[Service]
Type=oneshot
ExecStart=/usr/bin/python3 $agent schedule housekeeping
UNIT
cat > /etc/systemd/system/hoakit-housekeeping.timer <<UNIT
[Unit]
Description=Daily HOA Kit cleanup of expired generated files

[Timer]
OnCalendar=*-*-* 03:15:00
Persistent=true

[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now hoakit-ops.path hoakit-ops-status.timer hoakit-housekeeping.timer >/dev/null
echo "Job service installed and running."

echo "Restarting the app to connect the dashboard to the job service..."
(cd "$CODE_PATH" && docker compose -f docker-compose.prod.yml up -d >/dev/null 2>&1)
if (cd "$CODE_PATH" && docker compose -f docker-compose.prod.yml exec -T -u www-data web test -w /var/hoakit-ops/requests); then
    echo "The dashboard can submit jobs."
else
    echo "The app can't write to /var/hoakit-ops/requests. Check: docker compose -f docker-compose.prod.yml logs web" >&2
    exit 1
fi

echo "Refreshing status..."
/usr/bin/python3 "$agent" status
echo "Dashboard status ready."
