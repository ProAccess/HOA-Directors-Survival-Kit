# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

Folders are **publication buckets**. `author_guide/` and `administrator_guide/` hold the
sources for the two published guides and are the only folders the sync utility mirrors into
the template. Everything else is internal and never published.

- **author_guide/** — Sources for the published **Authors Guide**.
	- `App_User_Guide.md` — The main manual for operating the app.
	- `AI_Phase0_Operator_Runbook.md` — Checklist for verifying AI Phase 0 configuration and connectivity.
	- `Jurisdiction_Author_System_Layers_Diagram.md` — Visual map of legal authority layers and author/system workflow layers.
	- `Cover_System/` — User guides and internal reference for the document cover subsystem.
- **administrator_guide/** — Sources for the published **Administrators Guide**.
	- `AI_Jurisdiction_Context_Engine/` — Canonical user guide and technical guide for the Jurisdiction Context Engine (Context Entries). Start here for anything jurisdiction-aware.
	- `rollout/` — Reusable rollout guidance and California source references.
- **internal/** — Never published: deployment specs, schemas, and implementation notes.
- **AI_Jurisdiction_Context_Engine_Rollout/** — Developer workbench **data**, not documentation: research queues, batch manifests, prompt packs, source registers, verification reports. Read and written by `legal_maint.php`, `admin_legal_packages.php`, and several CLI utilities, which hardcode this path — do not move or archive it.
- **Jurisdiction Context System Diagrams/** — Draw.io diagrams for Context Engine architecture, file structure, and workflow.
- **Template_Expression_QA/** — Regression fixtures for template expression evaluation (for example, `ifThenElse`).
- **Construction_Notes/** — In-progress and historical development notes. Not final documentation.

A file's location determines whether and where it publishes. To add a chapter to a guide,
create it in that guide's folder and add an `include()` line to the parent template — no
code change is needed.

## Key Files

- **AI_Jurisdiction_Context_Engine/README.md**
- Purpose: Canonical entry point for the Jurisdiction Context Engine documentation set (user guide chapter + technical guide).
- Scope: Supersedes the older "AI Legal Inserts" and "AI Legal Research and Language Synthesis" documentation sets, which were absorbed and removed per the Source Assimilation Rule described in that README.
- Notes: Resolve any conflicting guidance in favor of `administrator_guide/01_Technical_Guide.md`.

- **AI_Review_Log_Schema.json**
- Purpose: Defines required structure for AI review records (source checks, recommendations, human decisions, evidence, model metadata).
- Scope: Intended for backend validation and long-term audit consistency.
- Notes: Keep schema versioned; add fields in backward-compatible ways when possible.

- **author_guide/02_AI_Phase0_Operator_Runbook.md**
- Purpose: Provides operator-level verification steps for Phase 0 status and connection testing.
- Scope: Day-to-day validation and troubleshooting guidance.
- Notes: Keep aligned with UI labels and backend action names.

- **Docker_Deployment_Architecture_Draft.md**
- Purpose: Defines recommended service topology, persistence, environment strategy, and rollout path for containerized deployment.
- Scope: Draft architecture to guide implementation and handoff planning.
- Notes: Keep this as a living draft until deployment scripts are finalized.

- **Docker_Deployment_Implementation_Spec.md**
- Purpose: Converts architecture guidance into implementation-ready structure and checklists.
- Scope: Baseline for creating Dockerfiles, compose files, and deployment runbook.
- Notes: Keep synchronized with `docs_factory/config.php` path conventions and Phase 0 AI settings.

- **author_guide/appendices/A1_Jurisdiction_Author_System_Layers.md**
- Purpose: Helps new contributors separate legal authority hierarchy from template authoring/publishing workflow.
- Scope: Fast orientation aid and shared vocabulary for debugging and architecture discussion.
- Notes: Keep diagrams simple and update object notes when folder or workflow responsibilities change.

## Publishing These Guides Through The App

The two published guides are assembled by the `HOA_Directors_Survival_Kit` author template.
Their chapter sources are the files in `author_guide/` and `administrator_guide/`, mirrored
into the template as **generated build artifacts**.

- Canonical text lives here. Edit only these files.
- The template copies carry a `GENERATED FILE - DO NOT EDIT HERE` banner naming their source.

### Refresh command

```bash
php docs_factory/utilities/sync_guides_to_templates.php            # write
php docs_factory/utilities/sync_guides_to_templates.php --dry-run  # preview only
```

Run it after editing any guide source, and before test-publishing. It is idempotent — a
second run reports everything as `unchanged`.

### How the mirror works

```
Documentation/author_guide/        -> template sections/author_guide/
Documentation/administrator_guide/ -> template sections/administrator_guide/
```

Paths mirror exactly, so an `include()` path always reveals its canonical source. `README.md`
files are skipped, and a chapter's own `## Table Of Contents` is dropped because the parent
template generates one.

Either parent may include from either tree. That is how a shared chapter — the Technical
Guide and the Context Entries User Guide appear in both publications — is stored once and
published twice, with no duplicate copy to drift.

The utility also reconciles against the parents' `include()` lists and reports files that are
synced but included by nobody (staged, harmless) and files a parent includes but the sync did
not produce (a real error). It prunes template copies it no longer produces, so a renamed
source cannot leave a stale chapter behind.

### Why a copy and not a link

`validatePath()` resolves symlinks with `realpath()` and rejects any path outside the
templates base, so a symlink into `Documentation/` is denied. Hard links pass validation but
silently detach when an editor saves by write-and-rename, leaving a stale published copy with
no error. A one-way copy is the only safe option.

### Brace neutralization

These guides document template syntax, so they contain literal text such as `{assn_ID}` and
`{ifThenElse(...)}`. The expression engine protects fenced code blocks but **not** inline code
spans, so that text would be silently evaluated and replaced on publish. The utility rewrites
`{token}` to `[token]` outside fenced blocks, leaves pandoc attribute blocks (image options,
facelift markers) alone, and neutralizes unmatched braces — a lone `{` is especially dangerous
because the scanner pattern spans newlines and would swallow the document up to the next `}`.

To show template syntax verbatim in a published guide, put it in a fenced code block.

## Guidelines

- Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
- Use clear, descriptive filenames for all documents.
- When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
- Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
