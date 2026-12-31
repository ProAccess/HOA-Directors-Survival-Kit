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
  can reach the live catalog through the development administrator's Package & Publish
  controls: upload a package ZIP privately, review it, and confirm activation.
  `deploy-template.sh` remains available to synchronize editable source and optionally
  package/submit it. Both catalog paths share the app's submission logic, preserving
  existing catalog identity and visibility. Other authors' work and member documents
  are not replaced.
- **`network_mode: host`.** The container reaches the host's native MySQL at `127.0.0.1`
  without extra networking configuration. The production-only `docker/apache-ports-prod.conf`
  bind mount limits Apache to loopback, leaving public ports to Nginx. This is a
  reasonable simplification for a single-app, single-VPS deployment; revisit if the box
  ever needs to isolate multiple services from each other.
- **Nginx on the host (not containerized) terminates TLS.** The app container keeps
  serving plain HTTP on `127.0.0.1:80` (via `network_mode: host`); Nginx, installed directly on
  the VPS, handles public HTTPS and may also handle public HTTP redirects and ACME challenges.
  It reverse-proxies to `http://127.0.0.1:80`. Certificates
  come from Let's Encrypt via `certbot certonly --webroot` (not the `--nginx` plugin — see
  "TLS / Reverse Proxy Setup" below for why that distinction matters).

## TLS / Reverse Proxy Setup (Nginx + Let's Encrypt)

Done once per domain. Apache uses loopback port 80. For public HTTP redirects and certificate
validation, configure Nginx to listen on the server's public IP address, not a wildcard
port 80 listener, which would conflict with Apache's loopback listener.

```bash
apt-get update && apt-get install -y nginx certbot
install -d /var/lib/hoakit-acme
```

Disable the default wildcard site and configure a public-IP HTTP server block in
`/etc/nginx/sites-available/<domain>.conf`, enabled through `sites-enabled/`. Replace
`<public-ip>` and `<domain>` with the server's actual public address and domain:

```nginx
server {
    listen <public-ip>:80;
    server_name <domain>;
    location ^~ /.well-known/acme-challenge/ {
        root /var/lib/hoakit-acme;
        try_files $uri =404;
    }
    location / { return 301 https://<domain>$request_uri; }
}
```

Test and reload Nginx, then obtain the certificate:

```bash
nginx -t && systemctl reload nginx
certbot certonly --webroot -w /var/lib/hoakit-acme -d <domain> \
  --agree-tos -m "<email>" --no-eff-email --non-interactive
```

Add the HTTPS server block to the same Nginx configuration:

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

    location = /docs_factory/utilities/catalog_import.php {
        client_max_body_size 210m;
        proxy_pass http://127.0.0.1:80;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
        proxy_read_timeout 210s;
    }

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

Test and reload Nginx again after adding HTTPS.

Keep Apache on loopback and have Nginx replace `X-Forwarded-Proto` on HTTPS
requests, as shown above. The app trusts this header only from a loopback peer
when setting the `Secure` flag on newly issued guest workspace cookies. To verify
the flag, open a private browser window with no existing guest cookie, save a new
guest profile over HTTPS, and check the `Set-Cookie` response for `hoa_guest_key`.

**Why `certonly`, not `certbot --nginx`:** the `--nginx` plugin auto-edits the vhost and
generates `/etc/letsencrypt/options-ssl-nginx.conf` + `ssl-dhparams.pem`. Plain `certonly`
does neither — the server block above defines `ssl_protocols`/`ssl_ciphers` inline instead
of including those (nonexistent) files.

**Gotcha — ACME webroot validation vs. forced-HTTPS `.htaccess`:** if `.htaccess` force-
redirects HTTP -> HTTPS for the production host, Certbot's own `/.well-known/acme- challenge/...` request gets redirected too, and fails with "Connection refused" (nothing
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

These deployment steps are independent of the VPS provider. The provider determines
the server address, initial login, and access or recovery options; its Linux image and
permissions must still support the paths, services, and commands used below. Examples
of usernames or paths are not requirements to use a particular hosting company.

1. A Linux VPS with Docker and the Docker Compose plugin installed.
2. Native MySQL 8.0 installed and running, with the application database and user created,
   and the MySQL client tools including `mysqldump` installed on the host. The pre-deploy
   backup requires a working database even for the first live deployment.
3. `.env` provisioned manually on the server (never via git) with restrictive permissions
   (`chmod 600`), containing at minimum `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and any
   `AI_*` keys the app needs. See `docs_factory/config.php` for the full list of
   environment variables the app reads.
4. SSH key-based access configured for the deploying machine. The code destination must
   be accessible to `rsync`, and the remote login must have the privileges needed by the
   scripts, including access to the `.env`, backup and data directories, Docker, and
   ownership changes.
5. A private Backblaze B2 bucket and an application key limited to it, for off-site backups
   (see "Backups"). The host's MySQL client tools provide `mysqldump`; restic is installed
   by `./offsite-backup.sh setup`.

Software installed on the host, outside the Docker image, must be installed by a script
run from the deploying machine so a new server is reproducible — as `restic` is by
`./offsite-backup.sh setup`. Software the app itself uses belongs in `Dockerfile.web`.

### Selecting and checking the deployment target

Run `deploy.sh` from the development computer, not from an SSH session on the server.
The live website is [https://hoakit.org](https://hoakit.org), but deployment uses
SSH rather than an HTTPS URL. Unless `DEPLOY_HOST` is set, the shared settings in
`scripts/deploy_common.sh` select the `ubuntu` account and the server's configured
IP address with non-interactive sudo. This default applies to all four scripts
below. An SSH login to another server does not change it.

To select the live server by domain, use `ubuntu@hoakit.org` as the SSH address
when setting `DEPLOY_HOST`. This overrides the configured IP-based default; it does
not change the script itself. An explicit host also changes the sudo default, as
described below. Verify the destination and SSH host key before deployment.

In the development computer's Terminal, set the intended SSH login and address for the
session before using `deploy.sh`, `deploy-template.sh`, `offsite-backup.sh`, or
`server-ops.sh`:

```bash
export DEPLOY_HOST=login@new-server-address
```

Replace the example with the actual login and address. This export lasts only in the
current shell; repeat it in each new Terminal window. Inspect the target printed by
`./deploy.sh --dry-run` and review all proposed changes and deletions before a live
run. A dry run requires `rsync` on both machines and an accessible destination; it
does not establish that the account can carry out privileged live operations.
The live sync uses `rsync --delete` in the destination, so never proceed against an
unverified host or path. `DEPLOY_PATH` can override the default code destination;
it must match the server setup.

For the configured default host, sudo is on by default. When `DEPLOY_HOST` is explicitly
set, sudo defaults to off (`DEPLOY_SUDO=0`), so remote commands and rsync run as the
SSH user. For an explicitly selected non-root administrator account with non-interactive
sudo access, enable remote sudo in the local shell:

```bash
export DEPLOY_HOST=login@new-server-address
export DEPLOY_SUDO=1
ssh -T "$DEPLOY_HOST" 'sudo -n id -u'
```

Replace the example host; the final command should print `0` without prompting.
`DEPLOY_SUDO=1` uses `sudo -n` for remote shell commands, streamed scripts, and rsync
receivers, including the template's locked receiver. It fails instead of prompting
when elevation is unavailable. The setting
also applies to template, off-site backup, and server-operations commands in the same
shell. Use `export DEPLOY_SUDO=0` to disable it, and verify the host and mode in every
new shell. These scripts can perform root-level operations: use only a trusted login
and reviewed destination. Docker access is itself highly privileged. Do not loosen
secret permissions or enable root SSH merely to make the scripts work.

## Day-One Setup (new server)

Complete the prerequisites and select and verify the target as described above before
following these steps. The commands below assume the selected remote account has the
required privileges. A code deploy does not migrate the old server's database, runtime
files, or catalog. Restore and verify those separately, and plan a final synchronized
copy with writes paused before changing production DNS.

For a private SSH-tunnel test before HTTPS is configured, the application container
may be given `ALLOW_LOCAL_HTTP=1`. This only prevents the profile page's browser-side
HTTPS redirect for the exact hostname `localhost`; it does not secure an exposed web
server. Bind the test listener and tunnel to loopback, and leave this setting unset
for normal deployments.

```bash
# 1. On the server: create the code folder and provision .env (see Prerequisites #3).
mkdir -p /var/www/html     # then scp .env into it and chmod 600 it

# 2. From your local machine: preview, then sync the code. The backup step needs .env
#    and the database (Prerequisites #2). The run ends with "The app container is not
#    running" — expected, since nothing has started yet.
cd /path/to/HOA-Directors-Survival-Kit
./deploy.sh --dry-run
./deploy.sh --live

# 3. Before relocation, provision the required retirement and operations mount
#    directories and build the image on the server:
#    cd /var/www/html && docker compose -f docker-compose.prod.yml build
#    Then from the local machine, create the runtime folders and start the app.
#    --relocate-data starts the container and confirms each mount. Its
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

The first live run reaches the expected "app container is not running" message only
after its backup and code sync succeed. A missing database or `.env`, a failed backup,
or a permission error is not that expected condition; resolve it before continuing.
Provision the additional bind-mount directories required by `docker-compose.prod.yml`
before starting the container, including the retirement and operations directories.

Then run the smoke tests in "Post-Deploy Verification" below.

## Routine Deploys (code-only changes)

Most changes don't touch `Dockerfile.web`, so no rebuild is needed — the running container
already sees the new code via the bind mount. In the local shell, select and verify
`DEPLOY_HOST` as described above before running either command:

The code and template deployment scripts reuse one SSH connection per invocation,
including rsync, to avoid triggering the server's connection-rate limit. They close
the connection when the command ends. An SSH or container-status failure after the
sync leaves the code deployed but skips migrations and final checks; investigate the
reported failure before continuing.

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
5. Regenerates the Composer autoloader in the running container, then applies pending
   database migrations (`migrate.php apply`). If autoload regeneration fails, code has
   already been synced; migrations and final checks are skipped.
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

Recreate the container when `docker-compose.prod.yml` changes. Rebuild the image when `Dockerfile.web`, anything under `docker/` (bundled cover fonts,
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
After a font change, confirm with `docker compose -f docker-compose.prod.yml exec web fc-match "Oswald"`; rsvg-convert silently substitutes a missing font. The Cookbook's
"Rebuilding the app" gives the same sequence step by step, and its "Adding a new cover
font" covers the whole path from download to verified PDF. Fonts must go through
`docker/fonts/` and a rebuild: anything copied into the running container's font
directories is lost on the next rebuild. The code checklist for a new font (font list,
web-font preview, weight catalog, `resolve_font_path()`, tests) is in the developer
README (`Documentation/README.md`, "Cover editor foundation").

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

1. Checks the local template's shared-content readiness using PHP 8.2 or newer.
   If copies are missing or differ from `common_content`, open **Manage shared content…**
   in the app and resolve them before deployment. Both normal and `--source-only`
   deployments require this check. Set `HOAKIT_PHP` to the PHP executable if it is
   not on the shell path or in the standard MAMP installation.
2. Previews the changes, asks for confirmation, and backs up the server's data and
   database. Deploy the application code containing the updated
   `catalog_rsync_cli.php` receiver before using shared-content promotion.
3. Syncs the local `common_content` masters corresponding to the template's managed
   `common/` copies to the server's author `common_content` folder. Matching server masters are
   replaced when their contents differ; other `common_content` files are neither synced nor
   deleted. The preview shows the paths affected. After a master changes, the
   server automatically updates unedited copies in other templates and reports
   the results. Copies changed outside the app and frozen templates are skipped
   and reported. Affected publications show a persistent retest recommendation;
   the template also shows which catalog destinations have not been recorded as
   receiving its current shared content from that installation. They are not
   automatically republished. Library transfer and propagation use
   the author's write lock and refuse a frozen target template.
4. Syncs `docs_factory/authorfiles/1/templates/Directors_Handbook/` to the
   server's copy, mirroring it: a file deleted locally is deleted from that one folder on
   the server. The template's package folder and ZIP are not synced; the server builds
   its own. The folder is then given to `www-data`, which writes the package.
5. Runs `docs_factory/utilities/submit_template_cli.php` in the container as `www-data`.
   It packages the template and submits it to the catalog with the same validation as
   Package & Publish. Existing catalog entries keep their `pub_id` and their
   enabled/disabled setting; a new entry starts enabled only if its metadata is valid.

Use `--author <id>` for another author's template. For internal templates that must stay
out of the catalog — author 1's `HOA_Directors_Survival_Kit`, the source of the Users,
Authors and Administrators Guides — add `--source-only` to sync the files without packaging or
submitting. A template whose manifest marks every publication `internal` is refused
without `--source-only` before anything is backed up or synced.
`--source-only` still syncs the required shared masters. Each transfer is locked
separately; if a concurrent edit or a transfer failure prevents packaging, review the
reported error and retry after resolving it. The pre-deployment backup is available
if a partial transfer needs recovery.

The Documentation menu serves the PDFs in `Documentation/Downloads`,
independently of the author template folder. Publish and inspect a guide, then
copy the approved PDF there using its guide name before deploying the application.
Template publishing and source-only transfers do not update this copy. Keep the
Downloads `.htaccess` rules in place and verify that direct requests are denied
on the target Apache server. Legacy guide copies must also remain protected
while they exist. Rebuild the web image to install the updated Apache
access-denial configuration; for other Apache installations, ensure the
`.htaccess` rules are enforced. Check the menu's guide on the server after deployment.
The download endpoint checks the current database account on each restricted
request: authors need Author Mode and publishing permission; administrators need
the administrator role. Suspended accounts receive neither restricted guide.

What users then see — whether an entry is shown, and which are featured — is set in Site
Administration's Template Catalog panel (Administrators Guide, "Managing the Template
Catalog").

Never copy `docs_factory/publications/` to the server: it would bypass the catalog
database and overwrite other authors' publications.

## Live Catalog Publishing

Development administrators can publish a packaged template directly to the live
catalog using authenticated HTTPS. Upload and extraction happen in private staging;
activation requires a separate confirmation. This does not synchronize editable
author folders, run SSH commands, or remove the developer's originals. Regular
authors retain their existing submission workflow. Shared-content readiness is
checked when the package is built locally; the finished package includes its own
copies and does not require the live author's `common_content` folder. See the
[Server Deployment Guide](Server_Deployment_Guide.md) for the operator's steps.

### One-time configuration

Keep the existing server `.env`; do not replace it or change its database settings.
This setup adds a receiving author ID, one shared credential, and endpoint-specific
upload settings. The credential itself stays in private files, outside both web
roots, not in `.env`, source control, browser settings, or support logs.

**Where commands run:** each step below says **Mac** or **VPS**. VPS commands assume
a root SSH session and the standard `/var/www/html` installation. Replace
`YOUR_VPS_ADDRESS` with the SSH hostname or IP address, not an HTTPS URL. The examples
use `/srv/hoakit-data`; adjust that prefix if your installation uses a different
`HOAKIT_DATA_ROOT`. Stop at an unexpected error rather than continuing.

#### Step 1: Deliver the new code (Mac)

In Terminal on the Mac:

```bash
cd "/Users/gbmarkle/Documents/GitHub/HOA-Directors-Survival-Kit"
./deploy.sh --dry-run
```

Review the proposed changes, then:

```bash
./deploy.sh --live
ssh root@YOUR_VPS_ADDRESS
```

For another developer's computer, substitute its project path. The remaining
server steps run in that SSH session. Do not publish a template yet.

#### Step 2: Confirm the existing private mount (VPS)

```bash
cd /var/www/html
docker inspect hoa_web --format '{{range .Mounts}}{{if eq .Destination "/var/hoakit-retirements"}}{{.Source}} -> {{.Destination}}{{end}}{{end}}'
docker exec -u www-data hoa_web php -r '$p = "/var/hoakit-retirements"; if (!is_dir($p) || !is_writable($p)) { fwrite(STDERR, "Private storage is missing or not writable.\n"); exit(1); } echo "Private storage is writable.\n";'
```

Expect the host retirement directory mapped to `/var/hoakit-retirements`, followed
by `Private storage is writable.` No new mount is needed when that check passes.
If the mapping is blank or the check fails, stop and repair the retirement mount
before proceeding. Do not substitute a public directory or `/tmp`.

#### Step 3: Create the publishing credential once (VPS)

This block refuses to replace an existing credential. If it reports that the file
already exists, do not delete it or regenerate it; use the existing file unless
you are intentionally rotating the credential on both installations.

```bash
(
    set -eu
    umask 077
    set -C
    openssl rand -hex 32 > /srv/hoakit-data/retirements/catalog-import-token
    chown 33:33 /srv/hoakit-data/retirements/catalog-import-token
    chmod 600 /srv/hoakit-data/retirements/catalog-import-token
)
```

UID/GID `33:33` is `www-data` in the supplied production image. Verify readability
without displaying the credential:

```bash
docker exec -u www-data hoa_web php -r '$p = "/var/hoakit-retirements/catalog-import-token"; if (!is_readable($p) || strlen(trim(file_get_contents($p))) < 32) { fwrite(STDERR, "Credential file check failed.\n"); exit(1); } echo "Credential file is readable and long enough.\n";'
```

Never run `cat` on the credential or paste its contents into a chat.

#### Step 4: Identify the receiving account and edit the existing settings (VPS)

List eligible live accounts using the app's existing database connection. This
prints account IDs and email addresses, not database passwords:

```bash
docker exec -w /var/www/html hoa_web php -r 'require "vendor/autoload.php"; require "docs_factory/config.php"; require "hoa_kit_db.php"; $rows = HOAKit\Db::fetchAll("SELECT u.uid, u.login_email FROM users u JOIN user_info ui ON ui.uid = u.uid WHERE u.user_type = ? AND u.is_suspended = 0 AND ui.enable_author_mode = 1 AND ui.enable_publishing = 1", [USER_TYPE_ADMIN]); foreach ($rows as $row) { echo $row["uid"], "\t", $row["login_email"], PHP_EOL; } if (!$rows) { fwrite(STDERR, "No eligible account. Enable the intended account permissions in Site Administration first.\n"); exit(1); }'
```

Choose the account that should own imported catalog entries. Do not assume its ID
matches the Mac's account ID. Then back up and edit the existing server `.env`:

```bash
cd /var/www/html
cp -p .env "/root/hoakit-env-before-catalog-import-$(date +%Y%m%d-%H%M%S)"
nano .env
```

Add or update these entries, replacing `YOUR_LIVE_ACCOUNT_ID` with the numeric ID
just verified. Do not create duplicate entries:

```dotenv
CATALOG_IMPORT_AUTHOR_ID=YOUR_LIVE_ACCOUNT_ID
CATALOG_IMPORT_TOKEN_FILE=/var/hoakit-retirements/catalog-import-token
```

Save with **Control-O**, press **Enter**, then exit with **Control-X**. Retain the
other settings unchanged:

```bash
chmod 600 /var/www/html/.env
```

The file path is the **container** path, not the host's `/srv/hoakit-data` path.
Compose already sets `CATALOG_IMPORT_PRIVATE_DIR=/var/hoakit-retirements`.
Leave `CATALOG_IMPORT_TOKEN` unset or empty when using the file; a nonempty direct
value overrides it. The receiving account is checked afresh on every import.

#### Step 5: Install the new Apache settings (VPS)

```bash
cd /var/www/html
docker compose -f docker-compose.prod.yml config --quiet
docker compose -f docker-compose.prod.yml build web
docker compose -f docker-compose.prod.yml up -d --force-recreate web
docker compose -f docker-compose.prod.yml ps
docker exec hoa_web apache2ctl -t
docker exec hoa_web a2query -c hoakit-catalog-import
```

Run each command only after the preceding command succeeds. Expect the container
to be `Up`, Apache syntax to be valid, and `hoakit-catalog-import` to be enabled.
The restart briefly interrupts the website.

The image installs `docker/catalog-import.conf`: a 200 MiB ZIP limit, a 210 MiB
multipart-request limit at the import endpoint, and HTTP denial of temporary
catalog activation/previous-copy directories. Synchronizing PHP files or running
only `docker compose restart` does not install these changes or refresh settings.

Confirm the receiving-account setting and credential without printing the secret:

```bash
docker exec -u www-data -w /var/www/html hoa_web php -r 'require "vendor/autoload.php"; require "docs_factory/config.php"; require "hoa_kit_db.php"; require "docs_factory/utilities/catalog_deployment.php"; $id = (int)getenv("CATALOG_IMPORT_AUTHOR_ID"); requireCatalogDeploymentAdministrator($id); if (strlen(catalogDeploymentCredential("CATALOG_IMPORT_TOKEN")) < 32) { fwrite(STDERR, "Publishing credential check failed.\n"); exit(1); } echo "Import account and credential checks passed for author ", $id, ".\n";'
```

#### Step 6: Allow larger uploads through Nginx (VPS)

Find the enabled virtual-host configuration for `www.hoakit.org`:

```bash
ls -l /etc/nginx/sites-enabled/
grep -n 'server_name' /etc/nginx/sites-enabled/*
```

Open the corresponding file under `/etc/nginx/sites-available/` with `nano`,
substituting its actual filename:

```bash
nano /etc/nginx/sites-available/YOUR_SITE_CONFIG
```

Inside the existing HTTPS `server` block that serves `www.hoakit.org`, add the
following **alongside**, not inside, `location /`. If this exact location already
exists, update it instead of adding a duplicate:

```nginx
location = /docs_factory/utilities/catalog_import.php {
    client_max_body_size 210m;
    proxy_pass http://127.0.0.1:80;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto https;
    proxy_read_timeout 210s;
}
```

Keep the existing certificates, `location /`, and default upload limit. Save and
exit, then validate before reloading:

```bash
nginx -t && systemctl reload nginx
```

Expect a successful configuration test. On failure, correct the reported file and
line before reloading. The receiver trusts a forwarded HTTPS marker only from the
loopback reverse proxy. Do not relax that check for another hosting arrangement.

#### Step 7: Copy the credential to private Mac storage (Mac)

Open a **new local Terminal window**; keep the VPS session separate. Start Bash
so the account prompt below works even if your usual Mac shell is Zsh:

```bash
bash
```

Identify the account running MAMP's Apache worker processes:

```bash
ps -axo user,pid,command | grep '[h]ttpd'
```

Read the **first column**, which contains the account name. The second column is
the process ID, not the account. For example:

```text
root       3960 /Applications/MAMP/Library/bin/httpd ...
gbmarkle   3961 /Applications/MAMP/Library/bin/fcgi- ...
gbmarkle   3962 /Applications/MAMP/Library/bin/httpd ...
gbmarkle   3963 /Applications/MAMP/Library/bin/httpd ...
```

In this example, the account to use is **`gbmarkle`**: it runs the Apache worker
processes and the FastCGI process. Ignore the `root` line; that is Apache's parent
process. Your installation may use a different Mac login or a dedicated account,
so use the worker account shown in **your** output. If several non-root accounts
appear and you cannot identify the one serving this host, stop and confirm it in
MAMP Pro before setting file permissions.

Run the prompt below. When it displays `MAMP Apache worker account:`, type only
the account name (for this example, `gbmarkle`) and press **Enter**. Do not type a
process ID, the full output line, or quotation marks:

```bash
read -r -p "MAMP Apache worker account: " MAMP_PHP_USER
id "$MAMP_PHP_USER"
```

The `id` command should report the same account name, for example
`uid=501(gbmarkle)`; the numeric ID may differ. If it says the user does not exist
or shows the wrong name, repeat the prompt with the correct account.

Keep using this same Terminal window so `MAMP_PHP_USER` remains set. After `id`
confirms the account, create a private folder outside the project:

```bash
sudo install -d -o "$MAMP_PHP_USER" -g staff -m 700 /Users/Shared/HOAKit-private
sudo scp root@YOUR_VPS_ADDRESS:/srv/hoakit-data/retirements/catalog-import-token /Users/Shared/HOAKit-private/catalog-remote-token
sudo chown "$MAMP_PHP_USER":staff /Users/Shared/HOAKit-private/catalog-remote-token
sudo chmod 600 /Users/Shared/HOAKit-private/catalog-remote-token
sudo -u "$MAMP_PHP_USER" test -r /Users/Shared/HOAKit-private/catalog-remote-token && echo "Mac credential file is readable."
```

Run each command only after the previous succeeds. Verify the SSH host identity
through your trusted server records if prompted; do not bypass host-key checking.
The VPS host path, not its container path, is used by `scp`.
If root SSH/SFTP is disabled, have your technical contact arrange an authorized
encrypted transfer without making the server credential world-readable.

#### Step 8: Configure the development host in MAMP Pro (Mac)

In MAMP Pro, open the settings for the development site:

1. Select *the  MAMP site server* in the **Sites** list on the left.
2. Click the **Web Server** tab at the top.
3. Select **Apache** beneath that tab.
4. Find the **Directive `<VirtualHost>`** section and its **Additional parameters**
   text box. Use this lower box, **not** the similarly named box under
   **Directive `<Directory>`**.

This is a site-specific text box in the MAMP Pro window, not a file to find and
not the **Tools > Apache** area. Preserve any existing parameters and add:

```apache
SetEnv CATALOG_REMOTE_URL https://hoakit.org
SetEnv CATALOG_REMOTE_TOKEN_FILE /Users/Shared/HOAKit-private/catalog-remote-token
```

These are Apache directives, not Bash commands or entries for the VPS `.env`.
Use MAMP Pro's supported host configuration editor, outside the document root;
do not edit its generated configuration file, which MAMP may overwrite.
Do not set a nonempty `CATALOG_REMOTE_TOKEN` elsewhere when using the file.
Save the host configuration and restart MAMP's servers.

`CATALOG_REMOTE_URL` must be an HTTPS origin without credentials, path, query or
fragment. The browser receives the origin and setup status, never the credential.

Use the hostname covered by the receiving server's TLS certificate. For this
installation, use `https://hoakit.org`, not `https://www.hoakit.org`: the deployed
certificate does not cover the `www` name. If a submission reports
"no alternative certificate subject name matches target hostname", correct this
directive in the same MAMP editor and restart MAMP's servers. A configured
directive overrides the application's default destination, so updating application
code alone does not correct an existing `www` setting. Do not disable certificate
verification or rely on a redirect to fix a TLS hostname mismatch.

#### Step 9: Verify without publishing (Mac)

This unauthenticated request intentionally omits the credential:

```bash
curl -sS -X POST -w '\nHTTP %{http_code}\n' https://hoakit.org/docs_factory/utilities/catalog_import.php
```

Expect HTTP `403` and a JSON credential-rejection message. An HTML page, redirect,
`404`, or TLS failure needs investigation. A `403` confirms only the rejection
path; it does not prove authenticated publishing works.

In the local browser:

1. Sign in as an administrator with author/publishing permission, enable
   **Author Mode**, and reload the app.
2. Open **Publish**. Run **Test Publish** for the intended customized publication,
   then click **Publish…** in that publication's row. Fixed-download publications
   use the app's download-readiness check instead.
3. The app switches to the packaging screen headed **Template Ready for Packaging**.
   This is a heading, not a control to click or a separate menu item. Confirm the
   displayed template name and path.
4. Under **Publication destination**, confirm that
   **Live website — https://hoakit.org** is selectable. If it is disabled,
   read the setup message before proceeding. **Local development catalog** is the
   default selection, with **Publish to Local Catalog** on the rightmost button.

These checks do not publish anything. To test the authenticated upload, continue
only with an approved template:

1. Click **Finalize Publication Info**, review the dialog, and save any changes
   with **Save Publication Properties**.
2. Click **Package Template** and wait for its green check mark. Repackage if
   template files or publication properties change afterward.
   Both local and live publishing remain disabled until this step succeeds in
   the current template selection. Failed or in-progress packaging does not
   enable submission. Selecting another template or saving publication properties
   invalidates the package-ready state; an existing ZIP alone is not sufficient.
3. Select **Live website — https://hoakit.org**. The rightmost button changes
   to **Publish to Live Website…**, with **Don't show in catalog yet** beside it.
4. Click **Publish to Live Website…** to upload and validate privately. Successful
   preparation reveals a review panel on this same screen, including the receiving
   author account and publications. A spinner beneath the publishing button
   runs during preparation, confirmation, and status checks. The upload progress
   bar reports actual PHP cURL transfer measurements from this Mac to the VPS:
   percentage, decimal MB sent and total, average speed, elapsed time, and an
   estimated remaining upload time. The total includes multipart request overhead.
   After upload reaches 100%, the page reports that it is waiting for validation;
   this is not publication success. Progress, errors, and results appear beneath
   the action controls. A ready review is not a completed catalog publication.
5. Review the details and the visibility checkbox. Unless you have already changed
   it, preparation sets it to reflect existing visibility. Checked
   means hidden, unchecked means shown, and mixed means the package has both.
   Leaving it unchanged preserves each existing publication's settings; new
   publications default to shown. Checking it explicitly hides all publications
   in the package; clearing it explicitly shows them all.
   **Cancel preparation** dismisses the review without
   publishing. **Confirm Live Publication** is the separate confirmation that
   changes the live catalog; click it only when that change is authorized.
   The action row places **Cancel preparation** first, followed by **Check live
   publication status** and **Confirm Live Publication**. Finalize, Package, and Publish stay disabled while a
   prepared release awaits confirmation, including after an uncertain response.
   Cancel preparation or obtain a successful publication result to unlock them.
   Status checking remains available after success.

The check marks beneath **Finalize Publication Info** and **Package Template**
do not establish live publication. Read the final submission result. The
**Check live publication status** button becomes available after a release is
prepared; use it to check the release if the confirmation response is lost.
**Return to Publish** returns to the publication list.

Preparation allows up to 10 minutes for upload and the validation response;
the connection must be established within 15 seconds. Status checks allow
30 seconds, while final confirmation retains its three-minute limit. A 92 MB
package needs more than three minutes on an upload connection slower than about
4.1 Mbps. At 2 Mbps, upload alone takes about 6.1 minutes; at 1.5 Mbps,
about 8.2 minutes, leaving less time for validation. Below roughly 1.23 Mbps,
upload alone exceeds the ten-minute limit. Time estimates fluctuate on shared Wi-Fi, and a network or server
timeout can still end a request before the application's limit.

Progress streams from the authenticated local PHP endpoint as newline-delimited
JSON; it does not expose the server credential. Local PHP output buffering and
compression are disabled for this stream, and the response requests that a
reverse proxy not buffer it. If progress arrives all at once, check buffering
and compression in the local web-server/proxy configuration. No live receiver
changes are needed for this progress feature.

An upload or validation failure before a review appears does not activate the
package. The page retains the last reported measurements to help identify where
preparation stopped. Retry preparation when the connection is suitable. After
an uncertain final confirmation, use **Check live publication status** instead
of immediately preparing another release.

An external secret manager may inject `CATALOG_IMPORT_TOKEN` and
`CATALOG_REMOTE_TOKEN` directly instead of using files. Direct values take
precedence. Rotate the credential on both installations, then recreate/restart
the relevant services. Removing the credential or disabling the bound live
account prevents further imports.

### Activation, recovery and retention

If an authenticated request reports an invalid deployment credential, do not
print the token or immediately regenerate it. Compare the Mac and VPS credential
files using SHA-256 fingerprints and check for a nonempty direct-token environment
setting, which overrides the file. The receiver checks the standard PHP
authorization variables, then the original request headers when those variables
are empty; some Apache installations expose bearer credentials only through the
original headers. Keep the receiver PHP code current. Its authentication log
distinguishes a missing/short receiver credential, a missing Authorization header,
and a mismatched credential without recording the token.

Updates preserve catalog IDs and pin ordering. Administrator visibility and author
withdrawal are also preserved unless the administrator explicitly changes the
live visibility checkbox. A hide choice sets author withdrawal without clearing
administrator approval. A show choice enables the entry and clears author
withdrawal. The visibility change and package activation share one database
transaction; repeated confirmation returns the original receipt without changing
visibility again. The result explicitly distinguishes installation from public
visibility. Hiding catalog entries is not access protection for installed files.
Live releases must have valid metadata,
must retain existing catalog publication keys, and cannot replace a template
frozen for retirement. A changed local ZIP or changed live catalog requires
fresh preparation and review.

If a confirmation response is lost, use **Check live publication status** before
preparing another release. Repeating a completed confirmation returns its stored
receipt instead of republishing. An interrupted `applying` release is not retried
automatically: an administrator must check the catalog, database, and preserved
files before deciding how to recover.

Release-copy verification follows the same exclusions as the copy operation:
system metadata, names containing " copy", and Finder/iCloud numbered conflict
copies whose base sibling exists (for example, `examples 2` beside `examples`).
Numbered files without a base sibling remain included. These exclusions do not
permit changes to retained publication files; their contents are still verified.
Resource copying, including the image/CSS copies under `examples`, uses the same
exclusions and prunes excluded directory subtrees. The final ZIP pass also applies
them, so Finder metadata recreated after copying is not archived. If an older
package is rejected for a hidden path such as `images-md/.DS_Store`, click
**Package Template** again with the updated packager before retrying the upload.
Do not relax the receiver's hidden-path checks.

When repackaging, macOS Finder may recreate `.DS_Store` while the old package
folder is being removed. Cleanup makes at most three directory-removal attempts,
removing only newly appeared OS metadata between attempts. Unexpected files or
directories stop cleanup rather than being silently deleted.

Uploads and release records are private under
`catalog-import/<author>/<release>` within the retirement mount. ZIP validation
limits expansion to 512 MiB and 10,000 entries; rejects unsafe/hidden paths,
links, case collisions, encrypted archives, and executable server files; and
verifies extracted sizes and CRCs. Allow disk space for staging, a candidate
copy, and the previous release/backup. Database failures restore the previous
live folder; post-commit cleanup failures are reported as warnings.

Successful imports remove the uploaded ZIP and extracted staging package.
A previous release is retained privately for recovery. Preparing another release
prunes ready stages older than 24 hours and completed records/backups older than
seven days **for the configured author**. This is activity-driven pruning, not a
guaranteed seven-day daily deletion schedule; several backups may coexist.
Failed/interrupted records remain for investigation. No editable author working
copy is created on the VPS.

### Focused checks

Run with the installation's PHP 8.2+ executable:

```bash
php docs_factory/tests/catalog_package_import_test.php
php docs_factory/tests/catalog_deployment_endpoints_test.php
node docs_factory/tests/catalog_deployment_ui_test.js
php docs_factory/tests/package_manifest_test.php
php docs_factory/tests/package_cleanup_test.php
php docs_factory/tests/publication_catalog_test.php
php docs_factory/tests/catalog_freeze_endpoints_test.php
node docs_factory/tests/package_submission_status_test.js
```

The database tests shadow real tables with connection-local temporary tables.
The HTTP test uses its own loopback fixture and private temporary directories;
it never deploys to the VPS. A real live publishing smoke test should use an
explicitly approved test template after the one-time setup.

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
- `docs_factory/tests/` and temporary test sandboxes at the repository root
  (`.author-catalog-test-*`, `.catalog-freeze-*`, `.catalog-rsync-*`,
  `.catalog-submit-*`, `.package-manifest-*`). The post-deploy render check uses
  `docs_factory/utilities/render_check.php` and `docs_factory/gendocs/render_check/`,
  which remain deployable. Exclusion does not remove existing server copies.
- Generated ZIP downloads directly under `docs_factory/gendocs/`, OS metadata,
  `_notes/` editor folders, and the legacy `docs_factory/images copy delete this/`
  backup. Existing excluded copies on the server are preserved, not cleaned up
  by a code deploy.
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

Dry-run lines can describe metadata changes rather than changed code: `p` marks
permissions, `t` timestamps, and `+++++++++` a new item. Permission-only differences
can recur because deployment normalizes the VPS file permissions after syncing.
Review the actual paths and the deletion summary, not just the length of the list.

`deploy.sh` refuses to run if any of `docs_factory/userfiles/`, `docs_factory/publications/`,
or `docs_factory/authorfiles/` is missing from `deploy-exclude.txt`. After relocation the
data isn't in the synced folder at all; the excludes remain as a second safeguard for the
empty mount points.

`rsync`'s `--exclude-from` does **not** support git-style `!` negation — another reason
single templates go through `deploy-template.sh`, which syncs the selected folder and
its required shared masters, rather than through include/exclude exceptions to the
whole-repo sync.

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

- **Schedule:** `hoakit-offsite-backup.timer` runs `scripts/vps_offsite_backup.sh` at
  2:30 a.m. in the server timezone, or in the timezone specified by `OFFSITE_TIMEZONE`
  in the off-site settings. Set it to `America/Los_Angeles` for Pacific time; on the
  spring clock-change day, the Pacific backup runs at 3:00 a.m. instead. For other
  timezones, 2:30 a.m. may not occur on the spring transition day. A persistent timer
  catches up after downtime. Rerun setup after changing the timezone; setup replaces the
  original unmodified backup cron job with the timer and refuses to remove a customized
  cron job. The backup dumps the database to plain SQL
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
  `AWS_SECRET_ACCESS_KEY`, and optionally `ALERT_EMAIL` and `OFFSITE_TIMEZONE`. restic uses B2's S3-compatible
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
deployed code each time, so `./deploy.sh --live` updates it; re-run `./server-ops.sh setup` only when `scripts/vps_ops_setup.sh` or the compose mount changes (it installs
`hoakit-ops.path`, `hoakit-ops-status.timer`, and `hoakit-housekeeping.timer`).

**Still command-line only, on purpose:** database restores (all-or-nothing for every
association), restoring from `/srv/hoakit-backups/` (including undoing a `replace`),
server rebuilds, off-site setup, and migrations. Each is rare and high-stakes, and
belongs with someone who can read the output.

## Data Retention (what cleans itself up)

Each kind of accumulating file is limited by the code that writes it, so limits hold on
every machine without a separate cleanup job. Settings are in `docs_factory/config.php`
unless noted.

| What                                                                                       | Limit                                             | Setting                                                                                                      |
| ------------------------------------------------------------------------------------------ | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| Composition working files (`documents/<folder>/.composition/`)                           | 30 days                                           | `$composition_retention['working_files_days']` (env `COMPOSITION_WORKING_FILES_DAYS`)                    |
| Composition reports (`documents/<folder>/reports/Report_Composition*.md`)                | 90 days                                           | `$composition_retention['reports_days']` (env `COMPOSITION_REPORTS_DAYS`)                                |
| Test-publish output at the top of each template folder (HTML/PDF/Word/LaTeX, `*_html_support/`; legacy `*_files/`) | 60 days on the server; kept on developer machines | `$publish_config['cleanup_config']['test_output_days']` (0 when `.env` `APP_ENV` isn't `production`) |
| HTML download packages (`temp_package/html_pkg_*` under user documents or author templates; legacy `temp/` is also checked) | 1 day | `cleanup_config['temp_file_max_age']` |
| `*_pre-optimized.md` debug snapshots                                                     | 30 minutes                                        | `cleanup_config['test_debug_file_max_age']`                                                                |
| Uploaded governing documents                                                               | Normal mode: 12 months; Author-mode test files: no age limit | `$governing_suggestions_config['retention_months']` (Normal mode)                                  |
| Governing-document run history                                                             | newest 100                                        | `$govdoc_run_history_limit`                                                                                |
| AI spend ledgers (`spend_ledgers/` in the AI state folder)                               | 30 days                                           | `AiSpendLedger`                                                                                            |
| AI call calibration (`extraction_calibration.json` in the AI state folder)               | newest 60 samples per flow                        | `AiCallCalibrator::SAMPLE_LIMIT`                                                                           |
| App log (Apache/PHP, read by Recent Errors)                                                | 5 files of 10 MB                                  | `logging` in `docker-compose.prod.yml`                                                                   |
| Dashboard job records                                                                      | newest 50                                         | `JOB_HISTORY` in `scripts/vps_ops_agent.py`                                                              |
| Pre-deploy snapshots (`/srv/hoakit-backups/`)                                            | newest 10                                         | `HOAKIT_BACKUP_KEEP` in `scripts/deploy_common.sh`                                                       |
| Off-site snapshots (Backblaze)                                                             | 14 daily, 8 weekly, 12 monthly                    | `scripts/vps_offsite_backup.sh`                                                                            |
| Off-site backup log                                                                        | rotated weekly                                    | `/etc/logrotate.d/hoakit-offsite-backup`                                                                   |
| systemd journal                                                                            | Ubuntu default (10% of disk, at most 4 GB)        | `/etc/systemd/journald.conf`                                                                               |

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

HTML publishing reuses a readable support folder beside each HTML file, such as
`Users Guide_html_support/`, and updates the HTML links accordingly. Keep this folder
with its HTML file when copying or downloading it. Housekeeping removes old,
generated `temp_hoakit_..._files/` folders only when no HTML file in the template
tree references them; folders less than one day old are retained to protect active work.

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
  the running container and installing there: `docker compose -f docker-compose.prod.yml exec web composer install --no-dev --optimize-autoloader` (re-run after any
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
