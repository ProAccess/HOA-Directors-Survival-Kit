# Jurisdiction Context Engine Utility Inventory

## Keep (Reusable Core)

* Rollout_Workflow.md
  + End-to-end policy and process for local/us-default/global-default population.
* CA_Official_Source_Paths.md
  + Preferred California legal source entry points for Civil Code and Corporations Code research.
* AI_Research_Prompt_Pack.md
  + Prompt patterns for source discovery, synthesis, and no-authority handling.
* ai_research_output_schema.json
  + Machine-readable contract for AI output validation.
* ai_research_output_template.csv
  + Quick-start tabular format for AI output normalization.
* AI_Research_Output_Merge_Guide.md
  + Merge and validation rules for importing AI outputs back into queue tracking.
* jurisdiction_coverage_matrix_template.csv
  + Coverage planning template by jurisdiction/topic.
* source_register_template.csv
  + Source provenance register template.
* apply_priority1_section_level_sources.php
  + Reusable second-pass utility that upgrades Priority-1 queue rows from chapter-level defaults to section-level source drafts where stable mappings are known.
  + Current mapped states: FL, TX, NV, CO, AZ, VA, NC, WA, OR, UT.
  + Command: /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/apply_priority1_section_level_sources.php
  + Input/output: updates docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv in place.
  + Result semantics: writes section-level draft citations/URLs plus explicit human-review note; does not mark legal conclusions as final.
* import_priority1_queue_to_rules.php
  + Reusable bridge utility that imports queue-derived source entries into legal package rules.json files so Sources and Sources & Review tabs display source counts per jurisdiction.
  + Command: /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/import_priority1_queue_to_rules.php
  + Input/output: reads docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv and creates/updates docs_factory/gendocs/legal_packages/jurisdictions/[country]/[region]/rules.json.
  + Result semantics: merges source entries by citation+url, preserves existing rules metadata where present, writes draft-source notes for human legal review.
* jurisdiction_research_scope.csv
  + Current approved jurisdiction scope (all US + selected CAI countries).
* ai_research_queue.csv
  + Master jurisdiction-topic research backlog.
* ai_research_batch_manifest.csv
  + Batch slicing map for staged AI execution.
* State_Portal_Map_Pilot_2026-05-30.md
  + 50-state portal pattern map with profiled statuses, blockers, and confidence scoring.
  + Primary reference for choosing deterministic chapter/section crawl paths by jurisdiction.
* us_priority1_state_statute_url_pack.md
  + Priority-1 state source URL pack with continuation-batch feedback for navigation stability.
  + Companion quick-reference for operator source seeding and jurisdiction onboarding.

## Ephemeral (Regenerate As Needed)

* ai_research_batch_*.csv
  + One-off execution slices generated from ai_research_queue.csv.
* jurisdiction_seed_list.csv
  + Transitional seed artifact; superseded by jurisdiction_research_scope.csv.

## Usage Notes

* Treat queue and batch files as working data; snapshot/archive before large updates.
* Treat schema, templates, workflow, and merge guide as durable process assets.
* When adding countries, update registry first, then regenerate scope and queue.

## Regenerate Command

* Command:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php
* Optional batch size:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php 200
* Outputs regenerated in-place:
  + jurisdiction_research_scope.csv
  + ai_research_queue.csv
  + ai_research_batch_manifest.csv

## Source-First US Command

* Command:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_source_research_batches.php
* Optional batch size:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_source_research_batches.php 200
* Outputs generated in-place:
  + us_source_research_queue.csv
  + us_source_research_batch_manifest.csv
  + us_source_research_batch_001.csv ... us_source_research_batch_NNN.csv

## Validation/Status Utilities

* Progress report:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/report_source_research_progress.php
* Validate AI output CSV before merge:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/validate_ai_research_output_csv.php <output.csv>
* Verify California source accessibility automatically:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_ca_source_access.php
  + Writes: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv
* Verify source accessibility for any jurisdiction (generic):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_jurisdiction_source_access.php --seed=<seed_csv> --jurisdiction=<jurisdiction_key> --anchor-url=<expanded_branch_or_toc_url> --section-url-template=<url_with_[section]> --title-pattern=<title_with_[section]> --output=<report_csv>
  + California example output: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report_Generic.csv
  + Strategy reference: [Cross_Jurisdiction_Access_Strategy.md](Cross_Jurisdiction_Access_Strategy.md)
* Build California rewrite evidence bundle (retrieval-first):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_ca_rewrite_evidence_bundle.php
  + Writes dated bundle folder: docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Rewrite_Evidence_<YYYY-MM-DD>/
  + Bundle contents: index.csv, SUMMARY.md, excerpts/section_*.md
* Source readiness survey (free, read-only; run before and after each round of source checks or searches to see what is still outstanding):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/source_readiness_survey.php [--jurisdictions=us/va,us/az]
  + Per jurisdiction: sources still to split or narrow, duplicates to merge, findings needing a look, whether the governing acts are confirmed, subjects with no source, and the paid searches New Search for Official Sources would make (its skip rules with neither extra option ticked, except that the manual search also searches a subject whose only source the AI rated below 0.5; the survey counts that subject as covered, like every automatic count, see Technical Guide 12.33).
  + Same figures as the Review Status table's To tidy, Acts and Gaps columns; both come from `sourceReadinessSummary()` in source_integrity.php.
  + The last column is each state's next source step (the same list as the Review Status table's Next step column), marked "[needs a person]" when it is a decision the app cannot make.

## Source Qualification And Regime Analysis

Background and findings: [Technical Guide, Chapter 11](Technical_Guide.md). All read-only and free except the probe, which is marked.

* Validate the jurisdiction regime registry (run after any hand-edit; exits non-zero on structural errors):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regime_registry.php --validate
* **COSTS MONEY.** Bootstrap or repair a jurisdiction's regime structure (works on jurisdictions never visited before):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/bootstrap_jurisdiction_regimes.php --jurisdiction=us/xx [--types=condominium,planned_community] [--apply]
  + About four web searches per jurisdiction. **The dry run still makes the AI calls**; only `--apply` writes.
  + AI proposes the act, the association type it governs, and the provision saying so. Code then fetches that page and requires the quote to appear. `verified` is never set true by the tool.
  + Proposals that cannot be confirmed are written with their failure recorded, not dropped and not trusted.
  + Follow with `--validate` and `--health`.
* Propose evidence records from statute text without AI (limited yield; see Technical Guide 11.9):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/propose_regime_evidence.php [--jurisdictions=us/nv] [--apply]
  + Dry-run by default. Rejects any quote that fails to round-trip through the health check.
* Reconnaissance pass: how a jurisdiction's statute site behaves, for jurisdictions that ALREADY have sources:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/jurisdiction_recon.php [--jurisdictions=us/or,us/wa] [--out=<json>]
  + Writes: docs_factory/gendocs/legal_packages/labelled_cases/jurisdiction_recon.json
  + Reports per jurisdiction whether section text is retrievable, whether the section symbol is required, whether a short-title provision exists, and what still needs AI.
  + Reports `inconclusive` rather than guessing. Page size and section-number density are both unsound signals for "is this statute text"; the classifier uses long-sentence count instead.
  + **Not a pre-flight for an empty jurisdiction.** It probes stored source URLs, so a state with none reports `unknown — no stored URLs; entry point must be discovered` (measured on us/sc, us/ga, us/mi, 2026-09-22). For a new state the host test is the bootstrap run below, which fetches each act's scope page and confirms a quote against it, followed by the free `--health` re-check.
  + Order for a NEW jurisdiction: bootstrap acts (paid) -> `regime_registry.php --health` (free) -> gate any host that could not be fetched -> topic discovery. Recon becomes useful only once sources exist.
  + That order is for command-line runs. In the app, run "New Search for Official Sources" first; the automatic check at the end offers "Confirm this state's governing acts", which runs this bootstrap when the proof on file is not enough. The app has no separate bootstrap button, and the search needs no confirmed acts to begin.
* Re-record stored passages after changing HOW a site is read (free; dry run by default):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/rebaseline_after_fetcher_change.php --jurisdictions=us/ak [--apply]
  + Run this after repointing a content fetcher, fixing an extractor, or a site redesign. Otherwise every baseline for that host stops matching and the next check reports a wall of "the law changed" findings for statutes nobody amended — 9 at once on us/ak.
  + Does NOT stamp human review. Accepting through the normal "Mark reviewed" button records that a person read the section; this records only that the passage was re-captured, and says so on each source.
* Move sources off third-party mirrors onto the state's own publisher (free; dry run by default):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/repoint_to_official.php [--jurisdictions=us/ca,us/co,us/nv] [--apply]
  + Run after adding a jurisdiction to `sourceOfficialUrlBuilders()`, and occasionally as a sweep. Discovery prefers official hosts, but only among pages a search returned, so a mirror is admitted whenever it was the only result — 14 of 253 sources estate-wide on 2026-09-21.
  + Never installs an unread link: the official page must display the cited section before the swap. The previous URL is kept as an alternate, because Colorado's official text is a whole-title PDF and a director clicking through still wants the readable page.
  + Rebaselines every source it moves, so its own repair is not reported as a change in the law. No follow-up run is needed.
* Learn and prove each jurisdiction's official link pattern (runs automatically after every source search; this is the same step by hand; dry run by default):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/infer_official_url_pattern.php [--jurisdictions=us/tx] [--ai] [--apply] [--force]
  + Learning and proof live in url_pattern_learning.php; see Technical Guide 12.21. Free unless `--ai`, which allows one AI call per jurisdiction when the free learner falls short; a dry run with `--ai` still spends.
  + Each result is recorded in official_url_patterns.json and not repeated until the jurisdiction has more working official links. `--force` repeats it anyway, for use after the learning code changes.
  + Also reports jurisdictions holding sources on a mirror only. Follow a newly proven pattern with repoint_to_official.php to move them.
* Health-check a jurisdiction's regime claims against live statute text (run any time; detects law changes):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regime_registry.php --health [--jurisdictions=us/or]
  + Re-fetches each claim's cited authority and confirms the supporting quote still appears. Exits non-zero if any quote has gone missing.
  + Safe on jurisdictions with no registry entry: reports "needs bootstrap" rather than failing.
  + Run after any statutory amendment, when a jurisdiction starts behaving oddly, or when counsel reports a change.
* Regime coverage report (which declared acts have sources, which citations span several acts):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/regime_registry.php --report [--jurisdictions=us/az,us/va]
* Compare PDF text readers across every PDF-hosted source (free, read-only; exits non-zero when the readers disagree):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/compare_pdf_readers.php [--jurisdictions=us/in,us/me] [--reader=poppler]
  + Run after any change to PDF extraction or to section anchoring (Technical Guide 12.26). 227 sources across 23 states are PDFs; poppler's first run turned 6 of them from `ok` to worse, which only this comparison showed.
  + Runs each reader in its own process on purpose: pages and extracted text are cached per process, so two readers in one process would silently share text.
  + Follow it with `screen_source_links.php --jurisdictions=all --dry-run` for the HTML sources. Florida's Senate site answers intermittently with a 376-byte stub, so its sources flip between runs; do not read that as a regression.
* Audit the act-matching rules (free, read-only; exits non-zero when an act cannot match its own evidence citation):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/audit_act_matching.php [--jurisdictions=us/in,us/ia]
  + Run after bootstrapping or hand-editing a jurisdiction's acts. The AI proposes each act's section prefixes and nothing else checks them: Indiana's were `32-25-1` and `25`, which matched no real citation, so every Indiana source was auto-rejected as "the wrong body of law" (2026-10-01).
  + Also lists sources rejected as "does not fall under any act", split into those that match an act now (worth restoring) and those still outside every act (the citation really is another body of law, or the rule is still wrong).
  + A prefix that ends at a chapter boundary needs the trailing dash: `32-25-` for condominiums and `32-25.5-` for homeowners associations, so neither claims the other's sections.
  + Also checks both ends of each act's and overlay's recorded span ("§ X to § Y"), which catches a rule that matches only an act's first article.
* Daily free checks across every state (the admin page runs this by itself when the last run is over 20 hours old):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/estate_check.php [--dry-run]
  + Corrects act rules where it can prove the correction, restores sources a corrected act now covers, and lists what needs a person (the registry validator's errors, in plain words). No AI, no searches, no fetching.
  + Its report is shown at the top of the Review Status tab only when something changed or needs a person. A server cron entry may also run it nightly; none is required.
* Read a whole statute document section by section (the 'Read a whole document' button in each jurisdiction's Sources register does the same):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/document_ingest.php --jurisdiction=us/in (free: lists documents on file worth reading)
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --plan (free: fetches each document and counts the sections still to judge, so the paid reading can be estimated first; a chapter that is only a list of section links is reported as a contents list with its entry count, Technical Guide 12.29)
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --coverage (free: what the section index knows per subject)
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/document_ingest.php --jurisdiction=us/in --url=URL [--apply] [--all-topics] (costs money: one AI reading per section plus one check per subject it names)
  + The readings are always saved to the section index (Technical Guide 12.29); `--apply` only admits sources, and admitting from saved readings is free. Without `--all-topics` only subjects with no reliable source are confirmed and admitted.
  + A discovery run reads at most 500 sections per state and stops reading at about \$100 of its own spend across all states in the run; the rest wait for the next run. A read run prints the tokens used and the cost per section.
  + Use when a state's act is published as one document (a PDF) and topic-by-topic searching ends "no verifiable page". Indiana: 8 subjects covered from one PDF on 2026-10-01 (Technical Guide 12.28).
* Fold sources admitted one section at a time into one source per run of adjacent sections for the same subject:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/consolidate_adjacent_sources.php --jurisdiction=us/ga [--apply] (dry run by default; no AI)
  + New document reads already do this; use it only for sources admitted before 2026-10-02. Nothing is deleted: a member left with no subject is marked Rejected (`auto_consolidated`).
* Move sources on a secondary site (code publisher, law firm) to the state's official page:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/official_upgrade.php --jurisdiction=us/xx (free check; writes nothing)
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/official_upgrade.php --jurisdiction=us/xx --apply [--probes=N] (may cost money: up to N web searches, default 8, only for sources not searched in the past year)
  + Also runs automatically at the end of every discovery run (Technical Guide 12.30).
* Inspect a single citation exactly as the parser sees it (sections, subsections, act keys, declared regimes):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/citation_regimes.php --explain="A.R.S. 33-1242 and 33-1803" --jurisdiction=us/az
  + Use before drawing any conclusion from an aggregate; act-key granularity has known limits (Technical Guide 11.6).
* Corpus-wide analysis of act-spanning citations:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/analyze_citation_regimes.php [--jurisdictions=us/or,us/fl] [--verbose] [--out=<json>]
* Run every regression test in one pass (free; no AI, no network beyond the tests' own scratch data):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/tests/run_tests.php [name-fragment]
  + Also available as `composer test` / `npm test`. Exits non-zero if any file fails.
  + Finds `docs_factory/tests/*_test.php` and the older `docs_factory/utilities/test_*.php`, so the `governs_topic` gate test below runs as part of it.
  + A file that finishes without asserting anything is reported as a FAILURE, not a pass.
  + See docs_factory/tests/README.md for what each test protects and why.
* Regression test for the `governs_topic` admission gate (stubs the AI client, snapshots and restores rules.json itself):
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/test_governs_topic_gate.php
  + Included automatically in `run_tests.php` above; run directly only to debug it in isolation.
* Harvest candidate defective sources into a self-contained labelled test set:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/harvest_labelled_source_cases.php [--jurisdictions=us/al,us/fl] [--out=<json>]
  + Writes: docs_factory/gendocs/legal_packages/labelled_cases/known_bad_candidates.json
  + Signals are candidates requiring human adjudication, not verdicts; `label` is left empty. Records are self-contained so the set survives rediscovery or deletion of the source corpus.
  + Run this BEFORE any corpus wipe. Known-bad examples are the test material for relevance work and cannot be recovered once the sources are replaced.
* **COSTS MONEY.** Measure whether an association attribute changes the governing authority:
  + /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/try_profile_qualified_discovery.php --jurisdiction=us/fl --set=threshold --topics=disclosures/general_disclosures --model=claude-sonnet-5 --out=<json>
  + `--set=regime` scores on-target against an expected act; `--set=threshold` scores whether the answer moved across profiles.
  + Writes nothing to rules.json by design; verify with a checksum before and after.

## Verified Source Seed

* source_register_seed_ca.csv
  + First verified California slice from official legislature pages (assessments + open-meeting placeholders).
  + Use as the starting point for expanding source registration and insert drafting.
* CA_Row_Reverification_2026-05-28.md
  + Reverification record confirming updated California anchors and current section-page validity for cited CA rows.
