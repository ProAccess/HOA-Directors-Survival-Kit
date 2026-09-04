# Documentation Index

This folder orginally was intended to contain all architectural, operational, and user-facing documentation for the Directors' Survival Kit application. Documentation was moved into docs_factory/author_files/1/templates/HOA_Directors_Survival_Kit/ directory, enabling convenient publishing using the app's own, powerful publishing capability.

## Structure

This folder holds internal engineering documentation only — deployment specs, schemas,
diagrams, implementation notes, and the jurisdiction rollout research workbench. It is never
published and nothing here is mirrored anywhere.

The two published guides (Authors Guide, Administrators Guide) are **not** in this folder.
They live directly in the `HOA_Directors_Survival_Kit` author template, which is their single
source of truth — see "The Two Published Guides" below.

* **Deployment_Guide.md** — Engineering reference for deploying and administering the
  production server (architecture decision and *why*, day-one setup, routine deploys,
  backups, troubleshooting). Update in place; it is not a change log. The step-by-step,
  non-technical version of the same process — what an administrator without a software
  background actually types — lives in the published Administrators Guide appendix
  (`HOA_Directors_Survival_Kit/appendices/Server_Deployment_Guide.md`); keep both in sync.
* **internal/** — Never published: deployment specs, schemas, and implementation notes.
* **AI_Jurisdiction_Context_Engine_Rollout/** — Developer workbench **data**, not documentation: research queues, batch manifests, prompt packs, source registers, verification reports. Read and written by `legal_maint.php`,   `admin_legal_packages.php`, and several CLI utilities, which hardcode this path — do not move or archive it.
* **Template_Expression_QA/** — Regression fixtures for template expression evaluation (for example,   `ifThenElse`).
* **Construction_Notes/** — In-progress and historical development notes. Not final documentation.

## The Two Published Guides

The Authors Guide and Administrators Guide are assembled by the `HOA_Directors_Survival_Kit`

author template at:

```
docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/
```

Edit chapter files **directly there** — there is no separate source folder and no sync step.
The master files at the template root, `Authors Guide.md` and `Administrators Guide.md` , each
contain an ordered list of `{requireOnce("...")}` calls — the same composition primitive
`Directors Handbook.md` uses. Reading order for each guide is defined once, in that list;
because order lives in the master file instead of the filename, chapter files are **not
numbered**, and the same chapter file can be required in a different position — or by the
other guide — without renaming anything.

* **sections/admin/** — Administrators Guide chapters (the canonical home for anything
  jurisdiction-aware — the Jurisdiction Context Engine / Context Entries):
  + `Jurisdiction_Context_Orientation.md` — Plain-language start-here chapter: what the Jurisdiction Context Engine is, the vocabulary it uses, and how legal content flows from research to a generated document. Read this first if you are new to the system.
  + `Technical_Guide.md` — Architecture and maintenance reference. Start here if you maintain the subsystem.
  + `Context_Entries_User_Guide.md` — Operator workflow chapter, shared with the Authors Guide.
  + `Rollout_Workflow.md`,  `Utility_Inventory.md`,  `Cross_Jurisdiction_Access_Strategy.md` — How to populate and expand jurisdiction coverage, and the CLI utilities that support it.
  + `Topic_Subtopic_Taxonomy_Guide.md`,  `Verify_Source_Process_Guide.md`,  `Composition_Tier_Implementation_Guide.md` — Deep-dive companions to the Technical Guide and Context Entries User Guide.
  + `Architecture_Diagrams.md` — Rendered illustrations for the Technical Guide and Composition Tier Implementation Guide.
* **sections/author/** — Authors Guide chapters:
  + `App_User_Guide.md` — The main manual for operating the app.
  + `AI_Phase0_Operator_Runbook.md` — Checklist for verifying AI Phase 0 configuration and connectivity.
  + `Cover_Normal_Mode.md`,  `Cover_Author_Mode.md`,  `Cover_System_Internal_Reference.md` — Cover subsystem: end-user guides for both modes, plus an internal troubleshooting reference.
  + `Context_Entries_User_Guide.md`,  `Technical_Guide_Excerpt.md` — Shared with the Administrators Guide.
  + `Jurisdiction_Author_System_Layers.md` — Visual map of legal authority layers and author/system workflow layers, for new contributors.
* **appendices/** — `Server_Deployment_Guide.md`: cookbook-style production deployment/ops guide for administrators without a technical background, shared with the Administrators Guide.
* **reference-rollout/** — California source-path references published alongside the Administrators Guide.
* **diagrams/** — Editable `.drawio` sources for the images shown in `Architecture_Diagrams.md`. Re-export after editing:

```bash
  drawio -x -f png -t -o "../images-md/<name>.png" "<name>.drawio"
```

* **images-md/** — Rendered images (including the diagram PNGs) and cover artwork used by published chapters, referenced as `images-md/<file>` from any chapter.

Either guide's master file may `{requireOnce(...)}` a chapter from either folder. That is how
a shared chapter — the Technical Guide excerpt and the Context Entries User Guide — is stored
once and published in both guides, with no duplicate copy to drift.

To add a chapter, create the file in `sections/admin/` or `sections/author/` and add a
`{requireOnce("sections/.../ChapterName.md")}` line to the relevant master file, in the
position where it should appear. No other code change is needed.

### Brace safety when documenting template syntax

These guides document template syntax, so they will contain literal text such as `{assn_ID}`

or `{ifThenElse(...)}` . Because these chapters are now processed by the real expression engine
when the guide is generated (not just mirrored as plain markdown), **any such example must be
fenced** — wrapped in a ``` code block — never left as bare inline text. The expression engine
protects fenced code blocks but does not protect inline code spans (single backticks); a bare
`{token}` outside a fence will be evaluated and silently replaced, and a lone unmatched `{` is
especially dangerous because the scanner spans newlines and can swallow the rest of the
document up to the next `}` . There is no longer an automatic neutralization step — this is now
the author's responsibility at write time.

### Why direct-edit instead of a separate source tree

Until 2026-08-20 these chapters lived in a separate `Documentation/author_guide/` and
`administrator_guide/` tree, mirrored into the template by a sync utility on every edit. That
utility is retired. Two real bugs came from the split (a stale-file prune gap, and a source/
target folder-name mismatch that made cross-guide links unresolvable after publish), and a
third incident — an editor autosaving a still-open tab onto an already-renamed path —
resurrected deleted duplicate files after the fact. None of these failure modes are possible
when there is only one copy.

## Key Files (this folder)

* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Jurisdiction_Context_Orientation.md**
* Purpose: Plain-language orientation to the Jurisdiction Context Engine for readers with no prior exposure to this system, including a glossary of its unusual vocabulary (Context Entry, jurisdiction fallback chain, system vs author layer).
* Scope: Read before the Technical Guide or the Context Entries User Guide.
* Notes: Keep this in sync if core vocabulary or the resolution flow changes; it is intentionally simpler prose than the Technical Guide.
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Technical_Guide.md**
* Purpose: Canonical maintainer entry point for the Jurisdiction Context Engine — architecture, resolver behavior, taxonomy, and safe-change playbooks.
* Scope: Supersedes the older "AI Legal Inserts" and "AI Legal Research and Language Synthesis" documentation sets, which were absorbed and removed under the Source Assimilation Rule below.
* Notes: Resolve any conflicting guidance across the admin chapters in favor of this file.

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
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/AI_Phase0_Operator_Runbook.md**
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
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/Jurisdiction_Author_System_Layers.md**
* Purpose: Helps new contributors separate legal authority hierarchy from template authoring/publishing workflow.
* Scope: Fast orientation aid and shared vocabulary for debugging and architecture discussion.
* Notes: Keep diagrams simple and update object notes when folder or workflow responsibilities change.

## Guidelines

* Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
* Use clear, descriptive filenames for all documents.
* When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
* Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
