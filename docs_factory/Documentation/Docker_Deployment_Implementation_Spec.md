# Docker Deployment Implementation Spec

> **Superseded by `Deployment_Guide.md`.** In particular, `Dockerfile.web` is not the
> "PHP + extensions only" skeleton described below — it already builds and has been
> verified to include the full R/Pandoc/TinyTeX/ImageMagick toolchain. Kept here for
> historical context only.

This spec turns the architecture draft into an implementation-ready baseline.

## Goal

Package and run the app with reproducible services and persistent data, with minimum surprise for a new administrator.

## Service Topology (Compose)

- `web`: Apache + PHP + app code
- `db`: MySQL 8
- `convert`: R + Pandoc + TeX stack for document generation (Phase 2)
- `scheduler`: periodic jobs (Phase 3)
- `proxy`: optional reverse proxy/TLS for production

## Baseline Compose Skeleton

```yaml
version: "3.9"

services:
  web:
    build:
      context: .
      dockerfile: Dockerfile.web
    container_name: hoa_web
    depends_on:
      - db
    env_file:
      - .env
    environment:
      APP_ENV: ${APP_ENV:-development}
      DB_HOST: db
      DB_PORT: 3306
      DB_NAME: ${DB_NAME}
      DB_USER: ${DB_USER}
      DB_PASSWORD: ${DB_PASSWORD}
      AI_API_KEY: ${AI_API_KEY:-}
      AI_MODEL: ${AI_MODEL:-claude-sonnet-4-20250514}
      AI_PROMPT_VERSION: ${AI_PROMPT_VERSION:-1.0}
      AI_SOFT_BUDGET_ALERT_USD: ${AI_SOFT_BUDGET_ALERT_USD:-10.0}
      AI_API_BASE: ${AI_API_BASE:-https://api.anthropic.com/v1}
      AI_TIMEOUT_SECS: ${AI_TIMEOUT_SECS:-30}
    ports:
      - "8080:80"
    volumes:
      - ./:/var/www/html
      - userfiles_data:/var/www/html/docs_factory/userfiles
      - authorfiles_data:/var/www/html/docs_factory/authorfiles
      - gendocs_data:/var/www/html/docs_factory/gendocs

  db:
    image: mysql:8.0
    container_name: hoa_db
    command: --default-authentication-plugin=mysql_native_password
    env_file:
      - .env
    environment:
      MYSQL_DATABASE: ${DB_NAME}
      MYSQL_USER: ${DB_USER}
      MYSQL_PASSWORD: ${DB_PASSWORD}
      MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
    ports:
      - "3307:3306"
    volumes:
      - db_data:/var/lib/mysql
      - ./database:/docker-entrypoint-initdb.d:ro

  convert:
    build:
      context: .
      dockerfile: Dockerfile.convert
    container_name: hoa_convert
    env_file:
      - .env
    volumes:
      - ./:/var/www/html
      - userfiles_data:/var/www/html/docs_factory/userfiles
      - authorfiles_data:/var/www/html/docs_factory/authorfiles
      - gendocs_data:/var/www/html/docs_factory/gendocs
    profiles: ["convert"]

  scheduler:
    build:
      context: .
      dockerfile: Dockerfile.scheduler
    container_name: hoa_scheduler
    env_file:
      - .env
    depends_on:
      - web
    volumes:
      - ./:/var/www/html
      - authorfiles_data:/var/www/html/docs_factory/authorfiles
      - gendocs_data:/var/www/html/docs_factory/gendocs
    profiles: ["scheduler"]

volumes:
  db_data:
  userfiles_data:
  authorfiles_data:
  gendocs_data:
```

## Volume and Path Mapping (from app config)

These are derived from `APP_ROOT` path segments in `docs_factory/config.php`.

| App path segment | Host path (repo-relative) | Container path |
|---|---|---|
| `userfiles_segment` | `docs_factory/userfiles` | `/var/www/html/docs_factory/userfiles` |
| `authorfiles_segment` | `docs_factory/authorfiles` | `/var/www/html/docs_factory/authorfiles` |
| `gendocs_segment` | `docs_factory/gendocs` | `/var/www/html/docs_factory/gendocs` |
| `utilities_segment` | `docs_factory/utilities` | `/var/www/html/docs_factory/utilities` |
| `publications_segment` | `docs_factory/publications` | `/var/www/html/docs_factory/publications` |

### Persistence recommendation

Persist at minimum:
- `/var/www/html/docs_factory/userfiles`
- `/var/www/html/docs_factory/authorfiles`
- `/var/www/html/docs_factory/gendocs`
- `/var/lib/mysql`

## Environment Variables Matrix

Create `.env.example` with placeholders.

| Variable | Required | Purpose | Example |
|---|---|---|---|
| `APP_ENV` | Yes | Runtime mode | `production` |
| `DB_NAME` | Yes | Application DB name | `hoa_kit` |
| `DB_USER` | Yes | DB app user | `hoa_app` |
| `DB_PASSWORD` | Yes | DB app password | `change_me` |
| `DB_ROOT_PASSWORD` | Yes | DB root password | `change_me_root` |
| `AI_API_KEY` | Phase 0+ | AI provider key | `sk-ant-...` |
| `AI_MODEL` | Phase 0+ | AI model id | `claude-sonnet-4-20250514` |
| `AI_PROMPT_VERSION` | Phase 0+ | Prompt tracking | `1.0` |
| `AI_SOFT_BUDGET_ALERT_USD` | Phase 0+ | Soft budget alert threshold | `10.0` |
| `AI_API_BASE` | Optional | API base override | `https://api.anthropic.com/v1` |
| `AI_TIMEOUT_SECS` | Optional | Request timeout | `30` |

## Dockerfiles (implementation targets)

### `Dockerfile.web`
- Base: `php:8.2-apache` (or `php:8.4-apache` if validated)
- Install PHP extensions used by app: `mysqli`, `curl`, `mbstring`, `json`, `zip`
- Enable Apache modules (`rewrite`, `headers`)
- Install Composer and run `composer install --no-dev --optimize-autoloader`
- Set document root to `/var/www/html`

### `Dockerfile.convert`
- Base: Ubuntu/Debian with R + Pandoc + TeX packages
- Include utilities needed by `convert_md.php`
- Mount same app volumes so conversion can read/write documents

### `Dockerfile.scheduler`
- Base: lightweight PHP CLI image
- Runs cron or a loop-based scheduler command
- Entry command calls scheduled maintenance scripts (future: AI checks)

## Development vs Production Profiles

### Development
- Bind-mount full source (`./:/var/www/html`)
- Enable debug-friendly config
- Optional: include `convert` profile only when testing publish pipeline

### Production
- Prefer immutable images and minimal bind mounts
- Keep only persistent data volumes mounted
- Add reverse proxy with TLS
- Disable verbose/debug flags

## Validation Checklist (first deployment)

1. Web app loads and login works
2. DB connection successful
3. File operations succeed for userfiles/authorfiles
4. Publish flow generates HTML/DOCX/PDF
5. Legal package pages load and write operations persist
6. AI Phase 0 endpoints work:
   - `action=getAIPhase0Status`
   - `action=testAIPhase0Connection` (system legal maint only)

## Backup and Recovery Baseline

- Nightly DB dump (`mysqldump`) to off-container storage
- Daily snapshot/backup of:
  - `docs_factory/userfiles`
  - `docs_factory/authorfiles`
  - `docs_factory/gendocs`
- Keep restore script tested and documented

## Known Open Decisions

1. MySQL vs MariaDB standardization
2. Apache inside `web` vs Nginx + PHP-FPM split
3. Convert service execution model (sync call vs queue)
4. Production host strategy (single VM vs orchestrated platform)

## Handoff Note

For novice operators, add a one-page runbook with:
- start/stop commands
- update workflow
- backup/restore steps
- troubleshooting quick checks
