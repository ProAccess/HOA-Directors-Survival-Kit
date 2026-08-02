<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/04_Utility_Inventory.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Jurisdiction Context Engine Utility Inventory

## Keep (Reusable Core)
- Rollout_Workflow.md
  - End-to-end policy and process for local/us-default/global-default population.
- CA_Official_Source_Paths.md
  - Preferred California legal source entry points for Civil Code and Corporations Code research.
- AI_Research_Prompt_Pack.md
  - Prompt patterns for source discovery, synthesis, and no-authority handling.
- ai_research_output_schema.json
  - Machine-readable contract for AI output validation.
- ai_research_output_template.csv
  - Quick-start tabular format for AI output normalization.
- AI_Research_Output_Merge_Guide.md
  - Merge and validation rules for importing AI outputs back into queue tracking.
- jurisdiction_coverage_matrix_template.csv
  - Coverage planning template by jurisdiction/topic.
- source_register_template.csv
  - Source provenance register template.
- apply_priority1_section_level_sources.php
  - Reusable second-pass utility that upgrades Priority-1 queue rows from chapter-level defaults to section-level source drafts where stable mappings are known.
  - Current mapped states: FL, TX, NV, CO, AZ, VA, NC, WA, OR, UT.
  - Command: /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/apply_priority1_section_level_sources.php
  - Input/output: updates docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv in place.
  - Result semantics: writes section-level draft citations/URLs plus explicit human-review note; does not mark legal conclusions as final.
- import_priority1_queue_to_rules.php
  - Reusable bridge utility that imports queue-derived source entries into legal package rules.json files so Sources and Sources & Review tabs display source counts per jurisdiction.
  - Command: /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/import_priority1_queue_to_rules.php
  - Input/output: reads docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv and creates/updates docs_factory/gendocs/legal_packages/jurisdictions/[country]/[region]/rules.json.
  - Result semantics: merges source entries by citation+url, preserves existing rules metadata where present, writes draft-source notes for human legal review.
- jurisdiction_research_scope.csv
  - Current approved jurisdiction scope (all US + selected CAI countries).
- ai_research_queue.csv
  - Master jurisdiction-topic research backlog.
- ai_research_batch_manifest.csv
  - Batch slicing map for staged AI execution.
- State_Portal_Map_Pilot_2026-05-30.md
  - 50-state portal pattern map with profiled statuses, blockers, and confidence scoring.
  - Primary reference for choosing deterministic chapter/section crawl paths by jurisdiction.
- us_priority1_state_statute_url_pack.md
  - Priority-1 state source URL pack with continuation-batch feedback for navigation stability.
  - Companion quick-reference for operator source seeding and jurisdiction onboarding.

## Ephemeral (Regenerate As Needed)
- ai_research_batch_*.csv
  - One-off execution slices generated from ai_research_queue.csv.
- jurisdiction_seed_list.csv
  - Transitional seed artifact; superseded by jurisdiction_research_scope.csv.

## Usage Notes
- Treat queue and batch files as working data; snapshot/archive before large updates.
- Treat schema, templates, workflow, and merge guide as durable process assets.
- When adding countries, update registry first, then regenerate scope and queue.

## Regenerate Command
- Command:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php
- Optional batch size:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php 200
- Outputs regenerated in-place:
  - jurisdiction_research_scope.csv
  - ai_research_queue.csv
  - ai_research_batch_manifest.csv

## Source-First US Command
- Command:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_source_research_batches.php
- Optional batch size:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_source_research_batches.php 200
- Outputs generated in-place:
  - us_source_research_queue.csv
  - us_source_research_batch_manifest.csv
  - us_source_research_batch_001.csv ... us_source_research_batch_NNN.csv

## Validation/Status Utilities
- Progress report:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/report_source_research_progress.php
- Validate AI output CSV before merge:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/validate_ai_research_output_csv.php <output.csv>
- Verify California source accessibility automatically:
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_ca_source_access.php
  - Writes: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv
- Verify source accessibility for any jurisdiction (generic):
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_jurisdiction_source_access.php --seed=<seed_csv> --jurisdiction=<jurisdiction_key> --anchor-url=<expanded_branch_or_toc_url> --section-url-template=<url_with_[section]> --title-pattern=<title_with_[section]> --output=<report_csv>
  - California example output: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report_Generic.csv
  - Strategy reference: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/Cross_Jurisdiction_Access_Strategy.md
- Build California rewrite evidence bundle (retrieval-first):
  - /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_ca_rewrite_evidence_bundle.php
  - Writes dated bundle folder: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Rewrite_Evidence_<YYYY-MM-DD>/
  - Bundle contents: index.csv, SUMMARY.md, excerpts/section_*.md

## Verified Source Seed
- source_register_seed_ca.csv
  - First verified California slice from official legislature pages (assessments + open-meeting placeholders).
  - Use as the starting point for expanding source registration and insert drafting.
- CA_Row_Reverification_2026-05-28.md
  - Reverification record confirming updated California anchors and current section-page validity for cited CA rows.
