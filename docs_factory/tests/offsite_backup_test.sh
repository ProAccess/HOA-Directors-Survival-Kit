#!/usr/bin/env bash
# Exercises the off-site backup scripts end to end with a real restic (0.16.4, the
# server's version) against a local repository in a sandbox. Fake mysqldump, docker
# (alert email), and flock stand in for the server's tools. Nothing touches the
# network apart from a one-time restic download into a temporary cache folder.
#
#   bash docs_factory/tests/offsite_backup_test.sh
set -euo pipefail

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
SANDBOX="$(mktemp -d)"
trap 'rm -rf "$SANDBOX"' EXIT
pass=0
ok() { echo "PASS $1"; pass=$((pass + 1)); }
fail() { echo "FAIL $1" >&2; exit 1; }
check() { if eval "$1"; then ok "$2"; else fail "$2"; fi; }

# --- restic ------------------------------------------------------------------------------
RESTIC_VERSION=0.16.4
TOOLS="${TMPDIR:-/tmp}/hoakit-test-tools"
FAKE="$SANDBOX/bin"
mkdir -p "$FAKE" "$TOOLS"
if [[ "$(restic version 2>/dev/null)" == "restic $RESTIC_VERSION "* ]]; then
    ln -s "$(command -v restic)" "$FAKE/restic"
else
    case "$(uname -s)-$(uname -m)" in
        Darwin-arm64) platform=darwin_arm64 ;;
        Darwin-x86_64) platform=darwin_amd64 ;;
        Linux-x86_64) platform=linux_amd64 ;;
        Linux-aarch64) platform=linux_arm64 ;;
        *) echo "No restic build for $(uname -sm)" >&2; exit 1 ;;
    esac
    binary="$TOOLS/restic_${RESTIC_VERSION}_$platform"
    if [[ ! -x "$binary" ]]; then
        curl -fsSL "https://github.com/restic/restic/releases/download/v$RESTIC_VERSION/restic_${RESTIC_VERSION}_$platform.bz2" |
            bunzip2 > "$binary.partial"
        chmod +x "$binary.partial"
        mv "$binary.partial" "$binary"
    fi
    ln -s "$binary" "$FAKE/restic"
fi

# --- Sandbox server ------------------------------------------------------------------------
CODE="$SANDBOX/www"
DATA="$SANDBOX/data"
STATE="$SANDBOX/state"
mkdir -p "$CODE/scripts" "$DATA/userfiles/assoc9" "$DATA/publications/authors/2" "$DATA/authorfiles/1"
cp "$REPO"/scripts/vps_db_dump_lib.sh "$REPO"/scripts/vps_offsite_*.sh "$CODE/scripts/"
printf 'DB_NAME=hoa_kit\nDB_USER=hoa_user\nDB_PASSWORD=secret\n' > "$CODE/.env"
echo "member document" > "$DATA/userfiles/assoc9/doc.md"
echo "other author" > "$DATA/publications/authors/2/Other.md"
head -c 200000 /dev/urandom > "$DATA/authorfiles/1/cover.jpg"

export FAKE_LOG="$SANDBOX/calls.log" PATH="$FAKE:$PATH"
cat > "$FAKE/mysqldump" <<'SH'
#!/bin/bash
[[ -z "${FAKE_DUMP_FAIL:-}" ]] || { echo "mysqldump: Access denied" >&2; exit 2; }
printf -- '-- MySQL dump\nCREATE TABLE `publications` (id int);\nCREATE TABLE `users` (id int);\n-- Dump completed\n'
SH
cat > "$FAKE/docker" <<'SH'
#!/bin/bash
echo "docker: $*" >> "$FAKE_LOG"
cat > "$(dirname "$FAKE_LOG")/alert_body"
SH
printf '#!/bin/bash\n[[ -z "${FAKE_LOCKED:-}" ]]\n' > "$FAKE/flock"
chmod +x "$FAKE"/*

export HOAKIT_CODE_PATH="$CODE" HOAKIT_DATA_ROOT="$DATA" OFFSITE_STATE="$STATE" \
    OFFSITE_ENV_FILE="$SANDBOX/offsite.env" OFFSITE_PASSWORD_FILE="$SANDBOX/restic-password" \
    OFFSITE_LOG="$SANDBOX/offsite.log"
cat > "$OFFSITE_ENV_FILE" <<ENV
RESTIC_REPOSITORY="$SANDBOX/repo"
ALERT_EMAIL=alerts@example.test
OFFSITE_TIMEZONE=America/Los_Angeles
UNRELATED_KEY=\$(touch $SANDBOX/executed)
ENV

backup() { "$CODE/scripts/vps_offsite_backup.sh" > "$SANDBOX/run.out" 2>&1; }
admin() { "$CODE/scripts/vps_offsite_admin.sh" "$@" 2>&1; }
snapshot_count() { RESTIC_PASSWORD_FILE="$OFFSITE_PASSWORD_FILE" RESTIC_REPOSITORY="$SANDBOX/repo" \
    restic snapshots --json --no-cache | grep -o '"short_id"' | wc -l | tr -d ' '; }

echo "A: setup"
out=$(OFFSITE_SKIP_SYSTEM=1 "$CODE/scripts/vps_offsite_setup.sh" 2>&1)
check '[[ -s "$OFFSITE_PASSWORD_FILE" && "$(stat -f %Lp "$OFFSITE_PASSWORD_FILE" 2>/dev/null || stat -c %a "$OFFSITE_PASSWORD_FILE")" == 600 ]]' 'password file created, readable only by its owner'
check '! grep -qF "$(cat "$OFFSITE_PASSWORD_FILE")" <<<"$out"' 'setup never prints the password'
check 'grep -q "Creating the repository" <<<"$out" && [[ -f "$SANDBOX/repo/config" ]]' 'repository created'
check '[[ ! -e "$SANDBOX/executed" ]]' 'settings file is read as text, never executed'
check '(source "$CODE/scripts/vps_offsite_lib.sh"; load_offsite_env; [[ "$OFFSITE_TIMEZONE" == America/Los_Angeles ]])' 'configured timezone is loaded from the settings file'
password=$(cat "$OFFSITE_PASSWORD_FILE")
out=$(OFFSITE_SKIP_SYSTEM=1 "$CODE/scripts/vps_offsite_setup.sh" 2>&1)
check 'grep -q "already set up" <<<"$out" && [[ "$(cat "$OFFSITE_PASSWORD_FILE")" == "$password" ]]' 're-running setup keeps the password and repository'
printf 'not-the-password' > "$OFFSITE_PASSWORD_FILE"
if out=$(OFFSITE_SKIP_SYSTEM=1 "$CODE/scripts/vps_offsite_setup.sh" 2>&1); then fail 'wrong password refused'; fi
check 'grep -q "doesn.t open it" <<<"$out" && [[ -f "$SANDBOX/repo/config" ]]' 'wrong password is reported; the repository is not re-created'
printf '%s' "$password" > "$OFFSITE_PASSWORD_FILE"

echo
echo "A2: scheduling"
source "$CODE/scripts/vps_offsite_schedule.sh"
UNITS="$SANDBOX/units"
CRON="$SANDBOX/cron"
mkdir -p "$UNITS" "$CRON"
cat > "$FAKE/systemctl" <<'SH'
#!/bin/bash
echo "systemctl: $*" >> "$FAKE_LOG"
[[ -z "${FAKE_SYSTEMCTL_FAIL:-}" ]]
SH
cat > "$FAKE/systemd-analyze" <<'SH'
#!/bin/bash
echo "systemd-analyze: $*" >> "$FAKE_LOG"
SH
chmod +x "$FAKE/systemctl" "$FAKE/systemd-analyze"
printf '30 2 * * * root %s/vps_offsite_backup.sh >> %s 2>&1\n' "$CODE/scripts" "$OFFSITE_LOG" > "$CRON/hoakit-offsite-backup"
if FAKE_SYSTEMCTL_FAIL=1 install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" America/Los_Angeles "$UNITS" "$CRON"; then
    fail 'failed timer installation exits non-zero'
fi
check '[[ -f "$CRON/hoakit-offsite-backup" ]]' 'failed timer installation preserves the old schedule'
install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" America/Los_Angeles "$UNITS" "$CRON"
check '[[ ! -e "$CRON/hoakit-offsite-backup" ]] && grep -q "^OnCalendar=\\*-\\*-\\* 02:30:00 America/Los_Angeles$" "$UNITS/hoakit-offsite-backup.timer"' 'old cron migrated to Pacific timer'
check 'grep -q "^OnCalendar=Sun \\*-03-08..14 03:00:00 America/Los_Angeles$" "$UNITS/hoakit-offsite-backup.timer" && grep -q "^Persistent=true$" "$UNITS/hoakit-offsite-backup.timer"' 'spring clock change and missed runs are covered'
install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" America/Los_Angeles "$UNITS" "$CRON"
check '[[ ! -e "$CRON/hoakit-offsite-backup" ]] && [[ $(grep -c "^OnCalendar=" "$UNITS/hoakit-offsite-backup.timer") == 2 ]]' 'rerunning setup does not recreate cron or duplicate timer entries'
printf '0 4 * * * root custom-backup\n' > "$CRON/hoakit-offsite-backup"
if install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" America/Los_Angeles "$UNITS" "$CRON"; then
    fail 'custom cron job refused'
fi
check 'grep -q custom-backup "$CRON/hoakit-offsite-backup"' 'custom cron job is preserved for review'
rm "$CRON/hoakit-offsite-backup"
if install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" 'Invalid/Timezone' "$UNITS" "$CRON"; then
    fail 'invalid timezone refused'
fi
install_offsite_schedule "$CODE/scripts" "$OFFSITE_LOG" UTC "$UNITS" "$CRON"
check '[[ $(grep -c "^OnCalendar=" "$UNITS/hoakit-offsite-backup.timer") == 1 ]] && grep -q "02:30:00 UTC" "$UNITS/hoakit-offsite-backup.timer"' 'other timezones do not acquire the Pacific fallback'

echo
echo "B: nightly backup"
backup
check 'grep -q " OK " "$STATE/last-result" && [[ $(snapshot_count) == 1 ]]' 'backup succeeds and records OK'
check '[[ "$(stat -f %Lp "$STATE/database.sql" 2>/dev/null || stat -c %a "$STATE/database.sql")" == 600 ]] && grep -q "Dump completed" "$STATE/database.sql"' 'database dump is complete and private'
check 'grep -q "Applying Policy" "$SANDBOX/run.out"' 'retention policy applied'
size1=$(du -sk "$SANDBOX/repo" | cut -f1)
backup
size2=$(du -sk "$SANDBOX/repo" | cut -f1)
check '[[ $(snapshot_count) == 2 && $((size2 - size1)) -lt 50 ]]' 'unchanged data is stored only once'
OFFSITE_FORCE_CHECK=1 backup
check 'grep -q "no errors were found" "$SANDBOX/run.out"' 'weekly check verifies stored data'
check '! grep -q "^docker" "$FAKE_LOG" 2>/dev/null' 'no alert when backups succeed'

echo
echo "C: restore test and status"
out=$(admin verify)
check 'grep -q "identical to the live data" <<<"$out" && grep -q "2 tables" <<<"$out" && grep -q "Restore test passed" <<<"$out"' 'restore matches live data and the dump is complete'
check '[[ ! -e "$STATE/restore-test" ]]' 'restore scratch folder removed'
echo "edited after backup" >> "$DATA/userfiles/assoc9/doc.md"
out=$(admin verify)
check 'grep -q "assoc9/doc.md" <<<"$out" && grep -q "Restore test passed" <<<"$out"' 'files changed since the backup are listed, not failed'
out=$(admin status)
check 'grep -q "Last result: .* OK" <<<"$out" && grep -q "hoakit-vps" <<<"$out"' 'status shows the last result and snapshots'

echo
echo "D: failures alert"
count=$(snapshot_count)
if FAKE_DUMP_FAIL=1 backup; then fail 'failed dump exits non-zero'; fi
check 'grep -q "FAILED while dumping the database" "$STATE/last-result" && [[ $(snapshot_count) == "$count" ]]' 'failed dump is recorded and nothing is uploaded'
check 'grep -q "send_alert_cli.php --subject Off-site backup FAILED on .* --to alerts@example.test" "$FAKE_LOG"' 'failure emails ALERT_EMAIL'
check 'grep -q "failed while dumping the database" "$SANDBOX/alert_body" && grep -q "Access denied" "$SANDBOX/alert_body"' 'alert explains the step and includes the output'
mv "$OFFSITE_ENV_FILE" "$OFFSITE_ENV_FILE.away"
: > "$FAKE_LOG"
if backup; then fail 'missing settings exits non-zero'; fi
check 'grep -q "FAILED while loading the off-site settings" "$STATE/last-result"' 'missing settings file is reported'
check 'grep -q "send_alert_cli.php --subject Off-site backup FAILED" "$FAKE_LOG" && ! grep -q -- "--to" "$FAKE_LOG"' 'without ALERT_EMAIL the alert goes to the default address'
mv "$OFFSITE_ENV_FILE.away" "$OFFSITE_ENV_FILE"
FAKE_LOCKED=1 backup
check 'grep -q "already running" "$SANDBOX/run.out" && grep -q FAILED "$STATE/last-result"' 'a second concurrent run skips without changing the result'
: > "$FAKE_LOG"
out=$(admin test-alert)
check 'grep -q "Test alert sent to alerts@example.test" <<<"$out" && grep -q "Test alert from" "$FAKE_LOG"' 'test alert is sent'

echo
echo "$pass passed"
