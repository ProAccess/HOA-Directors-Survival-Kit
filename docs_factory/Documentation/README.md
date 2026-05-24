# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

- **README.md** — This file. High-level index and orientation.
- **Construction_Notes/** — In-progress, historical, and architectural notes recorded during development. Not final documentation.
- **Legal_Packages_Diagrams/** — Centralized source diagrams for legal package architecture/workflows/filesystem.
- **[Other .md files]** — Final, user-facing or handoff documentation for the finished application.
- **AI_Review_Log_Schema.json** — Draft 2020-12 JSON Schema for AI-assisted snippet/section review records.
- **AI_Phase0_Operator_Runbook.md** — Step-by-step checklist for verifying AI Phase 0 configuration and connectivity.
- **Docker_Deployment_Architecture_Draft.md** — Beginner-friendly deployment architecture draft using Docker Compose.
- **Docker_Deployment_Implementation_Spec.md** — Actionable compose skeleton, env matrix, and volume/path mapping aligned to app config.
- **Jurisdiction_Author_System_Layers_Diagram.md** — Simple visual map of legal authority layers and author/system workflow layers, with quick notes for onboarding.
- **Legal_Packages_Diagrams/README.md** — Index of active legal package `.drawio` sources.

## Key Files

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

- **Legal_Packages_Diagrams/**
- Purpose: Stores editable source diagrams for legal package architecture and workflow in one place.
- Scope: Diagram maintenance and export generation.
- Notes: Keep diagram labels aligned with canonical terminology (`legalContent`, `*_brief.md`, `*_full.md`).

## Guidelines

- Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
- Use clear, descriptive filenames for all documents.
- When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
- Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
