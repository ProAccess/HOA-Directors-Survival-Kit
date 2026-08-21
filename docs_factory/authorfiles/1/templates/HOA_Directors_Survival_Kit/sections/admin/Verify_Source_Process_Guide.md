<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/Verify_Source_Process_Guide.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Verify Source Process Guide

## Purpose
This guide explains how the Sources tab `Verify Source` action builds its topic list, why topic overlap across sources is expected, and what steps are required to make accepted updates live for template `[insert()]` resolution.

This document is part of the Jurisdiction Context Engine documentation set.

## Short Answer To The Observed Behavior
Seeing the same topic (for example `corp_structure/quasi_government`) under multiple California citations is expected.

`Verify Source` is not a one-source-to-one-topic mapping. It is a source-scoped relevance pass that can match the same topic from multiple citations when those citations contain overlapping legal context terms or when explicit topic hints are shared.

## End-To-End Flow (Verify Source)
`Verify Source` is handled by `runSourceValidityCheck` in `docs_factory/utilities/legal_maint.php`.

At a high level, the pipeline is:

1. Load jurisdiction rules and normalize sources
2. Determine run scope (single source, specific topic, category, or verify-all)
3. Build candidate topic inventory (canonical unified Context Entry model)
4. Filter candidate topics by source signal
5. Build or refresh check records for matched topics
6. Save run records with decision state `deferred` (Pending)

## What Determines The Topic List For One Source
For a `Verify Source` click on one source row:

1. The system identifies that source by `source_index`.
2. It computes a `sourceContext` string from source fields (citation, notes, url).
3. It runs topic filtering in this order:

- If source has explicit `topic_keys[]` in `rules.json`:
  - Only those exact topics are considered.
- Else:
  - Topic candidates are scored against source context tokens and statute-like markers.
  - In strict source mode for single-source runs, only positively matched topics are kept (`source_match_score > 0`).

Because legal citations often share vocabulary (board authority, procedural standards, governance terms), one topic can score as relevant for multiple sources.

## Why Overlap Across Different California Citations Happens
Using these examples:

- `California Civil Code §4000 et seq.`
- `California Civil Code §4040`
- `California Civil Code §4765`
- `California Civil Code §4935`

The same topic can appear in multiple source result sets because:

1. Shared terminology causes positive token matches across multiple citations.
2. Some topics are broad governance anchors and are intentionally eligible under many contexts.
3. Per-source records are tracked by topic plus `source_index`, so duplicates across sources are allowed by design.

Important: deduping is per topic per source index, not globally across all sources.

## Why One Source Shows 1 Topic While Another Shows 12
Typical reasons:

1. Richness of source text context:
- A narrow citation string yields fewer matched tokens.
- A citation with richer notes/url context can match many topics.

2. Explicit topic hints:
- If `topic_keys[]` is present for a source, it can tightly constrain or broaden selection depending on the list.

3. Strict source filtering:
- Single-source verification keeps only positive-score matches.
- Different source context strings naturally produce different positive sets.

## Decision State And Review Queue
After `Verify Source`, records are created with decision `deferred` (Pending) and shown for review.

A record is only a recommendation until reviewed.

Review actions:

- `accepted`
- `accepted_with_edits`
- `rejected`
- `deferred`

## Critical Step: Making Accepted Changes Live
Accepting in the Review modal does not by itself update the file used by `[insert()]`.

You must click:

`Apply Accepted Text`

in the results panel.

That action writes accepted text to canonical Context Entry files (`.md`) under the selected layer and jurisdiction, then bumps package metadata.

Without this apply step, template preview may continue showing previous file content.

## Layer Awareness (System vs Author)
`Verify Source`, review decisions, and apply operations run against the selected Sources layer:

- `system` layer updates system legal package files
- `author` layer updates author legal package files

If your template runtime resolves from a different layer than the one you updated, you may not see expected text changes.

## Practical Troubleshooting Checklist
If a topic appears unchanged after review:

1. Confirm you clicked `Apply Accepted Text`.
2. Confirm apply summary reported updated files (not only skipped records).
3. Confirm the same jurisdiction and layer were used in Sources and preview.
4. Reopen preview (or reload dependency index) to avoid stale anchors.
5. Verify the topic key is exactly the one used in `[insert("...")]`.

## Notes On Current Design
Current behavior intentionally permits a topic to be reviewed from multiple source perspectives. This supports evidence triangulation rather than forcing a single citation-to-topic ownership model.

If desired in the future, stricter source-to-topic constraints can be implemented by increasing use of source `topic_keys[]` and/or by tightening source token scoring thresholds.
