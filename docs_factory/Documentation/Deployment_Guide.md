# Deployment Guide

Current, authoritative **engineering** reference for deploying and administering the HOA
Directors' Survival Kit on a production server. This is a plain reference, not a change
log — update it in place as the setup evolves rather than appending dated notes.

For the non-technical, step-by-step version an administrator without a software
background can follow directly, see the published Administrators Guide appendix:
`docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/appendices/Server_Deployment_Guide.md`.
Keep both in sync when the deployment process changes — this file explains *why*, that
appendix explains *what to type*.

For the history of how this decision was reached, see
`Construction_Notes/2026-08-05_deployment_prep_plan.md`.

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

## Day-One Setup (new server)

```bash
# 1. From your local machine: dry-run, then real sync of the code to the server.
cd /path/to/HOA-Directors-Survival-Kit
./deploy.sh --dry-run
./deploy.sh --live

# 2. On the server: provision .env manually (scp it over, or create it directly), then:
cd /var/www/html
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml up -d

# 3. Verify the container is healthy and the app responds.
docker compose -f docker-compose.prod.yml ps
curl -fsS http://127.0.0.1/index.php >/dev/null && echo OK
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

Only rebuild the image when `Dockerfile.web` changes (a new system package, PHP
extension, or R package):

```bash
ssh root@<host> "cd /var/www/html && docker compose -f docker-compose.prod.yml up -d --build"
```

## What Gets Synced, and What Doesn't

`deploy-exclude.txt` governs `rsync`. Notably excluded (server-owned, never overwritten by a deploy):

- `docs_factory/userfiles/` — per-association user data
- `docs_factory/publications/` — server-side author-published templates
- `docs_factory/authorfiles/` — author template working copies (run a second, targeted`rsync` for `authorfiles/1/`, the canonical template library, when that content changes)
- `.env`, `certs/`, `node_modules/`, `vendor/` (server installs its own via Composer)

`rsync`'s `--exclude-from` does **not** support git-style `!` negation. For an exception
(like syncing only `authorfiles/1/`), sync that subtree directly instead of trying to
carve out an include/exclude rule against the whole-repo sync — an `--include=
'docs_factory/authorfiles/1/***'` / `--exclude='docs_factory/authorfiles/***'` combo
looks right but silently syncs nothing: the parent directory `docs_factory/authorfiles/`
itself never matches the narrow include pattern, so the broader exclude rule blocks
rsync from ever recursing into `1/` in the first place, with no error. Use this instead:

```bash
ssh root@<host> "mkdir -p /var/www/html/docs_factory/authorfiles/1"   # first time only
rsync -avz --delete \
  docs_factory/authorfiles/1/ root@<host>:/var/www/html/docs_factory/authorfiles/1/
ssh root@<host> "chmod -R a+rX /var/www/html/docs_factory/authorfiles/1"
```

On a brand-new server this directory won't exist at all yet (it's excluded from the main
deploy specifically to protect server-side author edits from an ordinary deploy — but
there's nothing to protect until this first push happens). Confirm with your technical
contact whether any template edits have been made directly on the server (via the app's
Author Mode) before ever re-running this against an established install — this sync uses
`--delete` and treats the local repo as authoritative.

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
*after* that (a new column, table, index, etc. - discovered on local MAMP dev, where
`ALTER TABLE` was historically run by hand with nothing tracking what had been applied
where), use `migrate.php` at the repo root instead of hand-editing each environment.

**Recommended: compare local's live schema directly against the VPS's live schema.**

Comparing against the *other environment's actual current schema* is more reliable than
comparing against a point-in-time snapshot, because it doesn't depend on remembering to
take that snapshot before every change - it always tells you the true, current gap.

1. Make the change locally (e.g. `ALTER TABLE ...`) and confirm the app works.
2. On the VPS, dump its current schema to a file:
   ```bash
   docker compose -f docker-compose.prod.yml exec web php migrate.php dump-schema /tmp/vps_schema.json
   ```
3. Copy that file to your local machine:
   ```bash
   scp root@<host>:/tmp/vps_schema.json /tmp/vps_schema.json
   ```
4. On local, diff your live schema (which already has the change) against it:
   ```bash
   php migrate.php diff /tmp/vps_schema.json
   ```
   This prints ready-to-paste SQL for anything local has that the VPS doesn't yet - new
   tables print their full `CREATE TABLE`, new/changed columns print a reconstructed
   `ALTER TABLE ... ADD/MODIFY COLUMN ...`. Nothing is written to disk or run against
   either database by this command - review the suggested SQL before using it, especially
   for `MODIFY COLUMN` (flagged for extra review) or a dropped column/table (only a
   warning is printed, no SQL is suggested, since removing something needs a deliberate,
   hand-written statement).
5. For each suggested statement, run `php migrate.php make <short_description>` - this
   finds the next correct number automatically and creates
   `migrations/000N_<short_description>.sql` for you (no more manually checking `ls
   migrations/` for the last number). Paste the one suggested statement into that file.

**Manual alternative** (skip `dump-schema`/`diff` and write the file yourself):

1. Make the change locally (e.g. `ALTER TABLE ...`) and confirm the app works.
2. Write that same change into a new file in `/migrations/`:
   - **Find the next number.** List the folder (`ls migrations/`) and look at the highest
     existing prefix. If the last file is `0001_add_users_is_suspended.sql`, your new file
     starts with `0002_`.
   - **Name it `000N_short_description.sql`** (lowercase, underscores, no spaces) - the
     number controls the order files are applied in, so it must sort after every existing
     file.
   - **Put exactly one SQL statement in the file** - the same statement you already ran by
     hand locally, ending in a semicolon. Example, `migrations/0002_add_users_is_suspended.sql`:
     ```sql
     ALTER TABLE users ADD COLUMN is_suspended TINYINT(1) NOT NULL DEFAULT 0;
     ```
   - **Never put more than one statement in a file.** If a change needs two `ALTER TABLE`
     statements, that's two migration files (`0002_...sql`, `0003_...sql`), not one file
     with a semicolon in the middle. MySQL/InnoDB DDL (`ALTER`/`CREATE`/`DROP TABLE`)
     auto-commits and can't be rolled back, so keeping each file to one focused,
     independently-safe change limits the damage if one step ever fails partway.
3. Run `php migrate.php apply` locally - this both verifies the file's SQL is correct and
   records it in a `schema_migrations` table so it won't be re-applied.
4. Commit the migration file(s), deploy the code as usual (`deploy.sh`), then run the same
   command against the VPS so its schema catches up:
   ```bash
   docker compose -f docker-compose.prod.yml exec web php migrate.php apply
   ```
5. `php migrate.php status` (either environment) lists applied vs. pending migrations
   without changing anything - the Site Administration dashboard (`pages/admin.php`) also
   shows this same read-only status under "Database Migrations". Applying is intentionally
   NOT a button on that page - it stays a deliberate CLI step run by a developer on each
   environment, so a production schema change is never one accidental web click away.

## Backups

- **Database:** nightly `mysqldump` to storage separate from the app server.
- **User data:** back up `docs_factory/userfiles/`, `docs_factory/authorfiles/`, and
  `docs_factory/gendocs/` on a schedule — these are runtime data, not code, and are not
  part of the git repository.
- Test the restore path periodically, not just the backup step.

## Post-Deploy Verification

1. Login works and the session-timer endpoint responds without console errors.
2. Normal mode loads the last-used profile.
3. Author mode switch succeeds and a test profile's data populates correctly.
4. Publish flow renders at least one PDF and one DOCX.
5. `docs_factory/publications/` is unchanged after the deploy (confirms the exclude rule
   held).
6. AI connectivity: as a system legal maintainer, open Legal Packages admin
   (`pages/admin_legal_packages.php`) and run the AI status/test-connection check (calls
   `legal_maint.php` actions `getAIPhase0Status` / `testAIPhase0Connection`). Confirms
   `.env`'s `AI_API_KEY`/`AI_PROVIDER`/`AI_MODEL` are valid and the app can reach the
   provider — this is separate from, and not exercised by, the publish-flow check above.

## Troubleshooting

- **Container won't start / exits immediately:** `docker compose -f docker-compose.prod.yml logs web`.
- **App can't reach the database:** confirm MySQL is listening on `127.0.0.1:3306` on the
  host (`ss -tlnp | grep 3306`) and that `.env`'s `DB_*` values are correct.
- **File writes fail (profile save, document generation):** confirm
  `docs_factory/userfiles/`, `authorfiles/`, and `gendocs/` are writable by the container's
  `www-data` user on the host filesystem.
- **PDF/DOCX generation fails:** exec into the container and confirm the toolchain
  directly: `docker compose -f docker-compose.prod.yml exec web bash`, then check
  `R --version`, `pandoc --version`, `which rsvg-convert qpdf gs`.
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

## Known Limitations / Not Yet Done

- **No horizontal scaling.** The app writes generated documents and per-association files
  directly to local disk. Running more than one app instance behind a load balancer would
  require first centralizing that storage (S3-compatible object storage or a shared
  network filesystem); this has not been done and is a real code-level project, not a
  config change.
- **Backups are not yet automated.** The schedule above is a recommendation, not an
  implemented cron job.

## Related Documents

- `Construction_Notes/2026-08-05_deployment_prep_plan.md` — historical log of the audit,
  cleanup, and hardening work that led to this setup (hardcoded paths removed, `.htaccess`
  deny rules, dev-artifact cleanup, `.gitignore`/`deploy-exclude.txt` decisions). Read for
  *why* a given safeguard exists; this guide is the *current state* reference.
