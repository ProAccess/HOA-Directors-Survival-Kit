# AI Research Output Merge Guide

## Purpose
Define how AI research output files are merged back into queue tracking and legal insert authoring workflows.

## Inputs
- Queue file: ai_research_queue.csv
- Batch file(s): ai_research_batch_XXX.csv
- AI output file(s): ai_research_output_template.csv-compatible rows or JSON matching ai_research_output_schema.json

## Primary Merge Key
Use this exact composite key:
- jurisdiction_key
- topic_key

Optional batch key:
- batch_id

## Merge Rules
1. Do not overwrite jurisdiction_key, topic_key, target_layer, or fallback_policy from the queue.
2. Update only these mutable fields from AI output:
- source_found
- source_citation
- source_url
- source_notes
- draft_brief_status
- draft_full_status
- review_status
- owner
- last_updated
3. Keep any existing human-validated row values unless AI output is newer and review_status is still pending_human_review.
4. If source_found=no, keep draft statuses not_applicable or pending and preserve fallback behavior.

## Validation Gate
Before merge:
1. Validate JSON outputs against ai_research_output_schema.json.
2. Validate CSV outputs include all required columns.
3. Reject rows missing jurisdiction_key or topic_key.
4. Reject rows with invalid enums for source_found, review_status, or draft status fields.

## Human Review Gate
After merge and before publishing inserts:
1. Confirm source traceability for each source_found=yes row.
2. Confirm no fabricated or unclear citations.
3. Confirm fallback recommendation aligns with layer policy.
4. Confirm draft language is non-advisory and suitable for volunteer directors.

## Suggested Folder Convention
- outputs/json/: raw AI JSON outputs per batch
- outputs/csv/: normalized CSV outputs per batch
- outputs/merged/: queue snapshots after merge

## Notes
- Keep a dated snapshot before every merge.
- Do not auto-publish AI draft inserts without human review.
