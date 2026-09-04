# Docker Deployment Architecture (Draft)

> **Superseded by `Deployment_Guide.md`.** That document reflects what was actually built
> (single `web` image with the full toolchain, native MySQL, no `convert`/`scheduler`
> split). Kept here for historical context only.

This draft is a practical plan for packaging and deploying the app in a repeatable way.
It is written for a beginner audience and is intended to guide implementation later.

## Why Docker For This App

The app depends on more than PHP code:
- PHP runtime + web server
- MySQL database
- R + Pandoc + LaTeX toolchain for publishing
- background/scheduled jobs (future AI checks)

Docker packages those dependencies so deployment is predictable across machines.

## Recommended Service Layout (Docker Compose)

Use Docker Compose with these services:

1. `web`
- Runs Apache + PHP + app code
- Serves all pages and API endpoints
- Mounts volumes for persistent user/authored/generated files

2. `db`
- Runs MySQL (or MariaDB)
- Stores app database tables and user metadata
- Uses a persistent volume for data durability

3. `convert` (document conversion worker)
- Runs R, Pandoc, and LaTeX dependencies
- Handles heavy document conversion tasks (PDF/Word/HTML)
- Isolated from `web` to keep web image smaller and safer

4. `scheduler` (optional in initial deployment, required later)
- Runs cron-like jobs for periodic maintenance
- Future home for annual AI source checks and notification jobs

5. `proxy` (optional but recommended for production)
- Reverse proxy (Nginx/Caddy)
- TLS termination and security headers

## Data Persistence Plan

Use named volumes for persistent state:
- `db_data` -> MySQL database files
- `userfiles_data` -> user uploads/documents
- `authorfiles_data` -> author legal packages/templates
- `gendocs_data` -> generated documents, legal package cache/audit

This prevents data loss on container rebuilds.

## Environment Variables (minimum)

Keep secrets out of Git; use `.env` (or secret manager in production).

Core values:
- `APP_ENV` (development/production)
- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`
- `AI_API_KEY`
- `AI_MODEL`
- `AI_PROMPT_VERSION`
- `AI_SOFT_BUDGET_ALERT_USD`

## Build/Run Strategy

### Local development
- Use `docker-compose.yml` + bind mounts for source code
- Faster iteration, live code updates

### Production
- Build versioned images
- Use immutable app image + mounted persistent volumes
- Use a production override file (`docker-compose.prod.yml`)

## Deployment Bundle Checklist

For handoff/deployment, package:
- `docker-compose.yml`
- `docker-compose.prod.yml` (or profile-based variant)
- `Dockerfile.web`
- `Dockerfile.convert`
- `Dockerfile.scheduler` (when introduced)
- `.env.example` (no secrets)
- DB init scripts/migrations
- restore/backup scripts
- a short `DEPLOYMENT_RUNBOOK.md`

## Security Basics

- Run containers as non-root when possible
- Do not store API keys in committed files
- Restrict DB and conversion services to internal network only
- Apply container health checks and restart policies
- Add backup schedule for DB and user file volumes

## Suggested Rollout Path (low risk)

1. **Step 1: Containerize web + db only**
- Validate login, profile, edit, publish flows

2. **Step 2: Add convert service**
- Route publishing/conversion through dedicated container
- Verify PDF/Word/HTML output parity

3. **Step 3: Add scheduler**
- Introduce periodic jobs and alert hooks

4. **Step 4: Harden production**
- TLS proxy, backups, logs, and monitoring

## Notes For Future AI Phases

This architecture supports AI roadmap needs:
- scheduler can run annual source checks
- web service can host review queue UI
- secure env vars support provider keys
- persistent audit/log data remains versionable and reviewable

## Open Decisions (to finalize before implementation)

1. MySQL vs MariaDB image standard
2. Apache vs Nginx+PHP-FPM inside `web`
3. Single-host compose vs managed container platform
4. Backup target (local disk, object storage, managed backup)

## Quick Glossary (beginner)

- **Image**: a packaged runtime blueprint
- **Container**: a running instance of an image
- **Compose**: a file-driven way to run multiple containers together
- **Volume**: persistent storage outside container lifecycle
- **Reverse proxy**: front door that routes traffic to app containers
