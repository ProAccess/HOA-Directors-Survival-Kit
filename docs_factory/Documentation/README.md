# Documentation Index

This folder contains all architectural, operational, and user-facing documentation for the Directors' Survival Kit application.

## Structure

- **README.md** — This file. High-level index and orientation.
- **Construction_Notes/** — In-progress, historical, and architectural notes recorded during development. Not final documentation.
- **[Other .md files]** — Final, user-facing or handoff documentation for the finished application.
- **AI_Review_Log_Schema.json** — Draft 2020-12 JSON Schema for AI-assisted snippet/section review records.

## Key Files

- **AI_Review_Log_Schema.json**
- Purpose: Defines required structure for AI review records (source checks, recommendations, human decisions, evidence, model metadata).
- Scope: Intended for backend validation and long-term audit consistency.
- Notes: Keep schema versioned; add fields in backward-compatible ways when possible.

## Guidelines

- Place all new construction/architecture notes in the `Construction_Notes/` subfolder.
- Use clear, descriptive filenames for all documents.
- When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
- Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case store them in `Construction_Notes/`.
