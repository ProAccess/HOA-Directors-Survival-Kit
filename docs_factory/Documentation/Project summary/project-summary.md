---
title: HOA Directors' Survival Kit - Project Summary
date: 2026-05-12
version: 1.0
audience: Engineering Team, Architects, Stakeholders
---

## 1. Executive Summary
HOA Directors' Survival Kit is a PHP-based document authoring and publishing platform for HOA governance content, with separate user and author workflows. The system combines profile-driven Markdown templating, Symfony ExpressionLanguage evaluation, legal package maintenance, and an R/RMarkdown publishing pipeline. A central architecture decision is that `pages/profiler_form.php` is the main entry point and shared JavaScript scope host for major activity pages. The legal package subsystem adds a Check -> Review -> Apply -> Audit workflow that includes Anthropic-powered recommendation support and append-only audit logging. The repository also includes Dockerized runtime options for web, database, conversion, and scheduler services.

## 2. Architecture Overview
At runtime, the web app presents profile, creation, editing, and publishing workflows while coordinating MySQL metadata, file-based templates/content, and external render/AI services.

![Document Processing Workflow](diagrams/document-processing-workflow.drawio.png)

Core architectural characteristics:
- Main web app: PHP pages under `pages/` with session-based access control.
- Shared global JavaScript scope: `pages/profiler_form.php` includes `pages/generate.php`, `pages/edit.php`, `pages/publish.php`, and `pages/package_publish.php` in one loaded application shell.
- Expression processing: Symfony-first evaluation in `docs_factory/src/TemplateExpressionHandler.php` with JavaScript fallback in `pages/profiler_form.php`.
- Legal package maintenance: endpoint-driven subsystem in `docs_factory/utilities/legal_maint.php` with explicit permission guards.
- Multi-engine output generation: R/RMarkdown and Pandoc from `docs_factory/utilities/convert_md.php` and publish flows.

## 3. Processing Pipeline
Primary end-user flow:
1. Create profile and capture association data.
2. Select or generate documents from publication templates.
3. Edit content in CodeMirror-based editor.
4. Evaluate template expressions using Symfony-first logic.
5. Optionally run legal package maintenance and AI-assisted review.
6. Publish to DOCX, PDF, HTML, or LaTeX.

Lifecycle-level view:
- Input: profile values, publication metadata, legal package source material.
- Processing: template expression resolution, file reads/writes, legal recommendation staging.
- Output: rendered documents and persisted audit/check records.

## 4. Core Components
### 4.1 Key Files and Responsibilities
| Component | Location | Responsibility |
|---|---|---|
| Main entry point and shared JS runtime | `pages/profiler_form.php` | Loads activity pages, defines global dialogs/utilities, unified expression evaluation/error analysis helpers |
| Document generation page | `pages/generate.php` | Template selection and generation workflow |
| Document editor | `pages/edit.php` | CodeMirror editing, file browser, legal package panel UI |
| Publishing page | `pages/publish.php` | Output format selection and publish orchestration |
| Template evaluation engine | `docs_factory/src/TemplateExpressionHandler.php` | Symfony ExpressionLanguage custom functions and template processing |
| AI client | `docs_factory/src/AI/AnthropicClient.php` | Anthropic API calls, model fallback strategy, recommendation generation |
| Legal maintenance endpoint | `docs_factory/utilities/legal_maint.php` | Jurisdiction content CRUD, AI check runs, decision updates, application of accepted changes, audit endpoints |
| Environment and path config | `docs_factory/config.php` | Runtime constants, AI settings, path/url helpers, publish config |

### 4.2 Legal Package Maintenance Cycle
![Legal Package Maintenance Cycle](diagrams/legal-package-maintenance-cycle.drawio.png)

Observed workflow and API actions:
- Check: `runSourceValidityCheck`
- Review: `getCheckResults`, `updateCheckResultDecision`, `dismissCheckResult`
- Apply: `applyAcceptedDecisions`
- Audit: `appendAuditLog` writer plus `getAuditLog` reader

### 4.3 File and Jurisdiction Resolution Model
![File Organization and Jurisdiction Structure](diagrams/file-organization-jurisdiction-structure.drawio.png)

Resolution behavior in `legal_maint.php` combines layered jurisdiction lookup:
- Author layer jurisdiction/default/global
- System layer jurisdiction/default/global

This supports author overrides while preserving system-base fallback content.

## 5. API Contracts and Message Schemas
### 5.1 Legal Maintenance Endpoint Contract
Endpoint:
- `POST /docs_factory/utilities/legal_maint.php`

Common request envelope:
- JSON body containing `action` plus action-specific fields.

Representative actions:
| Action | Required fields | Result summary |
|---|---|---|
| `listJurisdictions` | optional `state_abbr` | Jurisdiction list plus derived default jurisdiction |
| `runSourceValidityCheck` | `jurisdiction`, optional `layer`, `category`, `topic_key` | Persists check run records and returns run metadata |
| `updateCheckResultDecision` | `jurisdiction`, `record_id`, `decision`, optional texts | Updates decision state and logs event |
| `applyAcceptedDecisions` | `jurisdiction`, optional `layer`, `dry_run` | Applies accepted text to snippet/section files and bumps version |
| `getAuditLog` | optional `limit`, `jurisdiction` | Returns recent append-only audit entries |

### 5.2 AI Integration Surface
![API Integration Points](diagrams/api-integration-points.drawio.png)

AI-related environment variables and controls observed in `docs_factory/config.php` and `docker-compose.yml`:
- `ANTHROPIC_API_KEY`
- `ANTHROPIC_MODEL`
- `ANTHROPIC_API_BASE`
- `ANTHROPIC_TIMEOUT_SECS`
- `AI_PROMPT_VERSION`
- `AI_SOFT_BUDGET_ALERT_USD`

## 6. Infrastructure and Deployment
### 6.1 Container Model
`docker-compose.yml` defines:
- `web`: PHP Apache app container (`Dockerfile.web`, PHP 8.2 base image)
- `db`: MySQL 8.0
- `convert`: optional conversion worker profile
- `scheduler`: optional scheduled task profile

Persistent volumes:
- `db_data`
- `userfiles_data`
- `authorfiles_data`
- `gendocs_data`

### 6.2 Runtime Considerations
- PHP baseline in container: 8.2 (`Dockerfile.web`), while Composer requirement is currently `>=8.0`.
- Core services depend on session state and writable filesystem paths under `docs_factory/userfiles`, `docs_factory/authorfiles`, and `docs_factory/gendocs`.
- AI features remain configuration-driven and should degrade gracefully when API key is unset.
- Publishing requires external conversion tooling and environment setup (R, Pandoc, related utilities) depending on target format.

## 7. Extension Patterns
### Add a New Template Expression Function
1. Add Symfony implementation in `docs_factory/src/TemplateExpressionHandler.php`.
2. Add JavaScript fallback implementation in `pages/profiler_form.php` evaluation context.
3. Update template-facing error message patterns in `docs_factory/src/template-error-messages.json` when needed.
4. Validate behavior in author mode expression evaluation paths.

### Add a New Legal Maintenance Action
1. Add new `action` branch in `docs_factory/utilities/legal_maint.php` switch.
2. Reuse `requireLegalMaint()` and optionally `requireSystemLegalMaint()` guards.
3. Persist operational events via `appendAuditLog` for traceability.
4. Expose UI controls from `pages/edit.php` legal panel and/or `pages/admin_legal_packages.php`.

### Add a New Jurisdiction
1. Create `rules.json` and topic files under `docs_factory/gendocs/legal_packages/jurisdictions/<country>/<region>/` or author layer equivalent.
2. Ensure topic keys align with `docs_factory/gendocs/legal_packages/manifest.json`.
3. Update jurisdiction mapping behavior (notably state mapping in `LegalPackageResolver` when applicable).

## 8. Rules and Anti-Patterns
Do:
- Treat `pages/profiler_form.php` as the architectural root for shared JavaScript behavior.
- Keep template evaluation function implementations synchronized between Symfony and JavaScript contexts.
- Preserve append-only audit behavior for legal maintenance workflows.
- Respect permission flags: `enable_author_mode`, `enable_legal_maint`, `enable_system_legal_maint`.

Avoid:
- Duplicating error-analysis logic across files that share global scope in ways that override one another.
- Editing experimental or copy files (names containing `copy` or `exper`) as production sources.
- Writing system-layer legal package content without the system legal maintenance permission.

## 9. Dependencies
### 9.1 Language and Framework Dependencies
| Category | Evidence | Notes |
|---|---|---|
| PHP runtime | `Dockerfile.web` | PHP 8.2 Apache image |
| Composer package | `composer.json` | `symfony/expression-language` |
| Autoload namespace | `composer.json` | `HOAKit\\` mapped to `docs_factory/src/` |
| MySQL | `docker-compose.yml`, DB connection files | MySQL 8.0 container; mysqli usage |
| JavaScript package | `package.json` | `xmldom` dependency present |

### 9.2 External Integrations
| Integration | Primary component | Purpose |
|---|---|---|
| Anthropic API | `docs_factory/src/AI/AnthropicClient.php` | AI connectivity test and recommendation generation |
| R/RMarkdown + Pandoc | publish/convert utilities | Multi-format document rendering |
| Bootstrap/Vue/CodeMirror | web UI pages | Profile forms and markdown editing UX |

## 10. Code Structure
High-level repository map (selected paths):

```text
.
|- pages/
|  |- profiler_form.php
|  |- generate.php
|  |- edit.php
|  |- publish.php
|  |- publications.php
|  |- admin.php
|  |- admin_legal_packages.php
|- docs_factory/
|  |- config.php
|  |- src/
|  |  |- TemplateExpressionHandler.php
|  |  `- AI/AnthropicClient.php
|  |- utilities/
|  |  |- legal_maint.php
|  |  |- file_functions.php
|  |  `- convert_md.php
|  |- gendocs/legal_packages/
|  |  |- manifest.json
|  |  |- jurisdictions/
|  |  |  |- us/default/
|  |  |  `- us/ca/
|  |  `- cache/
|  |- authorfiles/
|  `- userfiles/
|- Connections/hoa_kit_db.php
|- hoa_kit_db.php
|- docker-compose.yml
|- Dockerfile.web
`- composer.json
```

## 11. Database Schema (Inferred)
No SQL DDL file is present in this repository snapshot, so this section is inferred from application queries.

Likely core tables and observed fields:
| Table | Observed fields in code | Primary usage |
|---|---|---|
| `users` | `uid`, `login_email`, `pw_hash` | Authentication and session bootstrap |
| `user_info` | `uid`, `name_first`, `name_last`, `organization`, `enable_author_mode`, `enable_legal_maint`, `enable_system_legal_maint`, `enable_publishing` | Role/feature flags and profile metadata |
| `publications` | `pub_id`, `pub_author_ID`, `pub_title`, `pub_subtitle`, `pub_description`, `pub_filename`, `pub_enable`, `pub_category`, `pub_rating` | Template catalog and publication metadata |
| `published` | `user_id`, `pub_id`, `pub_category`, `origin`, `output_format` | Download/publish analytics and reporting |
| `associations` | `last_activity`, `total_downloads` (+ id fields inferred) | Admin statistics and usage trends |

## 12. User Roles and Access Control
![User Roles and Access Control](diagrams/user-roles-and-access-control.drawio.png)

Role behavior summary:
- Normal mode users can create/edit/publish documents using available templates.
- Author mode is controlled by `user_info.enable_author_mode` and unlocks template and advanced tooling.
- Legal maintenance features are permission-gated by `enable_legal_maint`.
- System-layer legal writes and privileged AI infrastructure checks require `enable_system_legal_maint`.
- `legal_maint.php` enforces access through `requireLogin`, `requireLegalMaint`, and `requireSystemLegalMaint`.
