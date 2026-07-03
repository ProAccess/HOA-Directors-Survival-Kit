# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

- **README.md** — This file. High-level index and orientation.
- **AI_Jurisdiction_Context_Engine/** — Canonical user guide and technical guide for the Jurisdiction Context Engine (Context Entries). Start here for anything related to jurisdiction-aware legal content.
- **AI_Jurisdiction_Context_Engine_Rollout/** — Active rollout artifacts (research queues, batch manifests, prompt packs, source registers) used to scale Context Entry population across jurisdictions. Supporting/appendix material to the Technical Guide above.
- **Cover_System/** — User guides and internal reference for the document cover generation subsystem.
- **Jurisdiction Context System Diagrams/** — Draw.io diagrams illustrating Context Engine architecture, file structure, and workflow. Located at [docs_factory/Jurisdiction Context System Diagrams/](../../Jurisdiction%20Context%20System%20Diagrams/).
- **Template_Expression_QA/** — Regression fixtures for template expression evaluation (for example, `ifThenElse`).
- **Construction_Notes/** — In-progress, historical, and architectural notes recorded during development. Not final documentation. (Currently empty.)
- **[Other .md files]** — Final, user-facing or handoff documentation for the finished application.
- **AI_Review_Log_Schema.json** — JSON Schema for AI-assisted Context Entry review records.
- **AI_Phase0_Operator_Runbook.md** — Step-by-step checklist for verifying AI Phase 0 configuration and connectivity.
- **Docker_Deployment_Architecture_Draft.md** — Beginner-friendly deployment architecture draft using Docker Compose. Note: the current [docker-compose.yml](../../docker-compose.yml) only implements the `web` service described here; `convert`, `scheduler`, and `proxy` services remain aspirational/future work.
- **Docker_Deployment_Implementation_Spec.md** — Actionable compose skeleton, env matrix, and volume/path mapping aligned to app config.
- **Jurisdiction_Author_System_Layers_Diagram.md** — Simple visual map of legal authority layers and author/system workflow layers, with quick notes for onboarding.

## Key Files

- **AI_Jurisdiction_Context_Engine/README.md**
- Purpose: Canonical entry point for the Jurisdiction Context Engine documentation set (user guide chapter + technical guide).
- Scope: Supersedes the older "AI Legal Inserts" and "AI Legal Research and Language Synthesis" documentation sets, which were absorbed and removed per the Source Assimilation Rule described in that README.
- Notes: Resolve any conflicting guidance in favor of `AI_Jurisdiction_Context_Engine/Technical_Guide.md`.

- **AI_Review_Log_Schema.json**
- Purpose: Defines required structure for AI review records (source checks, recommendations, human decisions, evidence, model metadata).
- Scope: Intended for backend validation and long-term audit consistency.
- Notes: Keep schema versioned; add fields in backward-compatible ways when possible.

- **AI_Phase0_Operator_Runbook.md**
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

- **Jurisdiction_Author_System_Layers_Diagram.md**
- Purpose: Helps new contributors separate legal authority hierarchy from template authoring/publishing workflow.
- Scope: Fast orientation aid and shared vocabulary for debugging and architecture discussion.
- Notes: Keep diagrams simple and update object notes when folder or workflow responsibilities change.

## Guidelines

- Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
- Use clear, descriptive filenames for all documents.
- When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
- Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
