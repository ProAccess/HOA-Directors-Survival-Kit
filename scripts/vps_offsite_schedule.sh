#!/usr/bin/env bash
# Sourced by vps_offsite_setup.sh.

install_offsite_schedule() {
    local script_dir="$1" log="$2" timezone="$3" unit_dir="$4" cron_dir="$5"
    local cron="$cron_dir/hoakit-offsite-backup" cron_job

    if [[ ! "$timezone" =~ ^[A-Za-z0-9_+-]+(/[A-Za-z0-9_+-]+)*$ ]] ||
        [[ ! -f "/usr/share/zoneinfo/$timezone" ]]; then
        echo "Invalid backup timezone: $timezone" >&2
        return 1
    fi
    if [[ ! "$script_dir" =~ ^/[A-Za-z0-9_./-]+$ || ! "$log" =~ ^/[A-Za-z0-9_./-]+$ ]]; then
        echo "Backup script and log paths must be absolute paths without spaces or special characters." >&2
        return 1
    fi
    if [[ -e "$cron" ]]; then
        cron_job=$(grep -Ev '^[[:space:]]*(#|$)' "$cron" || true)
        if [[ "$cron_job" != "30 2 * * * root $script_dir/vps_offsite_backup.sh >> $log 2>&1" ]]; then
            echo "Existing backup cron job has been customized; review $cron before migrating it." >&2
            return 1
        fi
    fi

    cat > "$unit_dir/hoakit-offsite-backup.service" <<UNIT || return 1
[Unit]
Description=HOA Kit off-site backup

[Service]
Type=oneshot
ExecStart=$script_dir/vps_offsite_backup.sh
StandardOutput=append:$log
StandardError=inherit
UNIT
    {
        cat <<UNIT
[Unit]
Description=HOA Kit off-site backup

[Timer]
OnCalendar=*-*-* 02:30:00 $timezone
UNIT
        if [[ "$timezone" == "America/Los_Angeles" ]]; then
            echo 'OnCalendar=Sun *-03-08..14 03:00:00 America/Los_Angeles'
        fi
        cat <<'UNIT'
Persistent=true

[Install]
WantedBy=timers.target
UNIT
    } > "$unit_dir/hoakit-offsite-backup.timer" || return 1
    chmod 644 "$unit_dir/hoakit-offsite-backup.service" "$unit_dir/hoakit-offsite-backup.timer" || return 1
    systemd-analyze verify "$unit_dir/hoakit-offsite-backup.service" "$unit_dir/hoakit-offsite-backup.timer" || return 1
    systemctl daemon-reload || return 1
    systemctl enable --now hoakit-offsite-backup.timer || return 1
    systemctl is-active --quiet hoakit-offsite-backup.timer || return 1
    if [[ -e "$cron" ]]; then
        rm "$cron" || return 1
    fi
    echo "Nightly job: hoakit-offsite-backup.timer (2:30 a.m. $timezone)"
}
