# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

Folders are **publication buckets**. `author_guide/` and `administrator_guide/` hold the
sources for the two published guides and are the only folders the sync utility mirrors into
the template. Everything else is internal and never published.

Chapter files are **not numbered**. Reading order for each guide is defined once, in one
place: the ordered list of `{requireOnce(...)}` calls in that guide's master template file
(see "Publishing These Guides Through The App" below). This is the same composition
primitive `Directors Handbook.md` uses to sequence its own chapters. Because order lives in
the master file instead of the filename, the same chapter file can be required in a
different position — or by a different guide entirely — without renaming anything.

* **author_guide/** — Sources for the published **Authors Guide**.
  + `App_User_Guide.md` — The main manual for operating the app.
  + `AI_Phase0_Operator_Runbook.md` — Checklist for verifying AI Phase 0 configuration and connectivity.
  + `Cover_Author_Mode.md`, `Context_Entries_User_Guide.md`, `Technical_Guide_Excerpt.md` — Author-facing chapters, the last two shared with the Administrators Guide.
  + `appendices/Jurisdiction_Author_System_Layers.md` — Visual map of legal authority layers and author/system workflow layers.
  + `Cover_System/` — User guides and internal reference for the document cover subsystem.
* **administrator_guide/** — Sources for the published **Administrators Guide**, and the canonical home for anything jurisdiction-aware (the Jurisdiction Context Engine / Context Entries).
  + `Jurisdiction_Context_Orientation.md` — Plain-language start-here chapter: what the Jurisdiction Context Engine is, the vocabulary it uses, and how legal content flows from research to a generated document. Read this first if you are new to the system.
  + `Technical_Guide.md` — Architecture and maintenance reference. Start here if you maintain the subsystem.
  + `Context_Entries_User_Guide.md` — Operator workflow chapter, shared with the Authors Guide.
  + `Rollout_Workflow.md`, `Utility_Inventory.md`, `Cross_Jurisdiction_Access_Strategy.md` — How to populate and expand jurisdiction coverage, and the CLI utilities that support it.
  + `Topic_Subtopic_Taxonomy_Guide.md`, `Verify_Source_Process_Guide.md`, `Composition_Tier_Implementation_Guide.md` — Deep-dive companions to the Technical Guide and Context Entries User Guide.
  + `reference-rollout/` — California source-path references published alongside the guide.
* **internal/** — Never published: deployment specs, schemas, and implementation notes.
* **AI_Jurisdiction_Context_Engine_Rollout/** — Developer workbench **data**, not documentation: research queues, batch manifests, prompt packs, source registers, verification reports. Read and written by `legal_maint.php`,  `admin_legal_packages.php`, and several CLI utilities, which hardcode this path — do not move or archive it.
* **Jurisdiction Context System Diagrams/** — Draw.io diagrams for Context Engine architecture, file structure, and workflow.
* **Template_Expression_QA/** — Regression fixtures for template expression evaluation (for example,  `ifThenElse`).
* **Construction_Notes/** — In-progress and historical development notes. Not final documentation.

A file's location determines whether and where it publishes. To add a chapter to a guide, 
create it in that guide's folder and add a `{requireOnce(...)}` line to the parent template, 
in the position where it should appear — no code change is needed.

## Key Files

* **administrator_guide/Jurisdiction_Context_Orientation.md**
* Purpose: Plain-language orientation to the Jurisdiction Context Engine for readers with no prior exposure to this system, including a glossary of its unusual vocabulary (Context Entry, jurisdiction fallback chain, system vs author layer).
* Scope: Read before the Technical Guide or the Context Entries User Guide.
* Notes: Keep this in sync if core vocabulary or the resolution flow changes; it is intentionally simpler prose than the Technical Guide.

* **administrator_guide/Technical_Guide.md**
* Purpose: Canonical maintainer entry point for the Jurisdiction Context Engine — architecture, resolver behavior, taxonomy, and safe-change playbooks.
* Scope: Supersedes the older "AI Legal Inserts" and "AI Legal Research and Language Synthesis" documentation sets, which were absorbed and removed under the Source Assimilation Rule below.
* Notes: Resolve any conflicting guidance across the administrator_guide chapters in favor of this file.

### Source Assimilation Rule

When material from an older or duplicate document is folded into a canonical chapter:
1. Validate that the source text still matches current implementation and terminology.
2. Merge the validated material into the canonical destination document.
3. If a source file is substantially absorbed, delete it rather than keeping duplicate prose in two places.
4. Retain only genuinely distinct source files (for example: active runbooks, schemas, or appendix references).

* **AI_Review_Log_Schema.json**
* Purpose: Defines required structure for AI review records (source checks, recommendations, human decisions, evidence, model metadata).
* Scope: Intended for backend validation and long-term audit consistency.
* Notes: Keep schema versioned; add fields in backward-compatible ways when possible.

* **author_guide/AI_Phase0_Operator_Runbook.md**
* Purpose: Provides operator-level verification steps for Phase 0 status and connection testing.
* Scope: Day-to-day validation and troubleshooting guidance.
* Notes: Keep aligned with UI labels and backend action names.

* **Docker_Deployment_Architecture_Draft.md**
* Purpose: Defines recommended service topology, persistence, environment strategy, and rollout path for containerized deployment.
* Scope: Draft architecture to guide implementation and handoff planning.
* Notes: Keep this as a living draft until deployment scripts are finalized.

* **Docker_Deployment_Implementation_Spec.md**
* Purpose: Converts architecture guidance into implementation-ready structure and checklists.
* Scope: Baseline for creating Dockerfiles, compose files, and deployment runbook.
* Notes: Keep synchronized with `docs_factory/config.php` path conventions and Phase 0 AI settings.

* **author_guide/appendices/Jurisdiction_Author_System_Layers.md**
* Purpose: Helps new contributors separate legal authority hierarchy from template authoring/publishing workflow.
* Scope: Fast orientation aid and shared vocabulary for debugging and architecture discussion.
* Notes: Keep diagrams simple and update object notes when folder or workflow responsibilities change.

## Publishing These Guides Through The App

The two published guides are assembled by the `HOA_Directors_Survival_Kit` author template.
Their chapter sources are the files in `author_guide/` and `administrator_guide/` , mirrored
into the template as **generated build artifacts**.

* Canonical text lives here. Edit only these files.
* The template copies carry a `GENERATED FILE - DO NOT EDIT HERE` banner naming their source.

### Refresh command

```bash
php docs_factory/utilities/sync_guides_to_templates.php            # write
php docs_factory/utilities/sync_guides_to_templates.php --dry-run  # preview only
```

Run it after editing any guide source, and before test-publishing. It is idempotent — a
second run reports everything as `unchanged` .

### How the mirror works

```
Documentation/author_guide/        -> template sections/author/
Documentation/administrator_guide/ -> template sections/admin/
```

Paths mirror exactly (only the two top-level folder names are shortened), so a `requireOnce(...)`

path always reveals its canonical source. `README.md` files are skipped, and a chapter's own
`## Table Of Contents` is dropped because the parent template generates one.

Either parent may require from either tree. That is how a shared chapter — the Technical
Guide and the Context Entries User Guide appear in both publications — is stored once and
published twice, with no duplicate copy to drift.

The utility also reconciles against the parents' `requireOnce(...)` lists and reports files that
are synced but required by nobody (staged, harmless) and files a parent requires but the sync
did not produce (a real error). It prunes template copies it no longer produces, so a renamed
source cannot leave a stale chapter behind.

### Why a copy and not a link

`validatePath()` resolves symlinks with `realpath()` and rejects any path outside the
templates base, so a symlink into `Documentation/` is denied. Hard links pass validation but
silently detach when an editor saves by write-and-rename, leaving a stale published copy with
no error. A one-way copy is the only safe option.

### Brace neutralization

These guides document template syntax, so they contain literal text such as `{assn_ID}` and
`{ifThenElse(...)}` . The expression engine protects fenced code blocks but **not** inline code
spans, so that text would be silently evaluated and replaced on publish. The utility rewrites
`{token}` to `[token]` outside fenced blocks, leaves pandoc attribute blocks (image options, 
facelift markers) alone, and neutralizes unmatched braces — a lone `{` is especially dangerous
because the scanner pattern spans newlines and would swallow the document up to the next `}` .

To show template syntax verbatim in a published guide, put it in a fenced code block.

## Guidelines

* Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
* Use clear, descriptive filenames for all documents.
* When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
* Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
