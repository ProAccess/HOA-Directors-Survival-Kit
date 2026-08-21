<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/Composition_Tier_Implementation_Guide.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Composition Tier Implementation Guide (Phases 1-2)

## Purpose
The Context Entry library is intentionally written so each entry can stand alone. When several entries land near each other in one generated publication, they may repeat the same idea or cite the same statute in adjacent sections.

The Composition Tier solves this without rewriting text.

- Phase 1 records where each `contextTopic()` entry actually landed in the settled document.
- Phase 2 groups nearby entries into windows and scores overlap signals.
- Output is diagnostic only: JSON artifacts plus a readable report.

No AI rewriting is performed in this implementation.

## Architecture
### Phase 1: Sentinel and Prescan
`contextTopic()` can run in two modes:

- Normal mode: returns entry content directly.
- Prescan mode: records entry content to a run store and returns a sentinel token.

Sentinel format:

`<!--ctx:[topic_key]:[content_hash]-[n]-->`

`[n]` is a per-run sequence number. Two insertions that resolve to byte-identical
text therefore get separate store records (`[content_hash]-1`, `[content_hash]-2`)
rather than sharing one. Without this, both occurrences would always render the
same text and could never diverge.

Substitution happens **inside** the multi-pass expression loop, at the point where
the document first settles. That position is required for two reasons:

- Sentinels only sit in true final order once includes and surrounding prose have
  resolved, which is what makes adjacency measurable.
- Entry content contains template variables such as `[assn_name]`. Substituting
  after the loop exits would inject those tokens with nothing left to evaluate
  them, and they would reach the finished document literally.

After substituting, the loop runs one more pass so expressions inside the injected
content resolve normally. The finalize step:

1. Builds `prescan_[run].json` from sentinel positions.
2. Replaces sentinels with original entry content.

### Phase 2: Windowing and Screening
Given prescan occurrences in final order:

1. Build windows of neighboring entries.
2. Score each window with three no-AI signals:
- block similarity (5-gram Jaccard)
- near-duplicate sentence similarity
- repeated citation presence
3. Mark window as flagged if any signal exceeds threshold.
4. Write `screening_[run].json` and a human-readable report.

## Files Added
- `docs_factory/src/CompositionLedger.php`
- `docs_factory/src/CompositionScreener.php`
- `docs_factory/utilities/composition_selftest.php`

## Files Updated
- `docs_factory/config.php`
- `docs_factory/src/TemplateExpressionHandler.php`
- `docs_factory/utilities/symfony_expression_processor.php`
- `pages/generate.php`
- `docs_factory/src/LegalPackageResolver.php`
- `docs_factory/utilities/legal_maint.php`
- `pages/admin_legal_packages.php`
- `pages/profiler_form.php`

## Tuning Parameters (config.php)
Defined in `$composition_tuning` in `docs_factory/config.php`.

- `prescan_enabled` (bool)
- `dry_run` (bool, currently hard true)
- `adjacency_char_gap` (int)
- `window_max_entries` (int)
- `window_max_chars` (int)
- `similarity_threshold` (float 0..1)
- `sentence_dup_threshold` (float 0..1)
- `flag_repeated_citations` (bool)
- `thresholds_version` (derived hash of threshold values)

### Practical tuning loop
1. Enable prescan: set `COMPOSITION_PRESCAN_ENABLED=1`.
2. Generate one real document.
3. Read the composition report.
4. Change one threshold.
5. Regenerate and compare flagged windows.

## Data Artifacts
For each run:

`userfiles/[assn_id]/documents/[generated_doc_folder]/.composition/`

- `entries_[run].json` (ephemeral run store)
- `prescan_[run].json` (Phase 1 output)
- `screening_[run].json` (Phase 2 output)

Readable report:

`userfiles/[assn_id]/documents/[generated_doc_folder]/reports/Report_Composition-[run].md`

## JSON Shapes
### prescan-v1
Top-level keys:

- `schema_version`
- `run_id`
- `assn_id`
- `template_id`
- `jurisdiction_key`
- `generated_at`
- `document_char_length`
- `occurrences[]`
- `topics_summary[]`
- `stats`

Occurrence record keys:

- `occurrence_index`
- `sentinel`
- `topic_key`
- `entry_key` (store key: `[content_hash]-[n]`)
- `content_hash` (bare hash; equal values across occurrences mean identical text)
- `resolved_tier`
- `jurisdiction_key`
- `content_char_length`
- `found_in_store`
- `sentinel_char_offset`
- `heading_path[]`
- `gap_before_chars`
- `gap_after_chars`

### screening-v1
Top-level keys:

- `schema_version`
- `generated_at`
- `tuning`
- `window_count`
- `flagged_count`
- `windows[]`

Window keys:

- `window_id`
- `occurrence_indexes[]`
- `topic_keys[]`
- `heading_path[]`
- `entry_chars`
- `flagged`
- `signals`
- `scores`
- `pair_scores[]`
- `duplicate_sentences[]`
- `repeated_citations[]`

## Process Flow
Server action: `compositionFinalize` in `docs_factory/utilities/symfony_expression_processor.php`.

`pages/generate.php` calls this after expression passes complete when composition prescan is enabled.

High-level sequence:

1. `contextTopic()` in prescan mode emits sentinels and stores content.
2. Generate loop settles includes/expressions.
3. Finalize action builds prescan.
4. Finalize action runs screening.
5. Finalize action substitutes sentinels.
6. Report and JSON artifacts are written.
7. Guard ensures no sentinel remains in final markdown.

## Monitoring and Feedback
Primary feedback path is the composition report in the document `reports/` folder.

It includes:

- flagged window count
- per-window scores
- repeated citations
- top duplicate-sentence examples
- exact tuning values used

This makes threshold changes auditable and repeatable.

## Diagram References
Diagrams were moved to:

`docs_factory/Documentation/Jurisdiction Context System Diagrams/`

- `composition_process_flow.drawio`
- `composition_data_structures.drawio`

## Self-Test Utility
Run:

`/Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/composition_selftest.php`

The script:

- builds a synthetic sentinel document
- runs prescan + screening + substitution
- prints summary and report text
- exits non-zero on failure

## About "Occurrence record" in the diagram
Yes, it is still valid.

In this implementation, an occurrence record means one concrete `contextTopic()` placement in the final settled document, identified by:

- document order (`occurrence_index`)
- topic key
- heading path
- gap to neighbors

This unit is now central to Phase 1 and Phase 2, so keeping it in the diagram is correct.

## Non-goals in this release
- No AI harmonization/rewrite (Phases 3-4).
- No contextual variant file resolution (`--ctx-` support removed).
- No template second-parameter behavior.

## Known caveat
If a finalize call fails, the generation error path reports it and blocks silent sentinel leakage, but operators should still review the generation report for root cause details.
