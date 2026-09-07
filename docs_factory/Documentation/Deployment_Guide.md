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
(like syncing only `authorfiles/1/`), use ordered `--include`/`--exclude` rules:

```bash
rsync -avz --delete \
  --include='docs_factory/authorfiles/1/***' \
  --exclude='docs_factory/authorfiles/***' \
  --exclude-from="$(pwd)/deploy-exclude.txt" \
  ./ root@<host>:/var/www/html/
```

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

## Known Limitations / Not Yet Done

- **No TLS/reverse proxy configured.** The app currently serves plain HTTP on port 80.
  Add a reverse proxy (Caddy or Nginx) with Let's Encrypt before handling real user
  traffic or credentials.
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
