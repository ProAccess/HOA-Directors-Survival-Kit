# Server Deployment Technical Reference

This chapter is the engineering reference for deploying and administering the HOA
Directors' Survival Kit on a production server: the architecture decisions behind the
setup, and the commands/gotchas a developer needs for anything beyond the basic
copy-paste steps. It is a living reference, not a change log — update it in place as the
setup evolves rather than appending dated notes.

> Looking for plain-language, copy-paste steps instead? See the companion
> [Server Deployment Guide](Server_Deployment_Guide.md) — that chapter explains *what to
> type*, this one explains *why*. Keep both in sync when the deployment process changes.

## Architecture Decision

The app runs on a single Docker-capable VPS, using the app's own Docker image
(`Dockerfile.web`) to run PHP, Apache, R, Pandoc, TinyTeX, and the other document-processing
binaries. MySQL runs natively on the host, not in a container. Code reaches the server via
`rsync` (`deploy.sh`), unchanged from the pre-Docker workflow — Docker only replaces what
runs the app process, not how code gets onto the box.

Why this shape, specifically:

- **Docker, not a hand-installed native stack.** `Dockerfile.web` already builds and has
  been verified to install and run PHP 8.2, R, Pandoc, TinyTeX, Ghostscript,
  `librsvg2-bin`, `qpdf`, `poppler-utils`, and ImageMagick (with its PDF-read policy
  patched) as one reproducible image. A future administrator's entire runbook is
  "sync code, then `docker compose up -d --build`" — they don't need to know how to
  install any of those packages by hand, or track which versions are compatible.
- **Native MySQL, not a `db` container.** The VPS already has MySQL 8.0 installed and
  running on `127.0.0.1:3306`. Containerizing a second MySQL would either duplicate data
  or require migrating the existing instance for no benefit.
- **Bind-mounted code, not an image rebuilt per release.** `docker-compose.prod.yml`
  mounts the live repo root into the container instead of baking code in at build time.
  This keeps the existing `rsync`-based deploy workflow working exactly as before —
  `deploy.sh` syncs files, the running container picks them up immediately, no image
  rebuild needed for a code-only change. Rebuild only when `Dockerfile.web` itself changes
  (a new system dependency, a PHP extension, etc.).
- **Runtime data outside the code tree.** `userfiles`, `publications`, and `authorfiles`
  live in `/srv/hoakit-data/` on the host, not in `/var/www/html/`, and
  `docker-compose.prod.yml` bind-mounts each one back at its usual container path
  (`/var/www/html/docs_factory/...`). App paths and URLs don't change, but a code deploy
  physically cannot reach member documents or the catalog — not even through an edited
  exclude list or a mistyped `rsync` flag. Bind mounts are used rather than symlinks
  because the app's path validation resolves real paths, which a symlink would move
  outside the app root. Each mount sets `create_host_path: false`, so a missing data
  folder stops the container from starting instead of letting it run against an empty
  folder.
- **Every deploy backs up first.** `deploy.sh` and `deploy-template.sh` snapshot the data
  folders and dump the database on the server before changing anything, and stop if the
  backup fails (see "Backups").
- **Templates move through the catalog, not file sync.** Locally developed templates
  reach the server with `deploy-template.sh`, which syncs one template's source and runs
  the same packaging and catalog submission as the app's Package & Publish. The server's
  catalog entries, other authors' work, and member documents are never overwritten.
- **`network_mode: host`.** The container reaches the host's native MySQL at `127.0.0.1`
  without extra networking configuration, and port 80 is exposed directly. This is a
  reasonable simplification for a single-app, single-VPS deployment; revisit if the box
  ever needs to isolate multiple services from each other.
- **Nginx on the host (not containerized) terminates TLS.** The app container keeps
  serving plain HTTP on port 80 (via `network_mode: host`); Nginx, installed directly on
  the VPS, listens on 443 only and reverse-proxies to `http://127.0.0.1:80`. Certificates
  come from Let's Encrypt via `certbot certonly --webroot` (not the `--nginx` plugin — see
  "TLS / Reverse Proxy Setup" below for why that distinction matters).

## TLS / Reverse Proxy Setup (Nginx + Let's Encrypt)

Done once per domain. Nginx handles 443 only; Apache in the container keeps port 80.

```bash
apt-get update && apt-get install -y nginx certbot
rm -f /etc/nginx/sites-enabled/default   # ships listening on :80, root /var/www/html — conflicts with Apache AND the app's own docroot

certbot certonly --webroot -w /var/www/html -d <domain> \
  --agree-tos -m "<email>" --no-eff-email --non-interactive
```

Then create `/etc/nginx/sites-available/<domain>.conf` (symlink into `sites-enabled/`):

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name <domain>;

    ssl_certificate     /etc/letsencrypt/live/<domain>/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/<domain>/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_prefer_server_ciphers on;

    client_max_body_size 50m;

    location / {
        proxy_pass http://127.0.0.1:80;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
        proxy_read_timeout 300s;
    }
}
```

**Why `certonly`, not `certbot --nginx`:** the `--nginx` plugin auto-edits the vhost and
generates `/etc/letsencrypt/options-ssl-nginx.conf` + `ssl-dhparams.pem`. Plain `certonly`
does neither — the server block above defines `ssl_protocols`/`ssl_ciphers` inline instead
of including those (nonexistent) files.

**Gotcha — ACME webroot validation vs. forced-HTTPS `.htaccess`:** if `.htaccess` force-
redirects HTTP -> HTTPS for the production host, Certbot's own `/.well-known/acme-
challenge/...` request gets redirected too, and fails with "Connection refused" (nothing
is listening on 443 yet on a first-time cert request). The repo's `.htaccess` rule always
exempts the ACME path first:

```apache
RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
RewriteCond %{HTTP_HOST} ^<domain>$ [NC]
RewriteCond %{HTTPS} off
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

Scoped to the production hostname only (`HTTP_HOST` match) so local dev is unaffected.
Renewal is automatic via `systemctl enable --now certbot.timer` (no cron needed).

## Prerequisites (one-time, per server)

1. A Linux VPS with Docker and the Docker Compose plugin installed.
2. Native MySQL 8.0 installed and running, with the application database and user created.
3. `.env` provisioned manually on the server (never via git) with restrictive permissions
   (`chmod 600`), containing at minimum `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and any
   `AI_*` keys the app needs. See `docs_factory/config.php` for the full list of
   environment variables the app reads.
4. SSH key-based access configured for the deploying machine.
5. A private Backblaze B2 bucket and an application key limited to it, for off-site backups
   (see "Backups"). The host's MySQL client tools provide `mysqldump`; restic is installed
   by `./offsite-backup.sh setup`.

Software installed on the host, outside the Docker image, must be installed by a script
run from the deploying machine so a new server is reproducible — as `restic` is by
`./offsite-backup.sh setup`. Software the app itself uses belongs in `Dockerfile.web`.

## Day-One Setup (new server)

```bash
# 1. On the server: create the code folder and provision .env (see Prerequisites #3).
mkdir -p /var/www/html     # then scp .env into it and chmod 600 it

# 2. From your local machine: preview, then sync the code. The backup step needs .env
#    and the database (Prerequisites #2). The run ends with "The app container is not
#    running" — expected, since nothing has started yet.
cd /path/to/HOA-Directors-Survival-Kit
./deploy.sh --dry-run
./deploy.sh --live

# 3. Create the data folders in /srv/hoakit-data and start the app. --relocate-data
#    builds the image if needed, starts the container, and confirms each mount. Its
#    final "site did not respond" warning is expected until step 4 installs PHP packages.
./deploy.sh --relocate-data

# 4. On the server: install PHP dependencies into the bind-mounted tree (see
#    Troubleshooting for why), then verify the app responds.
cd /var/www/html
docker compose -f docker-compose.prod.yml exec web composer install --no-dev --optimize-autoloader
docker compose -f docker-compose.prod.yml ps
curl -fsS http://127.0.0.1/index.php >/dev/null && echo OK

# 5. From your local machine: run the deploy again to apply database migrations, then
#    promote each template that belongs in the catalog.
./deploy.sh --live
./deploy-template.sh Directors_Handbook
./deploy-template.sh HOA_Directors_Survival_Kit --source-only   # internal guides: files only

# 6. Off-site backups. On the server, enter the bucket and key in
#    /root/.hoakit-offsite.env (mode 600; see "Backups"), then from your local machine:
./offsite-backup.sh setup     # installs restic, creates the repository and password, schedules the job
./offsite-backup.sh run
./offsite-backup.sh verify
# Copy /root/.hoakit-restic-password and the server's .env into the password manager.

# 7. Dashboard job service (Backups & Server Health, Restore Files, Recent Errors).
#    Restarts the app once to add its mount; see "Dashboard Operations".
./server-ops.sh setup
```

Then run the smoke tests in "Post-Deploy Verification" below.

## Routine Deploys (code-only changes)

Most changes don't touch `Dockerfile.web`, so no rebuild is needed — the running container
already sees the new code via the bind mount:

```bash
cd /path/to/HOA-Directors-Survival-Kit
./deploy.sh --dry-run   # always review first
./deploy.sh --live
```

`./deploy.sh --live`:

1. Refuses to run unless `deploy-exclude.txt` lists all three runtime data folders.
2. Shows how many files will change and lists every file that would be **deleted** on
   the server, then asks you to type `yes` (`--live --yes` skips the prompt).
3. Backs up the data folders and the database on the server; stops if that fails.
4. Syncs the code, fixes file permissions, and prepares the server's AI state folder.
5. Applies pending database migrations (`migrate.php apply` in the container).
6. Checks that the site responds.
7. Runs the **conversion check** (`docs_factory/utilities/render_check.php`): builds the
   sample in `docs_factory/gendocs/render_check/` as a PDF, a web page, and a Word document,
   as the web user and without `HOME`, the way a member's publish runs. It prints the TeX
   version and one line per format, explaining any failure in plain language; a failure
   ends the deploy with an error. The code is already deployed by then, so fix the cause (or
   redeploy the previous code) before members publish. Add a case to the sample whenever a
   new kind of content breaks a conversion. Developers can run it locally with
   `php docs_factory/utilities/render_check.php`.

If migrations fail, the code is already deployed; the script stops with the command to
re-run once the migration is fixed. Restore from the backup only if the new code itself
is the problem.

Rebuild the image when `Dockerfile.web`, anything under `docker/` (bundled cover fonts,
entrypoint, SMTP configuration), or `docs_factory/gendocs/templates/latex-packages.txt`
changes (a new system package, PHP extension, R package, LaTeX package, or font). Because
`docker-compose.prod.yml` bind-mounts the repo over `/var/www/html`, the `vendor/` the image
build installs is hidden; the app uses the host's `vendor/`, which `deploy.sh` never syncs.
So also run `composer install` in the container after a rebuild and after **any**
`composer.lock` change, even a code-only deploy:

```bash
ssh root@<host> "cd /var/www/html \
  && docker compose -f docker-compose.prod.yml up -d --build \
  && docker compose -f docker-compose.prod.yml exec web composer install --no-dev --optimize-autoloader"
```

For a `composer.lock`-only change, run just the `exec web composer install` command.
After a font change, confirm with `docker compose -f docker-compose.prod.yml exec web
fc-match "Oswald"`; rsvg-convert silently substitutes a missing font. The Cookbook's
"Rebuilding the app" gives the same sequence step by step, and its "Adding a new cover
font" covers the whole path from download to verified PDF. Fonts must go through
`docker/fonts/` and a rebuild: anything copied into the running container's font
directories is lost on the next rebuild. The code checklist for a new font (font list,
web-font preview, weight catalog, `resolve_font_path()`, tests) is in the developer
README (`docs_factory/Documentation/README.md`, "Cover editor foundation").

Settings — host, server paths, data and backup locations, retention — live in
`scripts/deploy_common.sh` and can be overridden per run through the environment, for
example `DEPLOY_HOST=root@203.0.113.10 ./deploy.sh --dry-run`.

## Promoting Templates (deploy-template.sh)

Templates you develop locally reach users through the catalog, the same way any author's
templates do:

```bash
./deploy-template.sh Directors_Handbook --dry-run   # preview the file changes
./deploy-template.sh Directors_Handbook
```

This:

1. Backs up the server's data and database.
2. Syncs **only** `docs_factory/authorfiles/1/templates/Directors_Handbook/` to the
   server's copy, mirroring it: a file deleted locally is deleted from that one folder on
   the server. The template's package folder and ZIP are not synced; the server builds
   its own. The folder is then given to `www-data`, which writes the package.
3. Runs `docs_factory/utilities/submit_template_cli.php` in the container as `www-data`.
   It packages the template and submits it to the catalog with the same validation as
   Package & Publish. Existing catalog entries keep their `pub_id` and their
   enabled/disabled setting; a new entry starts enabled only if its metadata is valid.

Use `--author <id>` for another author's template. For internal templates that must stay
out of the catalog — author 1's `HOA_Directors_Survival_Kit`, the source of the Authors
and Administrators Guides — add `--source-only` to sync the files without packaging or
submitting. A template whose manifest marks every publication `internal` is refused
without `--source-only` before anything is backed up or synced.

What users then see — whether an entry is shown, and which are featured — is set in Site
Administration's Template Catalog panel (Administrators Guide, "Managing the Template
Catalog").

Never copy `docs_factory/publications/` to the server: it would bypass the catalog
database and overwrite other authors' publications.

## One-Time Data Relocation (existing servers)

Servers set up before data moved out of the code tree keep it in
`/var/www/html/docs_factory/`. After the first deploy that includes the new
`docker-compose.prod.yml`, move it once:

```bash
./deploy.sh --live            # delivers the new compose file and scripts
./deploy.sh --relocate-data   # backs up, then moves the data
```

`--relocate-data` checks every folder before changing anything and stops if a folder
already has files in both places. It then stops the app briefly, moves each folder to
`/srv/hoakit-data/` (an instant rename on the same disk), leaves an empty mount point in
the code tree, creates any missing folder owned by `www-data`, restarts the app with the
data mounts, and confirms the container sees each folder. It is safe to run again.

To undo it, stop the app, move the folders back into `/var/www/html/docs_factory/`, and
start the app with the previous `docker-compose.prod.yml` (from git history).

## What Gets Synced, and What Doesn't

`deploy-exclude.txt` governs `rsync`. Notably excluded (server-owned, never overwritten by a deploy):

- `docs_factory/userfiles/` — per-association user data
- `docs_factory/publications/` — server-side author-published templates
- `docs_factory/authorfiles/` — author working copies: profiles, cover templates, legal
  packages, templates. Promote individual templates with `deploy-template.sh`; never sync
  this folder wholesale.
- `.env`, `certs/`, `node_modules/`, `vendor/` (server installs its own via Composer)
- Transient Jurisdiction Context Engine caches — `cache/source_discovery_progress/`,
  `cache/last_saved/`, `dependency_index_*.json` and `*.lock`. These are per-run scratch
  that regenerates itself, and the server must keep its own rather than receive a
  developer's mid-run progress or a stale lock. They are untracked in git for the same
  reason. Everything else under `cache/` **is** synced and tracked on purpose: `ai_checks/`,
  `audit/`, `source_evidence/`, `discovery_runs/` and `grounding_overrides/` (which records
  who approved what, and when) are all work product.

**AI state belongs to the server.** What the app learns and tracks about AI calls (call
calibration in `extraction_calibration.json`, batch spend ledgers, account status) lives in
`/srv/hoakit-data/ai_state`, owned by `www-data` and mounted at `/var/hoakit-ai-state`
(outside the web root), which `docker-compose.prod.yml` passes to the app as
`AI_STATE_DIR` (`docs_factory/src/AI/AiStateDir.php`). Deploys never reach it, so the
server's calibration keeps learning from its own calls; pre-deploy snapshots and the
nightly off-site backup include it. `deploy.sh` (`scripts/vps_ai_state.sh`) creates the
folder if it is missing, starting from the calibration deployed with the code, and
otherwise leaves its contents alone. On developer machines `AI_STATE_DIR` is unset and the
same files stay in `gendocs/legal_packages/cache/`, tracked in git; the copy there is only
a starting point for a new server. To inspect or reset the server's calibration, read or
remove `/srv/hoakit-data/ai_state/extraction_calibration.json` on the host.

Also note: `deploy.sh` runs `rsync` with `--delete` but not `--delete-excluded`. Anything
deleted from the local repo (and not covered by an exclude rule) gets deleted on the
server too on the next deploy — including anything hand-created directly on the server
outside the excluded paths (a stray file dropped straight into `/var/www/html` for a
quick test will vanish on the next deploy). Always run `--dry-run` first if unsure what a
deploy will remove.

`deploy.sh` refuses to run if any of `docs_factory/userfiles/`, `docs_factory/publications/`,
or `docs_factory/authorfiles/` is missing from `deploy-exclude.txt`. After relocation the
data isn't in the synced folder at all; the excludes remain as a second safeguard for the
empty mount points.

`rsync`'s `--exclude-from` does **not** support git-style `!` negation — another reason
single templates go through `deploy-template.sh`, which syncs that one folder directly,
rather than through include/exclude exceptions to the whole-repo sync.

## Initial Database Setup / Migration

The VPS's native MySQL needs the application database and user created once before the
first deploy (Prerequisites #2), matching whatever `DB_NAME`/`DB_USER`/`DB_PASSWORD`
values are in that server's `.env`:

```bash
mysql -u root -p
```

Then at the `mysql>` prompt (avoids shell-quoting issues entirely — paste plain SQL, not
a one-line `-e "..."` command):

```sql
CREATE DATABASE IF NOT EXISTS hoa_kit CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'hoa_kit_user'@'127.0.0.1' IDENTIFIED BY '<DB_PASSWORD from .env>';
GRANT ALL PRIVILEGES ON hoa_kit.* TO 'hoa_kit_user'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Use host `'127.0.0.1'` (not `'localhost'`) for the grant — the app connects over TCP via
`network_mode: host`, and MySQL treats `'user'@'localhost'` (Unix socket) and
`'user'@'127.0.0.1'` (TCP) as distinct accounts.

To populate it from a development copy (first-time seed, or restoring a snapshot):

```bash
# From the developer's machine (adjust mysqldump path/socket for your local MySQL):
mysqldump -u root -proot --socket=/Applications/MAMP/tmp/mysql/mysql.sock hoa_kit > /tmp/hoa_kit_dump.sql
scp /tmp/hoa_kit_dump.sql root@<host>:/root/hoa_kit_dump.sql

# On the VPS:
mysql -u hoa_kit_user -p hoa_kit < /root/hoa_kit_dump.sql
mysql -u hoa_kit_user -p hoa_kit -e "SHOW TABLES;"   # verify
```

## Ongoing Schema Changes (Migrations)

The one-time setup above seeds a whole database snapshot. For every schema change made
*after* that (a new column, table, index, etc. — discovered on local MAMP dev, where
`ALTER TABLE` was historically run by hand with nothing tracking what had been applied
where), use `migrate.php` at the repo root instead of hand-editing each environment:

1. Make the change locally (e.g. `ALTER TABLE ...`) and confirm the app works.
2. Add it as a new file in `/migrations/`, one SQL statement per file, named with an
   incrementing zero-padded prefix so filename order = apply order (e.g.
   `0002_add_something.sql`). MySQL/InnoDB DDL auto-commits and can't be rolled back, so
   keep each migration to one focused change.
3. Run `php migrate.php apply` locally — this both verifies the file's SQL is correct and
   records it in a `schema_migrations` table so it won't be re-applied.
4. Commit the migration file and deploy the code as usual. `./deploy.sh --live` applies
   pending migrations on the VPS right after syncing, so new code and the schema it needs
   arrive together. To run it by hand:
   ```bash
   docker compose -f docker-compose.prod.yml exec web php migrate.php apply
   ```
   A migration that changes rows (not just schema) must work on any environment: match
   rows by rule rather than by local names, and expect rows it can't match.
5. `php migrate.php status` (either environment) lists applied vs. pending migrations
   without changing anything — the Site Administration dashboard (`pages/admin.php`) also
   shows this same read-only status under "Database Migrations". Applying is intentionally
   NOT a button on that page — it stays a deliberate CLI step run by a developer on each
   environment, so a production schema change is never one accidental web click away.

## Backups

**Before every deploy.** `deploy.sh --live`, `deploy.sh --relocate-data`, and
`deploy-template.sh` run `scripts/vps_backup.sh` on the server first and stop if it fails.
Each snapshot is a folder in `/srv/hoakit-backups/`, named
`<date>-<time>-<sequence>-<reason>` (for example `20261026-104433-01-pre-deploy`):

- `data/userfiles/`, `data/publications/`, `data/authorfiles/` — full copies. Files that
  haven't changed since the previous snapshot are hard links to it, so each snapshot
  costs only the space of what changed.
- `database.sql.gz` — `mysqldump` of `DB_NAME`, using the credentials in the server's
  `.env` through a private options file (the password never appears in the process list).
- `COMPLETE` — written last. Only complete snapshots are kept or used as a base.

The newest 10 are kept (`HOAKIT_BACKUP_KEEP` in `scripts/deploy_common.sh`). The host
needs the MySQL client tools (`mysqldump`).

To restore, stop the app, then on the server:

```bash
snapshot=/srv/hoakit-backups/<snapshot>
rsync -a --delete "$snapshot/data/publications/" /srv/hoakit-data/publications/   # per folder needed
gunzip -c "$snapshot/database.sql.gz" | mysql -u hoa_kit_user -p hoa_kit
```

**Nightly, off-server.** Pre-deploy snapshots share a disk with the data, so a nightly job
also sends encrypted snapshots to Backblaze B2 using restic (Ubuntu package, 0.16).

- **Schedule:** `/etc/cron.d/hoakit-offsite-backup` runs `scripts/vps_offsite_backup.sh` at
  2:30 a.m. server time. It dumps the database to plain SQL
  (`/var/lib/hoakit-offsite/database.sql`; restic compresses and deduplicates it), then
  backs up `/srv/hoakit-data/` and that dump.
- **Retention:** 14 daily, 8 weekly, and 12 monthly snapshots (`restic forget --prune`
  after each backup). Every Sunday it also re-reads a 10% sample of the stored data
  (`restic check --read-data-subset=10%`).
- **Encryption:** restic encrypts everything before upload. The password is in
  `/root/.hoakit-restic-password`; **a copy must also be kept in a password manager**,
  because without it the backups can't be restored by anyone, including Backblaze.
- **Storage settings:** `/root/.hoakit-offsite.env` (mode 600, entered on the server, never
  in git) holds `RESTIC_REPOSITORY=s3:https://<endpoint>/<bucket>`, `AWS_ACCESS_KEY_ID`,
  `AWS_SECRET_ACCESS_KEY`, and optionally `ALERT_EMAIL`. restic uses B2's S3-compatible
  interface, which its documentation recommends over the native B2 one. The bucket is
  private, with "keep only the last version" lifecycle and Object Lock off (restic
  manages versions itself), and the application key is limited to that bucket.
- **Alerts:** a failed run writes `FAILED while <step>` to
  `/var/lib/hoakit-offsite/last-result` and emails `ALERT_EMAIL` (default: `$admin_email` in
  `config.php`) through the app container's mail relay, with the last 40 lines of output.
  `./deploy.sh --live` also prints the last result. The log is
  `/var/log/hoakit-offsite-backup.log`, rotated weekly.
- **Not included:** the server's `.env`. It holds secrets and is needed to rebuild the
  server, so keep a copy in the password manager too.

Manage it from the developer's machine:

```bash
./offsite-backup.sh setup       # install restic, create repository + password, schedule job (re-runnable)
./offsite-backup.sh run         # back up now
./offsite-backup.sh status      # last result and snapshots
./offsite-backup.sh verify      # restore the newest snapshot to a scratch folder and check it
./offsite-backup.sh test-alert  # send a test failure email
```

`verify` restores into `/var/lib/hoakit-offsite/restore-test/`, compares the files with the
live data (files changed since the backup are listed, not failed), checks the database
dump is complete, then deletes the scratch folder. Run it after any change to the backup
setup, and periodically.

To restore for real, on the server (or any machine with restic, the settings file, and
the password):

```bash
set -a; . /root/.hoakit-offsite.env; set +a
export RESTIC_PASSWORD_FILE=/root/.hoakit-restic-password
restic snapshots                                    # choose a snapshot ID
restic restore <ID> --target /root/restore          # files appear under /root/restore/srv/hoakit-data/...
mysql -u hoa_kit_user -p hoa_kit < /root/restore/var/lib/hoakit-offsite/database.sql
```

Stop the app before copying restored folders back into `/srv/hoakit-data/`.

## Dashboard Operations (Job Service)

Site Administration's **Backups & Server Health**, **Restore Files**, and **Recent Errors**
panels give a non-developer administrator the everyday backup, restore, and diagnosis
tasks without a shell. The administrator-facing walkthrough is "Backups and Server Health"
in this guide. The rest of this section covers how it works.

**Why a host service.** The operations need things the app container must never have:
the restic password and B2 keys (root-only files on the host), the Docker socket (for
logs), and root access to `/srv/hoakit-backups/`. Giving the container any of these would
let a web-app bug become a server compromise. Instead the container can only *ask*:

```text
pages/admin.php ──POST──► docs_factory/utilities/admin_ops_actions.php (admin session only)
                              │ server_ops.php validates and writes one JSON request
                              ▼
   /var/hoakit-ops/requests/<id>.json   (container path; host: /var/lib/hoakit-ops/requests)
                              │ systemd hoakit-ops.path (DirectoryNotEmpty)
                              ▼
   hoakit-ops.service ── python3 scripts/vps_ops_agent.py process   (root, on the host)
                              │ re-validates; runs only allowlisted actions
                              ▼
   /var/lib/hoakit-ops/status/{status.json, errors.json, jobs/<id>.json}  ◄── dashboard polls
```

- **Actions** (fixed allowlist in `vps_ops_agent.py`): `refresh_status`, `backup_now`
  (`scripts/vps_offsite_backup.sh`), `verify` (`vps_offsite_admin.sh verify`),
  `test_alert`, `list_files` (`restic ls` of one association's folder), `restore`,
  `clear_errors` (the Recent Errors **Clear** button), and `housekeeping` (queued daily by
  `vps_ops_agent.py schedule housekeeping`).
  Nothing in a request is ever passed to a shell; parameters are re-checked against the
  same patterns the web side uses (association ID, 8–64 hex snapshot ID that must exist,
  relative path with no empty, `.` or `..` segments, mode `alongside` or `replace`).
- **Queue rules** (`docs_factory/utilities/server_ops.php`): one queued or running job per
  action (browsing may repeat), at most 20 waiting, requests written to a hidden temp
  file and renamed so the agent never reads half a file. The agent reads requests with
  `O_NOFOLLOW`, ignores hidden files, discards names that don't match the job-ID
  pattern, keeps the 50 newest job records, and marks a job left "running" by a crash as
  failed.
- **Restores** download only the chosen path (`restic restore --include`) into
  `/var/lib/hoakit-ops/work/restore-<id>/`, hand that copy to `www-data`, and copy it into
  place with `rsync` *as `www-data`* (supplementary groups cleared). Because the
  destinations are member-writable folders, copying as root could follow a planted
  symbolic link out of them; as `www-data` it can only write what the app already can.
  `alongside` writes to `userfiles/<assn>/documents/Restored YYYY-MM-DD HHMM/`.
  `replace` first runs `vps_backup.sh … pre-restore` (stopping if it fails), then copies
  with `--delete` for folders, so the folder matches the backup exactly. The endpoint
  refuses `replace` without `confirm_replace=1`. The database is never restored here.
- **Status** (`hoakit-ops-status.timer`, hourly, and after every job): site response,
  `last-result` and `restic snapshots`/`stats` for the off-site repository, free disk,
  `/srv/hoakit-data/` size, local snapshot list, and `docker compose logs --since 72h`
  filtered to error lines (`errors.json`). The filter keeps PHP errors and warnings,
  Apache `:error]` lines, and lines marked `HOAKIT ERROR:`, which the app writes for
  failures an administrator should see (for example, `convert_md.php` logs the last lines
  of R/Pandoc output when a document can't be converted). It drops requests Apache already
  refused (bots probing for `phpinfo.php`, `.env` and the like). **Clear** records the time
  and administrator in `/var/lib/hoakit-ops/errors_cleared.json`; later reads use
  `logs --since` that time instead of `72h` until it is more than three days old. The
  container log itself is never modified. Docker discards a
  container's logs when it is recreated, so the list starts empty after `up -d` recreates
  the app.
- **Time zone:** `docker-compose.prod.yml` sets the container's `TZ` from `APP_TIMEZONE`
  (default `America/Los_Angeles`), the same setting `config.php` reads, so log timestamps
  match local time. Changing it takes `docker compose -f docker-compose.prod.yml up -d`.
- **Files and permissions:** `/var/lib/hoakit-ops/` root `755`; `requests/` `www-data`
  `700`; `status/` root `755` (the container reads, never writes); `work/` root `711`.
  `docker-compose.prod.yml` mounts it at `/var/hoakit-ops`, outside the web root. The panels
  show "not set up" wherever that folder is missing, including every development machine.
- **Job limits:** `TimeoutStartSec=6h` for the service; individual steps have their own
  timeouts (restic restore and copies 2 hours). Jobs run one after another.

Manage it from the developer's machine:

```bash
./server-ops.sh setup     # install or update units, folders, and the app mount (re-runnable; restarts the app once)
./server-ops.sh status    # refresh and print status.json
```

On the server, `systemctl status hoakit-ops.path hoakit-ops-status.timer` and
`journalctl -u hoakit-ops.service` show the service itself. The agent runs from the
deployed code each time, so `./deploy.sh --live` updates it; re-run `./server-ops.sh
setup` only when `scripts/vps_ops_setup.sh` or the compose mount changes (it installs
`hoakit-ops.path`, `hoakit-ops-status.timer`, and `hoakit-housekeeping.timer`).

**Still command-line only, on purpose:** database restores (all-or-nothing for every
association), restoring from `/srv/hoakit-backups/` (including undoing a `replace`),
server rebuilds, off-site setup, and migrations. Each is rare and high-stakes, and
belongs with someone who can read the output.

## Data Retention (what cleans itself up)

Each kind of accumulating file is limited by the code that writes it, so limits hold on
every machine without a separate cleanup job. Settings are in `docs_factory/config.php`
unless noted.

| What | Limit | Setting |
|---|---|---|
| Composition working files (`documents/<folder>/.composition/`) | 30 days | `$composition_retention['working_files_days']` (env `COMPOSITION_WORKING_FILES_DAYS`) |
| Composition reports (`documents/<folder>/reports/Report_Composition*.md`) | 90 days | `$composition_retention['reports_days']` (env `COMPOSITION_REPORTS_DAYS`) |
| Test-publish output at the top of each template folder (HTML/PDF/Word/LaTeX, `*_files/`) | 60 days on the server; kept on developer machines | `$publish_config['cleanup_config']['test_output_days']` (0 when `.env` `APP_ENV` isn't `production`) |
| HTML download packages (`documents/temp/html_pkg_*`) | 1 day | `cleanup_config['temp_file_max_age']` |
| `*_pre-optimized.md` debug snapshots | 30 minutes | `cleanup_config['test_debug_file_max_age']` |
| Uploaded governing documents | 12 months | `$governing_suggestions_config['retention_months']` |
| Governing-document run history | newest 100 | `$govdoc_run_history_limit` |
| AI spend ledgers (`spend_ledgers/` in the AI state folder) | 30 days | `AiSpendLedger` |
| AI call calibration (`extraction_calibration.json` in the AI state folder) | newest 60 samples per flow | `AiCallCalibrator::SAMPLE_LIMIT` |
| App log (Apache/PHP, read by Recent Errors) | 5 files of 10 MB | `logging` in `docker-compose.prod.yml` |
| Dashboard job records | newest 50 | `JOB_HISTORY` in `scripts/vps_ops_agent.py` |
| Pre-deploy snapshots (`/srv/hoakit-backups/`) | newest 10 | `HOAKIT_BACKUP_KEEP` in `scripts/deploy_common.sh` |
| Off-site snapshots (Backblaze) | 14 daily, 8 weekly, 12 monthly | `scripts/vps_offsite_backup.sh` |
| Off-site backup log | rotated weekly | `/etc/logrotate.d/hoakit-offsite-backup` |
| systemd journal | Ubuntu default (10% of disk, at most 4 GB) | `/etc/systemd/journald.conf` |

Composition files are pruned at the end of each publish, in that document folder only,
and only files named like a run's own output; a value of 0 keeps them forever. The
test-publish, download-package, and debug-snapshot limits are enforced by
`docs_factory/utilities/housekeeping.php`, which `hoakit-housekeeping.timer` queues at
3:15 a.m. as a dashboard job (shown as "Daily cleanup" in Recent activity); it runs as the
web user inside the app container. Template source, `examples/`, package ZIPs, and links
are never touched. Templates promoted with `deploy-template.sh` keep their local
timestamps, so output older than the limit is removed the next night. Files
deleted by a limit remain in the off-site backups for up to a year. Kept on purpose, with
no limit: the legal-maintenance work product in `gendocs/legal_packages/cache/`
(`ai_checks`, `audit`, `source_evidence`, and the like), which records review decisions.

## PDF Toolchain (TeX)

PDFs are typeset by TinyTeX, a compact TeX Live distribution. Its release is pinned
(`TINYTEX_VERSION` in `Dockerfile.web`, currently `2026.10`, which is TeX Live 2026), so a
rebuild never changes how PDFs are typeset without notice. **Use the same release on
developer machines**: a PDF template that works with an older TeX Live can fail on the
server (on Oct 27, 2026, a heading-color snippet that TeX Live 2020 accepted broke every PDF
under TeX Live 2026). `render_check.php` prints the TeX version it finds, so a mismatch is
easy to spot.

LaTeX packages the templates need beyond TinyTeX's base set are listed in
`docs_factory/gendocs/templates/latex-packages.txt`; the image build installs them. Add a
package there when a template starts using it. Until the next TeX Live year is released
(around April), a missing package is also downloaded on first use; after that, an older
TeX Live can only download from its year's frozen archive, so set `TEXLIVE_REPO` (a build
argument) to, for example,
`https://ftp.math.utah.edu/pub/tex/historic/systems/texlive/2026/tlnet-final` before
rebuilding, or move both the server and developer machines to the new release together.

The app picks its TeX through `TEX_BIN_DIR` in `docs_factory/config.php`: a TinyTeX
installation first (`/opt/TinyTeX`, `~/Library/TinyTeX`, or `~/.TinyTeX`), then `pdflatex`
on the search path, then MacTeX's `/Library/TeX/texbin`. Set `TEX_BIN_DIR` in `.env` to
choose another TeX's `bin` folder. Publishing and the conversion check both put that folder
first on the search path, so the check's TeX line shows what publishing uses.

To install the pinned release on a Mac (`force = TRUE` is needed when an older MacTeX is
present, which can stay installed; the `tlmgr` commands use TinyTeX's own copy so the old
MacTeX one isn't picked up):

```bash
Rscript -e 'install.packages("tinytex", repos = "https://cloud.r-project.org")'   # 0.61+ knows current release file names
Rscript -e 'tinytex::install_tinytex(version = "2026.10", force = TRUE)'
TT=$(ls -d ~/Library/TinyTeX/bin/*/ | head -1)
"$TT/tlmgr" update --self
"$TT/tlmgr" install $(grep -v '^#' docs_factory/gendocs/templates/latex-packages.txt)
php docs_factory/utilities/render_check.php    # TeX line should say TeX Live 2026
```

## Post-Deploy Verification

1. Login works and the session-timer endpoint responds without console errors.
2. Normal mode loads the last-used profile.
3. Author mode switch succeeds and a test profile's data populates correctly.
4. Publish flow renders at least one PDF and one DOCX.
5. Create Documents lists the expected templates, and `/srv/hoakit-data/` is unchanged
   after the deploy.
6. AI connectivity: as a system legal maintainer, open Legal Packages admin
   (`pages/admin_legal_packages.php`) and run the AI status/test-connection check (calls
   `legal_maint.php` actions `getAIPhase0Status` / `testAIPhase0Connection`). Confirms
   `.env`'s `AI_API_KEY`/`AI_PROVIDER`/`AI_MODEL` are valid and the app can reach the
   provider — this is separate from, and not exercised by, the publish-flow check above.
7. Site Administration: Backups & Server Health shows current status, and **Refresh
   status** completes within a minute or so.

## Troubleshooting

- **Container won't start / exits immediately:** `docker compose -f docker-compose.prod.yml logs web`.
- **App can't reach the database:** confirm MySQL is listening on `127.0.0.1:3306` on the
  host (`ss -tlnp | grep 3306`) and that `.env`'s `DB_*` values are correct.
- **File writes fail (profile save, document generation, packaging):** confirm the
  folders in `/srv/hoakit-data/` and `docs_factory/gendocs/` are writable by `www-data`
  (uid 33) on the host. `deploy-template.sh` hands each promoted template folder to
  `www-data`; other `authorfiles` folders keep their existing owner.
- **Container won't start: "bind source path does not exist":** a folder in
  `/srv/hoakit-data/` is missing. Restore it from the newest backup, or run
  `./deploy.sh --relocate-data` on a server that hasn't been relocated yet.
- **PDF/DOCX generation fails:** exec into the container and confirm the toolchain
  directly: `docker compose -f docker-compose.prod.yml exec web bash`, then check
  `R --version`, `pandoc --version`, `which rsvg-convert qpdf gs pdftotext`. A missing `pdftotext`
  does not break anything: legal source PDFs fall back to Ghostscript, but are read in scrambled order
  and slower (measured 2026-10-01: 203 s against 74 s over the 227 PDF-hosted sources).
- **Any "file/module not found" or "connection refused to a hostname like `db`" error
  that only happens in prod, never in dev:** first ask whether the missing thing was
  supposed to exist only inside the Docker image's build layer. `docker-compose.prod.yml`
  bind-mounts the live repo root (`volumes: - ./:/var/www/html`), which means the ENTIRE
  runtime filesystem is the VPS host directory, not what `Dockerfile.web`'s `COPY`/`RUN`
  steps produced — that build output is immediately shadowed at container start. Two real
  instances of this: (1) `vendor/autoload.php` missing at runtime, because `vendor/` is
  correctly excluded from git/deploy.sh (meant to be a build artifact) but nothing ever
  runs `composer install` against the actual bind-mounted directory — fix by execing into
  the running container and installing there: `docker compose -f docker-compose.prod.yml
  exec web composer install --no-dev --optimize-autoloader` (re-run after any
  `composer.lock` change); (2) a stale `DB_HOST=db` value in the VPS's actual `.env`
  (copied from the dev `docker-compose.yml` pattern, which has its own `db` container) —
  prod has no such hostname, must be `127.0.0.1`. Changing `.env` requires
  `docker compose -f docker-compose.prod.yml up -d --force-recreate` to take effect (a
  plain restart does not re-read `env_file`).

- **Publishing fails with "The 'HOME' environment variable must be set before running
  Pandoc":** Debian's Apache start-up script (`/etc/apache2/envvars`) unsets `HOME`, so a
  container-level `HOME` never reaches PHP. `docs_factory/config.php` sets `HOME` to the
  temporary folder whenever it is missing, and R, Pandoc, and the font tools inherit it.
  `docker compose exec` supplies a `HOME` of its own, so a conversion that works from a
  shell proves nothing about the web server; to reproduce its conditions, run the command
  under `env -u HOME`.
- **The deploy ends with "the conversion check above failed":** the line for each format
  says what went wrong in plain language, with the tool's own message as a detail. A PDF
  failure that names a line "of the intermediate .tex file" points at a template or a
  LaTeX package rather than at members' content; reproduce it with
  `php docs_factory/utilities/render_check.php` on a developer machine running the same
  TinyTeX release.
- **Image file names and letter case:** the server's file system is case-sensitive, while
  Macs and PCs are not. `place-image.lua` forgives a reference that differs from the file
  name only in case (for example `images-md/logo-CAI.png` for `logo-cai.png`) by using the
  file as it exists, and leaves a note in the conversion's debug output. When two files
  differ only in case, it doesn't guess, and the image is reported missing. Paths in a
  template's YAML (such as a cover background) don't pass through the filter and must
  match exactly. `docs_factory/tests/image_case_test.sh` checks this inside the container.
- **Dashboard panels say "not set up" on production:** run `./server-ops.sh setup`. If
  setup reports the app can't write to `/var/hoakit-ops/requests`, check that the server's
  `docker-compose.prod.yml` has the `/var/lib/hoakit-ops` mount and that `requests/` is
  owned by uid 33.
- **Dashboard jobs stay "Waiting":** `systemctl status hoakit-ops.path` (must be active),
  then `journalctl -u hoakit-ops.service -n 50`. A job interrupted mid-run is marked
  failed the next time the service runs.

## Known Limitations / Not Yet Done

- **No horizontal scaling.** The app writes generated documents and per-association files
  directly to local disk. Running more than one app instance behind a load balancer would
  require first centralizing that storage (S3-compatible object storage or a shared
  network filesystem); this has not been done and is a real code-level project, not a
  config change.
- **Off-site backups can be deleted with the server's key.** The B2 key on the server can
  delete snapshots, so an attacker with root on the server could remove the off-site copies
  too. B2 Object Lock or a second, write-only copy would close this; neither is set up.
- **Restoring names containing `*`, `?`, or `[`.** restic treats `--include` as a pattern,
  so a file or folder whose name contains these characters may not be found by Restore
  Files. Restore its parent folder alongside instead.
- **Admin endpoints rely on the session alone.** The Site Administration actions (users,
  catalog, dashboard jobs) check for an administrator session but use no CSRF token, so
  a malicious page visited by a signed-in administrator could submit them. Adding a
  per-session token to all three is a small, worthwhile hardening step.
