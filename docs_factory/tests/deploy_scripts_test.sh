#!/usr/bin/env bash
# Exercises deploy.sh and deploy-template.sh against a sandbox "server" on this machine.
# Fake ssh runs the remote commands locally; fake docker, mysqldump and curl record
# their calls. Nothing touches the network, a real server, or a real database.
#
#   bash docs_factory/tests/deploy_scripts_test.sh
set -euo pipefail

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
SANDBOX="$(mktemp -d)"
trap 'rm -rf "$SANDBOX"' EXIT
pass=0
ok() { echo "PASS $1"; pass=$((pass + 1)); }
fail() { echo "FAIL $1" >&2; exit 1; }
check() { if eval "$1"; then ok "$2"; else fail "$2"; fi; }

LOCAL="$SANDBOX/local"
SERVER="$SANDBOX/server"
CODE="$SERVER/www"
DATA="$SERVER/data"
BACKUPS="$SERVER/backups"
FAKE="$SANDBOX/bin"
export FAKE_LOG="$SANDBOX/calls.log" FAKE_STATE="$SANDBOX/state" FAKE_DATA="$DATA"
mkdir -p "$FAKE" "$FAKE_STATE"
touch "$FAKE_LOG"

# --- Local repository: the real scripts plus a small code tree -----------------------
mkdir -p "$LOCAL/scripts" "$LOCAL/pages" "$LOCAL/docs_factory/userfiles/local-assoc" \
    "$LOCAL/docs_factory/authorfiles/1/templates/Guide/1_Guide"
cp "$REPO/deploy.sh" "$REPO/deploy-template.sh" "$REPO/deploy-exclude.txt" "$REPO/docker-compose.prod.yml" "$LOCAL/"
cp "$REPO"/scripts/*.sh "$LOCAL/scripts/"
cp "$REPO/scripts/deploy_shared_content.php" "$LOCAL/scripts/"
echo "v2" > "$LOCAL/pages/app.php"
echo "new" > "$LOCAL/pages/new.php"
echo "local only" > "$LOCAL/docs_factory/userfiles/local-assoc/doc.md"
GUIDE="$LOCAL/docs_factory/authorfiles/1/templates/Guide"
echo '{"template_id":"guide"}' > "$GUIDE/_publications.json"
echo "# Guide" > "$GUIDE/Guide.md"
echo "local package" > "$GUIDE/1_Guide/stale.txt"
echo "zip" > "$GUIDE/1_Guide.zip"
FIXTURE_DIRS=(
    ".author-catalog-test-fixture"
    ".catalog-freeze-fixture"
    ".catalog-rsync-fixture"
    ".catalog-submit-fixture"
    ".package-manifest-fixture"
    "docs_factory/tests/.ai_usage_fixture_fixture"
    "docs_factory/images copy delete this"
    "images/_notes"
)
for fixture in "${FIXTURE_DIRS[@]}"; do
    mkdir -p "$LOCAL/$fixture/local-only"
    echo "local fixture" > "$LOCAL/$fixture/local-only/marker.txt"
done
mkdir -p "$LOCAL/docs_factory/src" "$LOCAL/docs_factory/utilities" "$LOCAL/js" \
    "$LOCAL/docs_factory/gendocs/legal_packages/cache"
echo "receiver v2" > "$LOCAL/docs_factory/src/CatalogPackageImport.php"
echo "packager v2" > "$LOCAL/docs_factory/utilities/package_publish.php"
echo "publisher v2" > "$LOCAL/js/catalog-deployment.js"
echo "test source" > "$LOCAL/docs_factory/tests/catalog_deployment_ui_test.js"
echo "generated zip" > "$LOCAL/docs_factory/gendocs/hoakit_untitled.zip"
echo '{"seed":1}' > "$LOCAL/docs_factory/gendocs/legal_packages/cache/extraction_calibration.json"

# --- Server: code tree with runtime data still inside it ------------------------------
mkdir -p "$CODE/pages" "$CODE/docs_factory/userfiles/assoc9" \
    "$CODE/docs_factory/publications/authors/2/templates/Other" \
    "$CODE/docs_factory/authorfiles/1/templates/Guide/1_Guide" "$CODE/docs_factory/authorfiles/2"
echo "v1" > "$CODE/pages/app.php"
echo "stray" > "$CODE/pages/stray.php"
# rsync compares size and time; make the old server copy clearly older
touch -t 202001010000 "$CODE/pages/app.php"
echo "member document" > "$CODE/docs_factory/userfiles/assoc9/doc.md"
echo "other author" > "$CODE/docs_factory/publications/authors/2/templates/Other/Other.md"
echo "author 2 profile" > "$CODE/docs_factory/authorfiles/2/profile.json"
echo "edited on server" > "$CODE/docs_factory/authorfiles/1/templates/Guide/server-only.md"
echo "server package" > "$CODE/docs_factory/authorfiles/1/templates/Guide/1_Guide/keep.txt"
for fixture in "${FIXTURE_DIRS[@]}"; do
    mkdir -p "$CODE/$fixture"
    echo "already on server" > "$CODE/$fixture/server-marker.txt"
done
mkdir -p "$CODE/docs_factory/gendocs"
echo "server zip" > "$CODE/docs_factory/gendocs/hoakit_untitled.zip"
cat > "$CODE/.env" <<'ENV'
DB_HOST=127.0.0.1
DB_NAME=hoa_kit
DB_USER=hoa_user
DB_PASSWORD=p"w\d#1
ENV

# --- Fake tools ------------------------------------------------------------------------
cat > "$FAKE/ssh" <<'SH'
#!/bin/bash
master=0
operation=""
control=""
while [[ "$1" == -* ]]; do
    case "$1" in
        -M) master=1; shift ;;
        -S) control="$2"; shift 2 ;;
        -o) shift 2 ;;
        -O) operation="$2"; shift 2 ;;
        -N|-f) shift ;;
        *) echo "Unexpected ssh option: $1" >&2; exit 2 ;;
    esac
done
shift # host
if [[ "$master" == 1 ]]; then
    echo "ssh-master: start" >> "$FAKE_LOG"
    [[ -z "${FAKE_MASTER_FAIL:-}" ]]
    exit
fi
if [[ "$operation" == exit ]]; then
    echo "ssh-master: exit" >> "$FAKE_LOG"
    exit 0
fi
echo "ssh: $*" >> "$FAKE_LOG"
[[ -z "$control" ]] || echo "ssh-shared: $control" >> "$FAKE_LOG"
exec bash -c "$*"
SH
cat > "$FAKE/sudo" <<'SH'
#!/bin/bash
echo "sudo: $*" >> "$FAKE_LOG"
[[ "$1" == "-n" ]] || exit 2
shift
[[ -z "${FAKE_SUDO_FAIL:-}" ]] || { echo "sudo: a password is required" >&2; exit 1; }
if [[ -n "${FAKE_SUDO_FAIL_BACKUP:-}" && "$*" == "bash -c bash -s --"* ]]; then
    echo "sudo: backup elevation denied" >&2
    exit 1
fi
exec "$@"
SH
cat > "$FAKE/docker" <<'SH'
#!/bin/bash
echo "docker: $*" >> "$FAKE_LOG"
args="$*"
case "$args" in
    *" up -d"*) touch "$FAKE_STATE/mounted" ;;
    *" stop web"*) rm -f "$FAKE_STATE/mounted" ;;
    *"exec -T web test -f /var/www/html/docs_factory/"*)
        [[ -f "$FAKE_STATE/mounted" ]] || exit 1
        test -f "$FAKE_DATA/${args##*/var/www/html/docs_factory/}" ;;
    *"ps --status running --services"*)
        [[ -z "${FAKE_PS_FAIL:-}" ]] || { echo "connection refused" >&2; exit 255; }
        [[ -n "${FAKE_NOT_RUNNING:-}" ]] || echo web ;;
    *"composer dump-autoload"*)
        [[ -z "${FAKE_AUTOLOAD_FAIL:-}" ]] || exit 1 ;;
    *"migrate.php apply"*)
        [[ -z "${FAKE_MIGRATE_FAIL:-}" ]] || exit 1
        echo "All pending migrations applied." ;;
    *catalog_rsync_cli.php*)
        [[ -z "${FAKE_RSYNC_FAIL:-}" ]] || { echo "receiver failed" >&2; exit 1; }
        while [[ "$1" != "docs_factory/utilities/catalog_rsync_cli.php" ]]; do shift; done
        shift 3
        if [[ "${1:-}" == "--for-template" ]]; then shift 2; fi
        exec rsync "$@" ;;
    *submit_template_cli.php*) echo "Template submitted (fake)." ;;
    *render_check.php*)
        [[ "$args" == *"-u www-data web env -u HOME php"* ]] || exit 1
        if [[ -n "${FAKE_RENDER_FAIL:-}" ]]; then echo "  PDF:      FAILED. The PDF couldn't be typeset."; exit 1; fi
        echo "  PDF:      OK (118 KB, 2.1 s)" ;;
esac
SH
cat > "$FAKE/mysqldump" <<'SH'
#!/bin/bash
for arg in "$@"; do
    case "$arg" in --defaults-extra-file=*) options="${arg#*=}" ;; esac
done
echo "mysqldump: $*" >> "$FAKE_LOG"
cp "$options" "$FAKE_STATE/last_options"
[[ -z "${FAKE_DUMP_FAIL:-}" ]] || exit 2
echo "-- dump of ${*: -1}"
SH
printf '#!/bin/bash\necho "curl: $*" >> "$FAKE_LOG"\n' > "$FAKE/curl"
chmod +x "$FAKE"/*

export PATH="$FAKE:$PATH" DEPLOY_SSH="$FAKE/ssh" DEPLOY_HOST="fakehost" DEPLOY_PATH="$CODE" \
    HOAKIT_DATA_ROOT="$DATA" HOAKIT_BACKUP_ROOT="$BACKUPS" HOAKIT_BACKUP_KEEP=2 HOAKIT_WEB_OWNER="$(id -u):$(id -g)"

tree_state() { (cd "$SERVER" && find . -type f -print0 | sort -z | xargs -0 cksum); }
inode() { ls -i "$1" | awk '{print $1}'; }
snapshots() { ls -1d "$BACKUPS"/*/ 2>/dev/null | wc -l | tr -d ' '; }
newest_snapshot() { ls -1td "$BACKUPS"/*/ | head -n 1; }  # By time: test snapshots can share a second

echo "A: preview and guardrails"
before=$(tree_state)
out=$("$LOCAL/deploy.sh" --dry-run)
check '[[ "$(tree_state)" == "$before" ]]' 'dry run changes nothing on the server'
check 'grep -q "pages/stray.php" <<<"$out"' 'dry run lists files that would be deleted'
check '! grep -q "assoc9\|authors/2" <<<"$out"' 'dry run never plans to delete runtime data'
for fixture in "${FIXTURE_DIRS[@]}"; do
    check '! grep -qF "$fixture" <<<"$out"' "dry run excludes $fixture"
done
check '! grep -qF "hoakit_untitled.zip" <<<"$out"' 'dry run excludes generated download ZIPs'
check 'grep -qF "CatalogPackageImport.php" <<<"$out" && grep -qF "package_publish.php" <<<"$out" && grep -qF "catalog-deployment.js" <<<"$out"' 'dry run still includes the publishing implementation'
check '! grep -qF "catalog_deployment_ui_test.js" <<<"$out" && grep -qF "extraction_calibration.json" <<<"$out"' 'test source excluded and calibration seed remains deployable'
sed -i.bak '/^docs_factory\/publications\/$/d' "$LOCAL/deploy-exclude.txt"
if out=$("$LOCAL/deploy.sh" --live --yes 2>&1); then fail 'live deploy refused without data excludes'; fi
check 'grep -q "docs_factory/publications/" <<<"$out" && [[ "$(tree_state)" == "$before" ]]' 'live deploy refused when a data folder is not excluded'
mv "$LOCAL/deploy-exclude.txt.bak" "$LOCAL/deploy-exclude.txt"
if echo no | "$LOCAL/deploy.sh" --live >/dev/null 2>&1; then fail 'declined confirmation cancels deploy'; fi
check '[[ "$(tree_state)" == "$before" ]]' 'declining the confirmation changes nothing'

echo
echo "B: live deploy"
: > "$FAKE_LOG"
"$LOCAL/deploy.sh" --live --yes > "$SANDBOX/out1" 2>&1
check 'grep -q "composer dump-autoload --no-dev --optimize --no-interaction" "$FAKE_LOG"' 'live deploy regenerates the Composer autoloader'
check '[[ "$(cat "$CODE/pages/app.php")" == v2 && -f "$CODE/pages/new.php" && ! -e "$CODE/pages/stray.php" ]]' 'code is synced and stray code removed'
check '[[ "$(cat "$CODE/docs_factory/userfiles/assoc9/doc.md")" == "member document" ]]' 'member documents untouched'
check '[[ -f "$CODE/docs_factory/publications/authors/2/templates/Other/Other.md" && -f "$CODE/docs_factory/authorfiles/2/profile.json" ]]' 'other authors'"'"' publications and files untouched'
check '[[ ! -e "$CODE/docs_factory/userfiles/local-assoc" ]]' 'local runtime data never reaches the server'
for fixture in "${FIXTURE_DIRS[@]}"; do
    check '[[ ! -e "$CODE/$fixture/local-only" && "$(cat "$CODE/$fixture/server-marker.txt")" == "already on server" ]]' "sync excludes local $fixture and preserves existing server copies"
done
check '[[ "$(cat "$CODE/docs_factory/gendocs/hoakit_untitled.zip")" == "server zip" ]]' 'generated ZIP exclusion preserves the server copy'
check '[[ "$(cat "$CODE/docs_factory/src/CatalogPackageImport.php")" == "receiver v2" && "$(cat "$CODE/docs_factory/utilities/package_publish.php")" == "packager v2" ]]' 'current receiver and packager code are deployed together'
check '[[ ! -e "$CODE/docs_factory/tests/catalog_deployment_ui_test.js" ]]' 'test source is not deployed'
snap1=$(newest_snapshot)
check '[[ -f "$snap1/COMPLETE" && -f "$snap1/data/userfiles/assoc9/doc.md" && -f "$snap1/data/publications/authors/2/templates/Other/Other.md" ]]' 'backup snapshot holds the server data'
check 'gunzip -c "$snap1/database.sql.gz" | grep -q "dump of hoa_kit"' 'backup snapshot holds the database dump'
expected_password='password="p"w\\d#1"'   # backslash doubled for the MySQL options file
check 'grep -qxF "$expected_password" "$FAKE_STATE/last_options" && grep -qxF "user=\"hoa_user\"" "$FAKE_STATE/last_options"' 'database credentials are passed in a private options file'
check '! grep -qF "p\"w" "$FAKE_LOG"' 'database password never appears on a command line'
check 'grep -q "exec -T web php migrate.php apply" "$FAKE_LOG" && grep -q "curl: .*127.0.0.1/index.php" "$FAKE_LOG"' 'migrations applied and site checked'
check 'grep -q "Deploy complete" "$SANDBOX/out1"' 'deploy reports completion'
check '[[ $(grep -c "^ssh-master: start" "$FAKE_LOG") -ge 1 ]] && [[ $(grep -c "^ssh-master: start" "$FAKE_LOG") == $(grep -c "^ssh-master: exit" "$FAKE_LOG") ]]' 'deployment opens and closes its SSH master'
check '[[ $(grep -c "^ssh-shared:" "$FAKE_LOG") -ge 8 && $(grep "^ssh-shared:" "$FAKE_LOG" | sort -u | wc -l | tr -d " ") == 1 ]]' 'rsync and remote commands share one SSH control socket'

sleep 1
"$LOCAL/deploy.sh" --live --yes >/dev/null 2>&1
snap2=$(newest_snapshot)
check '[[ "$snap2" != "$snap1" && $(inode "$snap1/data/userfiles/assoc9/doc.md") == $(inode "$snap2/data/userfiles/assoc9/doc.md") ]]' 'unchanged files are hard-linked between snapshots'
sleep 1
"$LOCAL/deploy.sh" --live --yes >/dev/null 2>&1
check '[[ $(snapshots) == 2 && ! -d "$snap1" ]]' 'only the newest snapshots are kept'

echo
echo "C: failures stop safely"
echo "v3" > "$LOCAL/pages/app.php"
count=$(snapshots)
if FAKE_DUMP_FAIL=1 "$LOCAL/deploy.sh" --live --yes >/dev/null 2>&1; then fail 'failed backup stops the deploy'; fi
check '[[ "$(cat "$CODE/pages/app.php")" == v2 && $(snapshots) == "$count" && -f "$(newest_snapshot)/COMPLETE" ]]' 'failed backup stops the deploy, keeps earlier backups, leaves no partial snapshot'
if FAKE_MIGRATE_FAIL=1 "$LOCAL/deploy.sh" --live --yes >/dev/null 2>&1; then fail 'failed migration is reported'; fi
check '[[ "$(cat "$CODE/pages/app.php")" == v3 ]]' 'failed migration exits with an error after syncing code'
echo "version 4" > "$LOCAL/pages/app.php"
if FAKE_NOT_RUNNING=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/out8" 2>&1; then fail 'stopped app is reported'; fi
check 'grep -q "container is not running" "$SANDBOX/out8" && [[ "$(cat "$CODE/pages/app.php")" == "version 4" ]]' 'stopped app container is reported instead of a migration error'
if FAKE_PS_FAIL=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/ps-fail" 2>&1; then fail 'container status connection failure is reported'; fi
check 'grep -q "Could not check the app container" "$SANDBOX/ps-fail" && ! grep -q "container is not running" "$SANDBOX/ps-fail"' 'SSH failure is not misreported as a stopped container'
if FAKE_MASTER_FAIL=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/master-fail" 2>&1; then fail 'failed SSH master stops deployment'; fi
check 'grep -q "could not establish the deployment SSH connection" "$SANDBOX/master-fail"' 'SSH master connection failure is explicit'

echo
echo "D: one-time data relocation"
mkdir -p "$DATA/publications"
stops=$(grep -c "stop web" "$FAKE_LOG" || true)
if "$LOCAL/deploy.sh" --relocate-data --yes > "$SANDBOX/out2" 2>&1; then fail 'relocation refuses data in both places'; fi
check 'grep -q "Both" "$SANDBOX/out2" && [[ $(grep -c "stop web" "$FAKE_LOG" || true) == "$stops" && -f "$CODE/docs_factory/userfiles/assoc9/doc.md" ]]' 'relocation stops before any change when data exists in both places'
rmdir "$DATA/publications"
"$LOCAL/deploy.sh" --relocate-data --yes > "$SANDBOX/out3" 2>&1
check '[[ -f "$DATA/userfiles/assoc9/doc.md" && -f "$DATA/publications/authors/2/templates/Other/Other.md" && -f "$DATA/authorfiles/2/profile.json" ]]' 'runtime data moved to the data root'
check '[[ -d "$CODE/docs_factory/userfiles" && -z "$(ls -A "$CODE/docs_factory/userfiles")" ]]' 'empty mount points remain in the code tree'
check 'grep -q "mounted from $DATA/publications" "$SANDBOX/out3" && [[ -z "$(find "$DATA" -name ".hoakit-mount-check-*")" ]]' 'container sees each mounted folder; check markers removed'
check '[[ -f "$(newest_snapshot)/data/userfiles/assoc9/doc.md" ]]' 'relocation is preceded by a backup'
"$LOCAL/deploy.sh" --relocate-data --yes > "$SANDBOX/out4" 2>&1
check 'grep -q "already in" "$SANDBOX/out4"' 'relocation is safe to re-run'
"$LOCAL/deploy.sh" --live --yes > "$SANDBOX/out5" 2>&1
check 'grep -q "copied from $DATA/userfiles" "$SANDBOX/out5" && [[ -f "$DATA/userfiles/assoc9/doc.md" ]]' 'later deploys back up and leave the relocated data alone'

echo
echo "E: template promotion"
for dependency in shared_content.php publications_manifest.php package_publish.php publication_thumbnails.php; do
    cp "$REPO/docs_factory/utilities/$dependency" "$LOCAL/docs_factory/utilities/$dependency"
done
before=$(tree_state)
out=$("$LOCAL/deploy-template.sh" Guide --dry-run)
check '[[ "$(tree_state)" == "$before" ]] && grep -q "server-only.md" <<<"$out"' 'template dry run changes nothing and lists deletions'
if ! "$LOCAL/deploy-template.sh" Guide --yes > "$SANDBOX/out6" 2>&1; then
    cat "$SANDBOX/out6" >&2
    fail 'template promotion executes successfully'
fi
TPL="$DATA/authorfiles/1/templates/Guide"
check '[[ -f "$TPL/Guide.md" && ! -e "$TPL/server-only.md" ]]' 'template folder mirrors the local source'
check '[[ -f "$TPL/1_Guide/keep.txt" && ! -e "$TPL/1_Guide/stale.txt" && ! -e "$TPL/1_Guide.zip" ]]' 'package folder and ZIP are not synced'
check '[[ -f "$DATA/authorfiles/2/profile.json" && -f "$DATA/publications/authors/2/templates/Other/Other.md" ]]' 'other authors untouched by template promotion'
check 'grep -q "exec -T -u www-data web php docs_factory/utilities/submit_template_cli.php --author 1 --template Guide" "$FAKE_LOG"' 'server packages and submits as www-data'
check 'ls -1d "$BACKUPS"/*pre-template-Guide* >/dev/null 2>&1' 'template promotion is preceded by a backup'
calls=$(grep -c submit_template_cli "$FAKE_LOG")
echo "edited guide" >> "$GUIDE/Guide.md"
"$LOCAL/deploy-template.sh" Guide --source-only --yes > "$SANDBOX/out7" 2>&1
check 'grep -q "edited guide" "$TPL/Guide.md" && [[ $(grep -c submit_template_cli "$FAKE_LOG") == "$calls" ]]' 'source-only sync updates files without catalog submission'
mkdir -p "$LOCAL/docs_factory/authorfiles/1/templates/Guides"
echo '{"template_id":"guides","publications":[{"id":"a","type":"internal"},{"id":"b","type":"internal"}]}' > "$LOCAL/docs_factory/authorfiles/1/templates/Guides/_publications.json"
calls=$(grep -c "ssh:" "$FAKE_LOG")
if out=$("$LOCAL/deploy-template.sh" Guides --yes 2>&1); then fail 'internal template refused without --source-only'; fi
check 'grep -q -- "--source-only" <<<"$out" && [[ $(grep -c "ssh:" "$FAKE_LOG") == "$calls" ]]' 'internal template refused locally, before any server contact'
"$LOCAL/deploy-template.sh" Guides --source-only --yes > /dev/null 2>&1
check '[[ -f "$DATA/authorfiles/1/templates/Guides/_publications.json" ]]' 'internal template syncs with --source-only'
if "$LOCAL/deploy-template.sh" ../Guide --yes >/dev/null 2>&1; then fail 'unsafe template name rejected'; fi
ok 'unsafe template name rejected'
if "$LOCAL/deploy-template.sh" Missing --yes >/dev/null 2>&1; then fail 'missing template rejected'; fi
ok 'missing template rejected'

echo
echo "E1: shared content promotion"
LIB="$LOCAL/docs_factory/authorfiles/1/templates/common_content"
SERVER_LIB="$DATA/authorfiles/1/templates/common_content"
mkdir -p "$GUIDE/common/logos" "$LIB/logos" "$SERVER_LIB/logos"
echo "new disclaimer" > "$LIB/Disclaimer.md"
echo "new logo" > "$LIB/logos/Firm Logo.png"
cp "$LIB/Disclaimer.md" "$GUIDE/common/Disclaimer.md"
cp "$LIB/logos/Firm Logo.png" "$GUIDE/common/logos/Firm Logo.png"
echo "old disclaimer" > "$SERVER_LIB/Disclaimer.md"
touch -r "$LIB/Disclaimer.md" "$SERVER_LIB/Disclaimer.md"
echo "server-only master" > "$SERVER_LIB/Untouched.md"
echo "local unrelated master" > "$LIB/Unrelated.md"
before=$(tree_state)
out=$("$LOCAL/deploy-template.sh" Guide --dry-run)
check '[[ "$(tree_state)" == "$before" ]] && [[ "$out" == *"Disclaimer.md"* && "$out" == *"Firm Logo.png"* ]]' 'shared dry run previews updates and additions without changes'
check '[[ "$out" != *"Unrelated.md"* && "$out" == *"other templates"* ]]' 'preview excludes unrelated masters and warns about other templates'
template_before=$(cksum "$TPL/Guide.md")
library_before=$(cksum "$SERVER_LIB/Disclaimer.md")
calls=$(grep -c submit_template_cli "$FAKE_LOG")
if FAKE_RSYNC_FAIL=1 "$LOCAL/deploy-template.sh" Guide --yes > "$SANDBOX/shared-fail" 2>&1; then fail 'shared receiver failure stops promotion'; fi
check 'grep -q "receiver failed" "$SANDBOX/shared-fail" && [[ "$(cksum "$TPL/Guide.md")" == "$template_before" && "$(cksum "$SERVER_LIB/Disclaimer.md")" == "$library_before" && $(grep -c submit_template_cli "$FAKE_LOG") == "$calls" ]]' 'failed shared receiver prevents template sync and submission'
"$LOCAL/deploy-template.sh" Guide --yes > "$SANDBOX/shared-ok" 2>&1
check 'cmp -s "$LIB/Disclaimer.md" "$SERVER_LIB/Disclaimer.md" && cmp -s "$LIB/logos/Firm Logo.png" "$SERVER_LIB/logos/Firm Logo.png"' 'required masters are added or updated even with matching size and timestamp'
check '[[ -f "$SERVER_LIB/Untouched.md" && ! -e "$SERVER_LIB/Unrelated.md" ]]' 'unrelated server and local masters are not synced or deleted'
check 'grep -q "catalog_rsync_cli.php 1 common_content --for-template Guide" "$FAKE_LOG"' 'shared sync uses the guarded receiver'
echo "library changed" > "$LIB/Disclaimer.md"
before=$(tree_state)
calls=$(grep -c "ssh:" "$FAKE_LOG")
if out=$("$LOCAL/deploy-template.sh" Guide --yes 2>&1); then fail 'stale local copy must be refused'; fi
check '[[ "$out" == *"Shared content is not ready"* && "$(tree_state)" == "$before" && $(grep -c "ssh:" "$FAKE_LOG") == "$calls" ]]' 'stale local copies stop deployment before connecting'
cp "$LIB/Disclaimer.md" "$GUIDE/common/Disclaimer.md"
calls=$(grep -c submit_template_cli "$FAKE_LOG")
"$LOCAL/deploy-template.sh" Guide --source-only --yes > "$SANDBOX/shared-source-only" 2>&1
check 'cmp -s "$LIB/Disclaimer.md" "$SERVER_LIB/Disclaimer.md" && cmp -s "$GUIDE/common/Disclaimer.md" "$TPL/common/Disclaimer.md" && [[ $(grep -c submit_template_cli "$FAKE_LOG") == "$calls" ]]' 'source-only updates masters and copies without submitting'
THIRD_LOCAL="$LOCAL/docs_factory/authorfiles/3/templates"
mkdir -p "$THIRD_LOCAL" "$DATA/authorfiles/3/templates"
cp -R "$GUIDE" "$THIRD_LOCAL/Guide"
cp -R "$LIB" "$THIRD_LOCAL/common_content"
before=$(tree_state)
out=$("$LOCAL/deploy-template.sh" Guide --author 3 --dry-run)
check '[[ "$(tree_state)" == "$before" && "$out" == *"Disclaimer.md"* ]]' 'dry run previews a new server library without creating it'
"$LOCAL/deploy-template.sh" Guide --author 3 --source-only --yes > "$SANDBOX/new-library" 2>&1
check 'cmp -s "$LIB/Disclaimer.md" "$DATA/authorfiles/3/templates/common_content/Disclaimer.md" && [[ ! -e "$DATA/authorfiles/3/templates/common_content/Unrelated.md" ]]' 'first deployment creates the library with only needed masters'
FOURTH_LOCAL="$LOCAL/docs_factory/authorfiles/4/templates"
mkdir -p "$FOURTH_LOCAL"
cp -R "$GUIDE" "$FOURTH_LOCAL/Guide"
cp -R "$LIB" "$FOURTH_LOCAL/common_content"
before=$(tree_state)
out=$("$LOCAL/deploy-template.sh" Guide --author 4 --dry-run)
check '[[ "$(tree_state)" == "$before" && "$out" == *"does not exist yet"* && "$out" == *"Disclaimer.md"* ]]' 'dry run previews a new author without creating parent folders'
"$LOCAL/deploy-template.sh" Guide --author 4 --source-only --yes > "$SANDBOX/new-author" 2>&1
check 'cmp -s "$LIB/Disclaimer.md" "$DATA/authorfiles/4/templates/common_content/Disclaimer.md" && [[ -f "$DATA/authorfiles/4/templates/Guide/Guide.md" ]]' 'first deployment creates a new author parent after backup'

echo
echo "E2: optional remote sudo"
before=$(tree_state)
: > "$FAKE_LOG"
if ! out=$(DEPLOY_SUDO=1 "$LOCAL/deploy.sh" --dry-run); then
    tail -n 10 "$FAKE_LOG" >&2
    fail 'sudo dry run'
fi
check '[[ "$(tree_state)" == "$before" ]] && grep -q "sudo: -n rsync" "$FAKE_LOG"' 'sudo dry run elevates rsync without changing server files'
if DEPLOY_SUDO=1 FAKE_SUDO_FAIL=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/sudo-fail" 2>&1; then fail 'sudo failure stops deployment'; fi
check 'grep -q "sudo: a password is required" "$SANDBOX/sudo-fail" && [[ "$(tree_state)" == "$before" ]]' 'sudo failure is explicit and leaves server files unchanged'
if DEPLOY_SUDO=1 FAKE_SUDO_FAIL_BACKUP=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/sudo-backup-fail" 2>&1; then fail 'backup sudo failure stops deployment'; fi
check 'grep -q "sudo: backup elevation denied" "$SANDBOX/sudo-backup-fail" && [[ "$(tree_state)" == "$before" ]]' 'failed backup elevation prevents code sync'
if DEPLOY_SUDO=invalid "$LOCAL/deploy.sh" --dry-run > "$SANDBOX/sudo-invalid" 2>&1; then fail 'invalid sudo mode rejected'; fi
check 'grep -q "DEPLOY_SUDO must be 0 or 1" "$SANDBOX/sudo-invalid"' 'invalid sudo mode is rejected'
: > "$FAKE_LOG"
out=$(env -u DEPLOY_HOST -u DEPLOY_SUDO "$LOCAL/deploy.sh" --dry-run)
check '[[ "$out" == *"ubuntu@208.113.215.158:$CODE"* ]] && grep -q "sudo: -n rsync" "$FAKE_LOG"' 'default deployment uses new VPS and sudo'
: > "$FAKE_LOG"
out=$(env -u DEPLOY_HOST DEPLOY_SUDO=0 "$LOCAL/deploy.sh" --dry-run)
check '[[ "$out" == *"ubuntu@208.113.215.158:$CODE"* ]] && ! grep -q "sudo:" "$FAKE_LOG"' 'default host allows explicit sudo opt-out'
: > "$FAKE_LOG"
out=$(env -u DEPLOY_SUDO DEPLOY_HOST=fakehost "$LOCAL/deploy.sh" --dry-run)
check '[[ "$out" == *"fakehost:$CODE"* ]] && ! grep -q "sudo:" "$FAKE_LOG"' 'explicit host defaults to non-sudo access'
: > "$FAKE_LOG"
DEPLOY_SUDO=1 "$LOCAL/deploy.sh" --live --yes > "$SANDBOX/sudo-live" 2>&1
check 'grep -q "sudo: -n bash -c bash -s" "$FAKE_LOG" && grep -q "sudo: -n rsync" "$FAKE_LOG" && grep -q "sudo: -n bash -c cd " "$FAKE_LOG"' 'sudo covers backup scripts, rsync, and compose commands'
: > "$FAKE_LOG"
DEPLOY_SUDO=1 "$LOCAL/deploy-template.sh" Guide --dry-run > /dev/null
DEPLOY_SUDO=1 "$LOCAL/deploy-template.sh" Guide --source-only --yes > /dev/null
check 'grep -q "sudo: -n rsync" "$FAKE_LOG" && grep -q "sudo: -n docker compose .*catalog_rsync_cli.php" "$FAKE_LOG"' 'sudo covers template preview and locked receiver'
check '[[ -f "$DATA/userfiles/assoc9/doc.md" ]]' 'sudo deployment preserves runtime data'
cp "$REPO/offsite-backup.sh" "$REPO/server-ops.sh" "$LOCAL/"
printf '#!/bin/bash\necho "offsite-admin: $*" >> "$FAKE_LOG"\n' > "$CODE/scripts/vps_offsite_admin.sh"
printf '#!/bin/bash\necho "ops-setup" >> "$FAKE_LOG"\n' > "$CODE/scripts/vps_ops_setup.sh"
touch "$CODE/scripts/vps_ops_agent.py"
DEPLOY_SUDO=1 "$LOCAL/offsite-backup.sh" status > /dev/null
DEPLOY_SUDO=1 "$LOCAL/server-ops.sh" setup > /dev/null
check 'grep -q "offsite-admin: status" "$FAKE_LOG" && grep -q "ops-setup" "$FAKE_LOG" && grep -q "sudo: -n bash -c .*vps_offsite_admin.sh" "$FAKE_LOG" && grep -q "sudo: -n bash -c .*vps_ops_setup.sh" "$FAKE_LOG"' 'sudo covers off-site backup and server operations wrappers'

echo
echo "F: server-owned AI state"
check '[[ -d "$DATA/ai_state" ]]' 'deploy prepares the server AI state folder'
AI="$SANDBOX/ai"
mkdir -p "$AI/code/docs_factory/gendocs/legal_packages/cache" "$AI/data"
echo '{"seed":1}' > "$AI/code/docs_factory/gendocs/legal_packages/cache/extraction_calibration.json"
bash "$LOCAL/scripts/vps_ai_state.sh" "$AI/code" "$AI/data" "$(id -u):$(id -g)" > /dev/null
check 'grep -q seed "$AI/data/ai_state/extraction_calibration.json"' 'first run starts from the deployed calibration'
echo '{"learned":1}' > "$AI/data/ai_state/extraction_calibration.json"
bash "$LOCAL/scripts/vps_ai_state.sh" "$AI/code" "$AI/data" "$(id -u):$(id -g)" > /dev/null
check 'grep -q learned "$AI/data/ai_state/extraction_calibration.json"' 'later runs never overwrite what the server learned'
echo '{"learned":2}' > "$DATA/ai_state/extraction_calibration.json"
"$LOCAL/deploy.sh" --live --yes > /dev/null 2>&1
check 'grep -q learned "$DATA/ai_state/extraction_calibration.json" && grep -q learned "$(newest_snapshot)/data/ai_state/extraction_calibration.json"' 'deploys keep the server AI state, and backups include it'

echo
echo "G: conversion check after deploy"
: > "$FAKE_LOG"
if out=$(FAKE_AUTOLOAD_FAIL=1 "$LOCAL/deploy.sh" --live --yes 2>&1); then fail 'a failed Composer autoloader update fails the deploy'; fi
check 'grep -q "Composer autoloader regeneration FAILED" <<<"$out" && ! grep -q "migrate.php apply" "$FAKE_LOG" && ! grep -q "render_check.php" "$FAKE_LOG"' 'autoload failure is explicit and stops migrations and checks'
out=$("$LOCAL/deploy.sh" --live --yes 2>&1)
check 'grep -q "PDF:      OK" <<<"$out" && grep -q "Deploy complete" <<<"$out"' 'deploy builds the sample document as the web user, without HOME'
if out=$(FAKE_RENDER_FAIL=1 "$LOCAL/deploy.sh" --live --yes 2>&1); then fail 'a failed conversion check fails the deploy'; fi
check 'grep -q "couldn.t be typeset" <<<"$out" && grep -q "conversion check above failed" <<<"$out" && ! grep -q "Deploy complete" <<<"$out"' 'a failed conversion check fails the deploy, with the explanation'

echo
echo "$pass passed"
