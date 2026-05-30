# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

- **README.md** — This file. High-level index and orientation.
- **Construction_Notes/** — In-progress, historical, and architectural notes recorded during development. Not final documentation.
- **AI_Legal_Research_and_Language_Synthesis_and_Maintenance_System/** — Dedicated legal inserts documentation set containing technical reference and chapter-draft material for the app user guide.
- **App_User_Guide.md** — Primary user-facing guide for app workflows across modes and activities.
- **Legal_Packages_Diagrams/** — Centralized source diagrams for legal package architecture/workflows/filesystem.
- **[Other .md files]** — Final, user-facing or handoff documentation for the finished application.
- **AI_Review_Log_Schema.json** — Draft 2020-12 JSON Schema for AI-assisted snippet/section review records.
- **AI_Phase0_Operator_Runbook.md** — Step-by-step checklist for verifying AI Phase 0 configuration and connectivity.
- **AI_Legal_Research_and_Language_Synthesis_and_Maintenance_System/**
- Purpose: Primary legal inserts documentation set with technical reference plus chapter-draft content for the app user guide.
- Scope: Technical architecture/maintenance reference and integrated user-guide chapter source material.
- Notes: Reuse existing rollout and diagram material, then retire redundant source documents after consolidation.

- **App_User_Guide.md**
- Purpose: Main integrated user manual for normal-mode users and author-mode workflows.
- Scope: Profile, create, edit, publish, and legal insert chapter content in one reader path.
- Notes: Legal insert user chapter content should be sourced from the chapter draft in the AI legal system folder.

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

## Consolidation And Retirement Policy

When reusing previously written documents as source material:

1. Verify accuracy against the current implementation before copying forward content.
2. Merge validated content into the canonical destination guide or chapter.
3. If most of an older file has been absorbed, delete that source file to avoid redundant maintenance burden.
4. Keep only files that still serve a distinct purpose (for example: appendix material, machine-readable schemas, or active runbooks).
5. For any retained legacy reference, add a short note indicating why it remains separate.
