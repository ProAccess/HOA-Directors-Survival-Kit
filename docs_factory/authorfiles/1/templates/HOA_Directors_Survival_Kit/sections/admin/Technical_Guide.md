# Jurisdiction Context Engine Technical Guide

> New to this system? Read [Start Here: How Jurisdiction Customization Works](Jurisdiction_Context_Orientation.md) first for plain-language orientation and a glossary of terms used below.

## Purpose

This guide is for administrators, maintainers, coders, and system architects. It explains how the Jurisdiction Context Engine is structured, how it resolves content, how the maintenance workflow persists state, and what architectural rules matter when you change the code.

The aim is not merely to describe what exists. The aim is to preserve design intent so future changes remain coherent.

## Technical Writing Note

This guide intentionally uses a more technical treatment than the app user guide. It should prioritize implementation accuracy, architecture clarity, maintenance safety, and explicit system boundaries over conversational brevity.

## Scope And Depth

This guide has no hard length limit. It should be as detailed as required for effective maintenance, safe refactoring, and reliable onboarding of future coders.

## System Role In The Application

The Jurisdiction Context Engine gives templates access to jurisdiction-aware legal content through a controlled resolver chain. It also provides an operational maintenance surface for source review, AI-assisted change recommendation, human decision-making, cache control, and audit logging.

At a high level, the subsystem spans four concerns:

1. content storage and naming
2. runtime resolution and template access
3. maintenance workflows and operator tooling
4. persistence of review, cache, and audit state

## Architectural Principles

### Canonical Content Units

The subsystem uses one canonical content unit: Adaptive Topic.

Legacy brief/full labels are compatibility aliases and must not be treated as separate canonical architecture concepts in new work.

### Fallback Resolution

The resolver should prefer specific jurisdiction content first, then broader fallback content only when necessary. That keeps the system practical while still allowing incomplete jurisdiction packages to remain usable.

The intended chain is:

1. jurisdiction-specific layer
2. `us/default`
3. `global/default`

### Layer Separation

System-layer content represents the shared baseline. Author-layer content represents local override work without mutating the shared baseline.

This separation is a core safety boundary. Any maintenance or UI change that blurs it should be treated as an architectural risk.

### Review Before Write-Back

Verification and AI synthesis should not directly rewrite canonical content. They should create review records first, then require human approval before accepted text is applied back to the insert files.

## Chapter 1: System Boundaries, Directory Layout, And Naming Model

This chapter defines the physical and logical boundaries of the subsystem. Future maintainers should treat it as the baseline map for deciding where code belongs, where content belongs, and which naming patterns are canonical.

### 1.1 Subsystem Boundary

The Jurisdiction Context Engine includes three tightly coupled planes:

1. Content plane
   Jurisdiction-scoped legal content files and metadata.
2. Runtime resolution plane
   Resolver and template-function integration that selects and injects legal content by jurisdiction and insert key.
3. Maintenance plane
   Source verification, review decisions, accepted-change application, cache controls, and audit logging.

These planes are implemented across code, content, and operator UI. Changes that affect one plane usually impact at least one other plane and should be planned accordingly.

### 1.2 Directory And File Surfaces

The primary implementation surfaces are:

1. Runtime resolver and expression integration

* [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)
* [docs_factory/src/TemplateExpressionHandler.php](../../src/TemplateExpressionHandler.php)

2. Maintenance endpoint and persistence workflow

* [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)

3. Operator-facing maintenance UI

* [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

4. Package content and manifest references

* [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)

### 1.3 Jurisdiction Layer Model

The subsystem supports layered legal content resolution with specific jurisdiction priority and fallback tiers.

Conceptually:

1. jurisdiction-specific package
2. `us/default`
3. `global/default`

Author-layer content and system-layer content must remain distinct, with explicit behavior for which layer is read, reviewed, and written during maintenance operations.

### 1.4 Canonical Content Naming (Unified Insert Model)

The subsystem uses canonical insert naming for new implementation work.

1. Canonical naming: `topic_key_insert` content model.
2. Legacy naming: brief/full aliases remain readable for compatibility where needed.

Do not introduce new feature behavior that depends on brief/full distinction as a primary design axis.

### 1.5 Maintenance Data Footprint

Operational state includes:

1. source-level verification metadata in jurisdiction rules files
2. check-run records with recommendation and decision state
3. cache artifacts supporting performance and repeatability
4. append-only audit entries with archived historical retention

The maintenance endpoint is therefore both an API surface and a data-lifecycle controller. Treat schema changes and retention changes as architecture-level decisions, not local edits.

### 1.6 Why Boundary Discipline Matters

Subsystem defects often come from boundary violations, not isolated logic bugs. Common high-risk examples include:

1. mixing user-facing guide assumptions with internal API contracts
2. mutating system-layer content during workflows intended for author-layer overrides
3. bypassing review-state transitions and writing directly to content files
4. adding new terms for existing concepts (for example, relabeling insert semantics inconsistently)

For maintainability, keep naming, layering, and state transitions explicit and consistent.

## Chapter 2: Resolver Chain And Layer Resolution Behavior

This chapter explains how runtime retrieval should behave when templates request Adaptive Topic content. It focuses on resolution order, layer precedence, and safe expectations when jurisdiction-local content is missing.

### 2.1 Resolver Inputs

At runtime, resolver behavior is driven by:

1. a jurisdiction key derived from profile context
2. a topic identifier in canonical taxonomy format
3. an insert request (canonical insert model; legacy aliases may still appear at integration boundaries)
4. active layer context (system baseline with optional author-layer overrides)

These inputs must be treated as a coherent set. Partial assumptions, such as resolving by topic without insert-model awareness, create subtle output drift.

### 2.2 Resolution Order

The expected order for Adaptive Topic resolution is:

1. association governing-document override (`Govdoc_Modified/`), when present
2. specific jurisdiction content
3. `us/default`
4. `global/default`

This order preserves local legal specificity while still allowing resilient output generation for incomplete jurisdiction packages.

The first tier is described in section 2.7 and in Chapter 10. It differs in kind from the tiers beneath it: it is produced by AI extraction rather than authored review, so it carries integrity requirements the authored layers do not.

### 2.3 Layer Behavior

Layer behavior is intentionally asymmetric:

1. system layer defines shared baseline content
2. author layer can override for author-specific maintenance and testing workflows

Maintenance operations must preserve this separation. In particular, write paths should never silently collapse author-layer intent into system-layer files.

### 2.4 Insert Semantics During Resolution

Use unified insert semantics for canonical resolution and maintenance behavior.

Legacy brief/full references are compatibility aliases only and should not be treated as separate canonical coverage dimensions in diagnostics or planning.

### 2.5 Failure And Fallback Diagnostics

When output appears incorrect, resolver diagnosis should proceed in this order:

1. confirm requested jurisdiction key
2. confirm requested topic and insert key request
3. confirm layer context
4. inspect fallback traversal outcome
5. confirm that UI wording matches actual resolved insert semantics

Most apparent resolver defects are traceability defects. Maintaining clear status surfaces and consistent terminology is therefore part of runtime reliability.

### 2.6 Maintenance Implications

Any change to resolver behavior should be evaluated against three invariants:

1. locality invariant: specific jurisdiction content wins when present
2. layer invariant: author and system writes remain distinct
3. insert invariant: canonical insert behavior remains explicit and stable throughout retrieval and diagnostics

A proposed improvement that violates one of these invariants is an architectural change, not a small bug fix, and should be reviewed accordingly.

### 2.7 Association Override Tier

Each topic can exist as two distinct files:

::: table-widths-20-60-20

| Role                 | Path                                                               | Visible in admin dialog |
| -------------------- | ------------------------------------------------------------------ | ----------------------- |
| Base entry           | `gendocs/legal_packages/jurisdictions/[jurisdiction]/[topic].md` | Yes, Topics tab         |
| Association override | `userfiles/[assn_id]/Govdoc_Modified/[topic].md`                 | No                      |

:::

When a current override exists, `adaptiveTopic()` returns it and never reaches the base entry.

An override is current only if it was built from the base entry as it reads now. `GovdocModifiedService` checks this against the base hash saved in `Govdoc_Modified/topic_result_cache.json`. After a base entry is corrected, overrides built from the earlier text are set aside: documents use the corrected base entry at once, and the next AI Enhance run rebuilds only the affected overrides. An override with no matching record is treated the same way.

This asymmetry is the single most important fact for diagnosis. The operator UI displays base entries only, so a corrupted override publishes defective content while the Topics tab still shows correct, complete text. Any investigation of wrong or missing legal content must compare the override against its base rather than inspecting the base alone.

Overrides are written only when extraction produces an actual modification. A topic that resolves as `unchanged` correctly leaves no override file, and resolution falls through to the base entry.

## Key Implementation Surfaces

### Resolver And Template Access

* [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)
* [docs_factory/src/TemplateExpressionHandler.php](../../src/TemplateExpressionHandler.php)

These files explain how templates obtain insert content, how fallback works, and how the legal-content functions are exposed to the evaluator.

### Maintenance Endpoint

* [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)

This file is the main implementation surface for:

1. source verification
2. review record loading and updates
3. accepted-change application
4. cache inspection and clearing
5. audit logging and archive maintenance

### Operator UI

* [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

This page is the operator-facing maintenance console. It encodes workflow assumptions, UI terminology, button state rules, and review/apply interactions. Documentation should remain aligned with this surface.

## Data And Persistence Model

### rules.json

Each jurisdiction package uses a `rules.json` file to store metadata and source information. The source schema includes citation text, URL, verification timestamps, change-check timestamps, and notes.

### Check Runs

Verification runs produce check records rather than immediate file mutations. Those records preserve recommended text, confidence, human decision state, and later application state.

### Audit Logs

Audit logs are append-only JSONL files, rotated by month for active storage and now consolidated into yearly archives for prior years. The active goal is to keep recent audit data easy to query while retaining historical traceability.

## Chapter 3: Canonical Taxonomy And Coverage Model

This chapter is the canonical explanation of topic and subtopic scope for maintainers.

### 3.1 Single Source Of Taxonomy Truth

The master taxonomy is defined in:

* [docs_factory/gendocs/legal_packages/manifest.json](../../gendocs/legal_packages/manifest.json)

Specifically, `topic_categories` and nested `topic_keys` define the planned universe of supported legal topic keys.

### 3.2 Planned Universe Versus Implemented Coverage

Maintain this distinction:

1. Taxonomy universe: all topic keys listed in manifest.
2. Jurisdiction coverage: subset currently implemented in a specific jurisdiction package.

Partial coverage is expected and valid. Missing local files are not automatically defects because resolver fallback is designed to fill gaps.

### 3.3 Why Some Jurisdictions Have Fewer Topics

Jurisdiction packages are override layers, not full clones.

1. Local package files should exist where local law materially differs or requires specific language.
2. Remaining topics inherit from `us/default` or `global/default`.
3. This keeps maintenance bounded while preserving jurisdiction specificity where needed.

### 3.4 Non-Manifest Keys

Do not treat ad hoc topic keys as supported architecture.

Even if a file can be placed manually, keys outside manifest are not first-class and will be invisible or inconsistent in planning and reporting utilities.

## Chapter 4: Template Integration Contract

This chapter defines the contract for using Adaptive Topics in any template, not only Directors Handbook.

### 4.1 Required Call Pattern

Templates must reference legal content using canonical key format:

1. `category/sub_key`
2. canonical insert contract (legacy alias handling is compatibility behavior, not primary architecture)

Resolver behavior and fallback semantics are implemented in:

* [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)

### 4.2 Fallback Is Part Of The Contract

Expected resolution order:

1. jurisdiction-specific
2. `us/default`
3. `global/default`

If maintainers assume every local jurisdiction must provide every topic key, they will overbuild and increase drift risk.

### 4.3 New Template Onboarding Requirements

For a new template to use the subsystem safely:

1. Use only manifest-defined topic keys.
2. Add legal references deliberately where template narrative needs legal support.
3. Validate that fallback output is acceptable before adding local overrides.

## Chapter 5: Safe Change Playbooks

This chapter is the mandatory procedure set for maintainers.

### 5.1 Add A New Topic/Subtopic (System-Wide)

1. Add key to manifest taxonomy in [docs_factory/gendocs/legal_packages/manifest.json](../../gendocs/legal_packages/manifest.json).
2. Regenerate planning artifacts via rollout utility so queues and research scope include the new key.
3. Add baseline content in `global/default` (and `us/default` if appropriate).
4. Add local jurisdiction overrides only where justified by authority differences.
5. Verify resolver returns expected content across fallback chain.

### 5.1A Topic/Subtopic Admission Rule

Use this rule before creating a new topic key. The goal is to keep the taxonomy broad enough to support multiple handbook types, but controlled enough to avoid drift and duplication.

#### Create a new topic/subtopic only when all of the following are true

1. The legal development introduces a concept, procedure, or obligation that cannot be expressed cleanly within an existing topic key.
2. Reusing an existing key would blur meaning, hide an important distinction, or make source maintenance ambiguous.
3. The new key is likely to be reusable across more than one document or template, even if its first use appears in a single handbook.
4. You can state the new key's purpose in one clear sentence.

#### Do not create a new key when any of the following is true

1. The issue is only a jurisdiction-specific variation of an existing topic.
2. The issue is just a stronger or weaker source under an existing topic.
3. The issue is a wording preference rather than a distinct governance/legal concept.
4. The issue can be handled with a source update, Adaptive Topic parameter adjustment, or local override under an existing key.

#### Required review questions before admission

1. Is this truly a new legal/governance concept, or is it a sub-case of an existing key?
2. Would a maintainer reasonably know where to look for this issue under the current taxonomy?
3. Will this new key simplify future maintenance, or only increase fragmentation?
4. Does this key need system-base coverage, or should it begin as a local override only?

#### Required evidence for adding a key

At minimum, record:

1. The triggering authority or legislative development.
2. The reason existing keys were insufficient.
3. The intended purpose of the new key.
4. The expected fallback behavior if local jurisdiction text is absent.

#### Implementation sequence after approval

1. Add the key to manifest taxonomy.
2. Add its composition defaults to [docs_factory/gendocs/legal_packages/adaptive_topic_catalog.json](../../gendocs/legal_packages/adaptive_topic_catalog.json).
3. Regenerate queue and rollout artifacts.
4. Add baseline `global/default` content if appropriate.
5. Add `us/default` content only when genuine US-wide treatment is justified.
6. Add jurisdiction-specific overrides only where local authority materially differs.

### 5.2 Add Or Expand A Jurisdiction

1. Create or update `rules.json` with citation metadata for the jurisdiction.
2. Add only high-value local overrides first.
3. Leave non-critical keys to fallback until authority and drafting are complete.
4. Run source verification and review/apply workflow before promoting changes.

### 5.3 Enable Adaptive Topics In A New Template

1. Identify legal-sensitive sections in the template.
2. Map sections to existing manifest topic keys.
3. Insert calls and test output under multiple jurisdiction profiles.
4. Perform gap analysis and only then expand taxonomy if genuinely new legal concepts are required.

### 5.4 Do Not Skip This Pre-Change Checklist

Before committing a change:

1. Confirm taxonomy impact (manifest or no manifest change).
2. Confirm fallback impact (`us/default` and `global/default` behavior).
3. Confirm author-layer vs system-layer write intent.
4. Confirm operator workflow impact in Sources and Review UI.

### 5.5 Admin UI Workflow: Refresh Setup Lists / Prepare Research Worksheets

**Location**: [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php) — Jurisdiction Sources tab → **Setup** section (click "Show Setup" if collapsed) → select the **manual** research-path radio to reveal the advanced panel.

**When to use**:

* After adding new topic/subtopic keys via the "Add Topic/Subtopic" modal.
* After creating new jurisdictions.
* Periodically after system-wide taxonomy or jurisdiction scope changes.

**Operator workflow**:

1. **Choose worksheet group size**

- Under Step 1, select a profile: **Small** (75 items/group) for easier review, **Standard** (150 items/group) for balanced processing, **Large** (250 items/group) for faster processing.
- OR enter a custom size (25–5000) in the custom field. This overrides any selected profile.

2. **Refresh Setup Lists** (required first — later steps read the files this step writes)

- Click **"Refresh Setup Lists"** (Step 1).
- Wait for completion (typically seconds to ~30 seconds depending on scope).
- Result shows: batch size, topic count, jurisdiction count, estimated queue rows and batches.
- Status line confirms completion.
- This is also reachable from the Topics tab (same button, same action, for convenience after a taxonomy edit there).

3. **Prepare Research Worksheets (optional, US-focused)**

- After Step 1, optionally click **"Prepare Research Worksheets"** (Step 2).
- This creates `us_source_research_queue.csv` and batch slice files for iterative US source research.
- Result shows: batch size, US row count, number of batches generated.
- Note: this step does not prune worksheet files from a previous run with a larger scope — stale `us_source_research_batch_0NN.csv` files beyond the current batch count should be deleted manually.

**Output artifacts** (regenerated in `docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/` ):

* `jurisdiction_research_scope.csv` — jurisdictions and research status.
* `ai_research_queue.csv` — all topic × jurisdiction work items with composition guidance.
* `ai_research_batch_manifest.csv` — batch grouping and metadata.
* `us_source_research_queue.csv` — US-only source research rows (after "Build Source Batches").
* `us_source_research_batch_001.csv`,   `batch_002.csv`, etc. — US source research batch slices.

**Audit trail**: Every regeneration is logged in the audit log with operator name, timestamp, batch size, and scope metrics.

**What happens under the hood**:

* Reads `manifest.json` for topic taxonomy.
* Reads `adaptive_topic_catalog.json` for composition guidance.
* Reads `registry.json` for jurisdiction scope.
* Generates `jurisdiction_research_scope.csv` with all in-scope jurisdictions and fallback policies.
* Generates `ai_research_queue.csv` with all topic × jurisdiction work items, enriched with composition parameters.
* Sorts queue by priority (US/default first, then by jurisdiction, then by topic).
* Batches queue rows into `ai_research_batch_manifest.csv` for tracking and planning.

**Troubleshooting**:

* **"ai_research_queue.csv not found"** → Run "Regenerate Rollout" first before "Build Source Batches".
* **Batches look too large/small** → Adjust batch size profile or enter custom size and regenerate.
* **Results don't reflect recent changes** → Confirm that new topics/jurisdictions were actually saved to manifest/registry.

## Chapter 6: Source Maintenance And Review Lifecycle

This chapter formalizes maintenance workflow behavior.

1. Verification produces review records; it does not directly mutate canonical content.
2. Human decisions (accept/reject) gate write-back.
3. Apply step writes approved content into insert files.
4. Source verification timestamps and review artifacts are audit-relevant state.

Primary implementation:

* [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)
* [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

## Chapter 7: Data Persistence And State

Authoritative persisted state includes:

1. `rules.json` jurisdiction metadata and source records.
2. check-run and decision state.
3. cache artifacts.
4. append-only audit logs with archival retention.

Do not bypass the review lifecycle by writing content files directly from verification routines.

## Chapter 8: Cache And Troubleshooting

When behavior appears inconsistent:

1. Validate requested jurisdiction key.
2. Validate topic key and insert request semantics.
3. Confirm active layer and fallback path.
4. Compare the association override against its base entry (see section 2.7). The admin dialog shows the base only, so an override defect is invisible there.
5. Check cache invalidation/state freshness.
6. Confirm that a check-run header is not describing a corpus that has since changed (see section 11.13).
7. Confirm UI diagnostics match resolver output.

Treat cache mismatch and stale state as first-class failure modes.

When generated documents report large numbers of expression errors that do not reproduce in local template testing, suspect inserted content before suspecting the template. A single unbalanced brace in resolved content causes the expression scanner to consume the remainder of the document, which reports as many unrelated failures far from the true fault. Chapter 10 covers the guards against this.

## Chapter 9: Change Management And Anti-Patterns

### 9.1 Required Change Discipline

1. Prefer incremental, reversible changes.
2. Keep taxonomy, resolver behavior, and operator tooling aligned.
3. Update this guide when architecture or workflow contracts change.

### 9.2 Anti-Patterns To Avoid

1. Adding topic keys in content files without manifest updates.
2. Forcing every jurisdiction to complete full taxonomy before rollout.
3. Collapsing author and system layers.
4. Distributing maintainer-critical rules across many conflicting docs.

## Chapter 10: Governing-Document Override Integrity

This chapter governs the `Govdoc_Modified/` tier introduced in section 2.7. It is the only content layer produced by AI extraction rather than authored review, and it outranks every authored layer at runtime, so its integrity rules are stricter.

### 10.1 Completeness Contract

Extraction output must be complete or it must be discarded. Partial output is treated as a failure, never as degraded success.

`GovdocModifiedService::describeIncompleteExtraction()` rejects candidate content when:

1. curly braces are unbalanced
2. length is under 50 percent of the base entry
3. text ends mid-sentence

The gate sits inside `parseExtractionJsonResponse()` , which is the single choke point every AI path funnels through. Rejected extractions are never written and never cached; resolution falls back to the base entry, which remains complete and reviewed.

The rationale is asymmetry of harm. A missing section is visible and recoverable. A truncated section that reads as complete silently misstates legal authority to the directors relying on it.

Note that truncated overrides are frequently *longer* than their base entry, because extraction adds governing-document integration before being cut off. Length comparison alone is therefore insufficient; the ends-mid-sentence rule is what reliably detects them.

### 10.2 Partial Responses Are Never Salvaged

Earlier behavior attempted to recover content from truncated JSON. That path was removed. Truncated JSON implies truncated content by definition, so salvage can only ever produce a fragment while labelling it a success, and the result was then cached and persisted.

The downstream failure was severe. When truncation landed inside a `[expression` , the dangling brace caused the document expression scanner to treat the remainder of the document as one unterminated expression. This surfaced as an unclosed-expression error plus large numbers of phantom errors in unrelated files, including markdown image options and headings swallowed into the match.

`TemplateExpressionHandler::emitAdaptiveTopicContent()` retains a brace-balance guard as a final defense, because it is the single funnel through which every `adaptiveTopic()` tier emits content.

### 10.3 Output Budget And Retry Policy

`max_tokens` is a cap, not a reservation. Billing is on tokens actually produced, so unused headroom is free while truncation destroys content. Budgets should therefore err high.

Two rules follow:

1. A retry after a truncation must request *more* output room than the attempt that truncated. Reducing the budget guarantees a second truncation.
2. A retry after a timeout should compact the *input* context, never the output budget. These are independent dimensions and must not be conflated.

Dense statutory prose runs near 1.6 bytes per token once section symbols, citations, and JSON escaping are counted, which is far below general-purpose estimates. Budgets are derived from `mb_strlen` of the base entry and clamped to a safe range.

### 10.4 Adaptive Calibration

Budgets and deadlines are learned from measured outcomes rather than fixed constants, so they track provider latency and model verbosity as those drift.

* Store: `gendocs/legal_packages/cache/extraction_calibration.json`, shared across associations because latency and verbosity are properties of the provider and model, not of any association.
* Bucketing: keyed by `provider|model`, so changing `AI_EXTRACTION_MODEL` or `AI_LEGAL_MODEL` starts a clean bucket instead of reusing stale ratios.
* Budget: p90 of observed tokens-per-base-character, with a safety factor.
* Deadline: p95 of observed duration, widening per attempt.
* Window: rolling 60 samples, with the top 5 percent trimmed before the percentile is taken.

Three properties are deliberate and must be preserved if this logic is changed:

1. **Percentiles, not averages.** Budgeting to an average truncates roughly half of all calls. The requirement is headroom, not central tendency.
2. **Trimming, not band filtering.** A trimmed percentile rejects a single aberrant run while still following a sustained shift. Median-absolute-deviation band filtering was tried and rejected because it treated legitimate regime changes as outliers and locked calibration to its initial samples.
3. **Truncated runs do not calibrate.** A truncated response reports the cap, not the need, so feeding it back would ratchet budgets upward without bound. The consequence is that the cold-start estimate must usually succeed; if every first attempt truncates, calibration can never bootstrap.

Writes hold an exclusive lock across the read-modify-write and publish by atomic rename, so concurrent extractions neither lose samples nor expose a partially written file to readers.

### 10.5 Failure Diagnostics

Extraction failures are self-describing. The error string carries `stop_reason` , output tokens against the requested cap, and raw response length, which distinguishes the two failure classes immediately:

| `stop_reason` | Meaning                  | Response                      |
| --------------- | ------------------------ | ----------------------------- |
| `max_tokens`  | Output truncated         | Budget is too small           |
| `end_turn`    | Complete but unparseable | Formatting or escaping defect |

The full raw response is written to `Govdoc_Modified/[topic].failure.txt` and cleared automatically on the next successful extraction of that topic. A head-and-tail excerpt is surfaced in the Test Topic/Subtopic dialog, and elapsed seconds are reported live during the run and on both success and failure.

Diagnose from these signals rather than inferring cause from symptoms. Elapsed time alone is misleading: a run that completes well inside the deadline has not timed out, whatever its duration.

### 10.6 Health Verification

```bash
php docs_factory/utilities/govdoc_override_health.php [--jurisdiction=us/ca] [assn_ID ...]
```

The utility applies the same completeness rules as the extraction gate to every stored override, reports each failure with its reason, and exits non-zero when any override looks incomplete, so it can gate a publish step.

Run it after any batch of extractions, before publishing for an association, and when investigating missing or truncated legal content. Remediate by re-extracting the reported topics through Create Documents, Test Topic/Subtopic, with force refresh enabled.

### 10.7 Time Estimates For Document Runs

Create Documents and Publish tell the user how long to expect, and why AI customization is needed when it is. `js/processing-time.js` holds the wording and countdown for both pages. Every estimate adds 20 percent and rounds up to whole minutes.

* **AI customization.** `GovdocModifiedService::planTopicWork()` decides which topics need a new AI request, and the reason, before the first request is sent. The estimate starts from this server's average time for a topic, then adjusts to the pace of the current run. Saved topics are redone when a governing document is replaced, or when reading it again produces different text. Reading it again with the same result costs nothing.
* **Everything else.** `src/ProcessingTimes.php` keeps the last 12 successful times for each combination of publication, format, options and state. No estimate appears until three runs have been timed. Time spent on AI customization is left out.
* **Why by state.** The final AI optimization pass smooths passages where state topics sit close together, so it takes longer in a state with 35 topics than in one with 7. HOAs in the same state share these times, so a new HOA can see an estimate on its first document.
* **Publication ID.** Create Documents takes the ID from the catalog. Publish finds it in the document folder's `_publications.json`, so renaming a folder changes nothing, and publications that share a folder are timed separately. A document with no ID there is not timed and shows no usual time.
* **Storage.** One file, `processing_times.json`, in the AI state folder. It holds publication IDs, formats, options, states, times and dates, but no HOA names, document names or content. It keeps at most 2,000 combinations. Delete it to start again, for example after moving to a faster server.
* **Busy server.** When the one-minute load average reaches the number of processors, the message says the server is busy and that run is not recorded. Any cause counts, not only other users. This works only on Linux, so a Mac is never reported as busy.

### 10.8 Statute Check In The Report For Attorney

The Report For Attorney can compare an association's complete governing documents with statute text. This is separate from the topic extraction described above, which sends short excerpts and exists to customize Adaptive Topics.

* **Law.** Each state's text is in `jurisdictions/[country]/[state]/advisory_statutes.json`, grouped by subject. The check is offered only when that file exists and its `status` is `released`. It uses the statute's own words because an Adaptive Topic can omit or lag the law. A section limited to some association types lists them in `applies_to`.
* **Engine.** `src/GoverningDocumentAdvisoryService.php` holds no state-specific rules. A finding is kept only if it quotes a document and the statute exactly, and the code finds both quotations in those sources. The document's words, the statute's words and the AI's comments are separate fields. When a report is built, a summary that mentions the law, or a comment sentence that states a rule without naming whose it is, is left out. A failed, truncated or incomplete reply is an error, never an empty result.
* **Subjects.** California has eleven groups. The last, use restrictions, covers pets, rentals, solar equipment, signs and flags, and fair housing. It replaced a list of California keyword patterns that is no longer in the app.
* **Documents.** `src/GoverningDocumentReader.php` supplies the complete text. A document that was not processed, or changed since, is named in the report, and the check is not offered until it is processed.
* **Requests.** The browser asks for one group at a time through the `reviewGoverningDocumentsGroup` action, so progress is visible and an interruption costs at most one group. The time left comes from this server's own times for each group, or 40 seconds a group until three have been measured.
* **Saved results.** `governing_document_advisory.json` in the association's folder. Results are reused until the documents, statute text, association type or instructions change. The file quotes the documents, so the retention purge deletes it with them.
* **Settings.** `AI_ADVISORY_MODEL` selects the model and defaults to the standard model. `AI_ADVISORY_DAILY_REQUESTS` limits paid requests for one association in 24 hours and defaults to 33, about three complete California checks.

**Recheck the statute text after every law-change date** (January 1 and July 1 by default; see `law_change_recheck_dates`). 'Check Source Health' does not cover `advisory_statutes.json`. Once a law-change date passes, the Jurisdiction Sources tab shows a notice, and every Report For Attorney warns that the text may be out of date, until you do this:

1. Compare each section with the official page at its `source_url`.
2. If it is unchanged, update only `source_checked`. Associations keep their saved results and do not pay again.
3. If it changed, update `text`, `version` and `source_checked`, and correct any Adaptive Topic that describes it. Saved results that used the old text are then ignored.

The notice stays until every section has a new `source_checked` date.

**Add a state.** `build_statute_checks.php` assembles a state's statute text from the sources already admitted for its Adaptive Topics. It is free and calls no AI:

```bash
php docs_factory/utilities/build_statute_checks.php us/va --out=/tmp/drafts   # review first
php docs_factory/utilities/build_statute_checks.php us/va --write             # save the state's draft
php docs_factory/utilities/build_statute_checks.php --all --out=/tmp/drafts   # every state
```

* It uses only official pages and publishers that reprint the code word for word. Sites that may summarize the law, and older editions, are refused.
* It uses a section only when the text is shown to be whole. A section with a missing subdivision, an unfinished sentence or leftover page menus is left out, and `omitted` names it with the reason. Checking part of a statute can report a conflict that the missing part resolves.
* It writes `status` as `draft`, which the app does not offer. It never replaces a released file.
* Read the draft and its `omitted` list before testing. If an important section was left out, correct its source or add its text by hand.

Before releasing a state, or after changing the instructions or model, measure it with synthetic documents:

```bash
php docs_factory/utilities/advisory_trial.php --jurisdiction=us/ca --subject=core          # free: older methods
php docs_factory/utilities/advisory_trial.php --jurisdiction=us/ca --subject=core --run    # paid
```

## Chapter 11: Source Qualification And The Jurisdiction Regime Model

This chapter covers why a single "the statute for this topic in this state" slot is not sufficient, which association attributes change the answer, and the tooling that measures it. The findings here are measured, not assumed; the commands that produced them are listed in section 11.7 so they can be re-run.

### 11.1 The Governing Assumption And Why It Fails

The source model holds one source per topic per jurisdiction. Reality is that a state commonly governs the same topic through several parallel acts, and which one applies depends on the association, not on the topic. The model has nowhere to record the alternatives, so the discovery step resolves the ambiguity in one of two ways, both bad:

1. **Bundling.** The citation names several acts at once. In Oregon, 25 of 25 stored sources cite ORS chapter 94 and ORS chapter 100 together.
2. **Silent selection.** The citation names exactly one act, looks clean, verifies against a real page, and is simply wrong for every association of the other type.

The second is more dangerous than the first. A bundled citation at least announces its ambiguity; a silently selected one passes verification, link screening, and relevance scoring without a mark against it. Washington is the worst case observed: the unqualified search chose RCW 64.38 for three topics and RCW 64.90 for a fourth, so the bias is not even consistent within a jurisdiction and cannot be corrected after the fact.

Stating the association's attributes removes the ambiguity entirely. Measured with qualified discovery: Oregon returned 5 of 5 clean on each of the two regimes with no cross-contamination, and Washington returned 4 of 4 clean on each of WUCIOA and the legacy Homeowners' Associations Act.

### 11.2 The Five Qualification Axes

Five attributes have been measured as changing the governing authority. They are structurally different from one another and must not be modelled the same way.

::: table-widths-22-40-38

| Axis             | Effect on the answer                                                                                                            | Evidence                                                                                                      |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| Association type | Selects a different **act**                                                                                                | Oregon ORS 94 vs 100; Florida 720 vs 718 vs 719                                                               |
| Adoption vintage | Selects a different **act**                                                                                                | Washington RCW 64.90 vs 64.38                                                                                 |
| Incorporation    | Adds an **overlay act**, additively                                                                                        | ORS 94.640 expressly adopts the ORS 65.357 standard of care                                                   |
| Number of homes  | Adds an **applicability/classification section** that gates whether the substantive section reaches the association at all | Oregon: an 8-lot association returned ORS 94.570 and 94.550(3), which 30-lot and 400-lot associations did not |
| Annual budget    | Selects a different **subsection tier** of one section                                                                     | Florida: \$90,000 revenue returned 720.303(7)(b); \$2,400,000 returned 720.303(7)(a)                            |

:::

Three consequences follow directly:

* **The incorporation axis is additive, not exclusive.** A citation naming both the association act and the nonprofit corporation act is usually correct law, not contamination. Scoring that treats it as a miss will reject good sources.
* **The number-of-homes axis needs a companion citation, not a replacement.** The answer is not a different statute; it is a second statute deciding whether the first one applies. A single slot cannot express "ORS 94.595 governs, but only if ORS 94.570 says it reaches you."
* **Threshold axes are invisible at chapter granularity.** Comparing at act level reports 720.303(7)(a) and 720.303(7)(b) as identical. Any check for threshold sensitivity must compare section plus subsection.

Two limits on the evidence are worth recording. The model did **not** resolve the interaction case where axes conflict, hedging to a generic subsection when asked about a small-parcel association with large revenue, so conflicts between axes require a human ruling. And model behaviour is not stable over time: the stored corpus is 100 percent bundled for Oregon while live qualified runs are clean, so **corpus shape must not be used to predict current model behaviour.**

### 11.3 The Sixth Outcome: No Governing Authority

A jurisdiction may impose no duty of the kind a topic describes. Florida chapter 720 imposes no reserve-study requirement; that duty is the Structural Integrity Reserve Study in chapter 718, which reaches condominiums only.

Discovery previously had no way to express this, so it returned the closest related provision, `720.303(6)`, at confidence 0.75 to 0.92 — at or above the admission threshold, and therefore admitted as though it were the reserve-study authority. The disconfirming evidence sat in the proposal's own notes field, unread.

**Confidence cannot catch this class of error, at any threshold.** The two signals are orthogonal: confidence grades whether the citation is correct, which it was, while the question that matters is whether the duty exists. Measured across 17 items, the confidence gate caught 0 of the 6 proposals the model itself reported as not governing; their confidence ranged 0.80 to 0.92.

The retrieval prompt therefore carries an explicit `governs_topic` field, valued `yes`, `no`, or `partial`, and stated to the model as a separate judgement from confidence. Admission behaviour:

| `governs_topic` | Outcome                      | Recorded as                                                                        |
| ----------------- | ---------------------------- | ---------------------------------------------------------------------------------- |
| `yes`           | Admitted normally            | `coverage: full`                                                                 |
| `partial`       | Admitted, flagged for review | `coverage: partial` plus an explicit review reason                               |
| `no`            | **Not admitted**       | `reason_code: topic_not_governed`, with the closest citation kept for the record |

A `no` outcome returns before the candidate verification loop, so no page fetches are paid for on a topic that is about to be rejected. It is recorded rather than discarded for two reasons: "this state imposes no such requirement" is itself useful guidance for a board, and recording it applies the 365-day retry backoff so the topic is not re-searched at cost on every future sweep. The operator UI reports this as **Not required here**, deliberately distinct from "Use fallback", which would misdescribe a settled finding as a gap to be filled.

One side effect is worth knowing when reading run statistics: after `governs_topic` was added to the prompt, some searches began returning `source_found: "no"` outright where they previously returned a citation. Those stop at the older `no_authority_found` gate instead of the new one, so a low `topic_not_governed` count does not mean the gate is idle.

### 11.4 The Jurisdiction Regime Registry

Counting distinct acts in stored citations cannot distinguish two opposite situations that look identical:

* Nevada is single-regime because NRS chapter 116 genuinely covers every association type. Multiplying discovery across regimes there would be pure waste.
* Arizona appeared single-regime because of a parser limitation (see 11.6). It holds sources for both the Condominium Act and Planned Communities, and 17 of its 19 sources span both.

Only a declaration separates "this state has one unified act" from "we only ever collected one of this state's several acts." That declaration is:

* **Data:** [docs_factory/gendocs/legal_packages/jurisdiction_regimes.json](../../gendocs/legal_packages/jurisdiction_regimes.json)
* **Code:** [docs_factory/utilities/regime_registry.php](../../utilities/regime_registry.php)

Each jurisdiction declares its `model` (`unified` or `parallel`), the profile `axes` that select among its regimes, each regime's match rule, applicability, and the qualifier text sent to the model during qualified discovery, plus any additive `overlays`. Two fields exist specifically to keep the system honest:

* `default_regime` records which act an unqualified search has historically drifted to, so silent bias is visible rather than invisible.
* `verified` is false until a qualified reviewer confirms the acts, effective dates, and boundaries.

**Nothing should be rediscovered against an unverified entry.** The qualifier text is sent verbatim to the model, so a wrong act name there produces confidently wrong law rather than a visible error.

### 11.5 Match Rules: Section Prefixes, Longest First

Regime match rules use `section_prefixes` rather than chapter keys in most jurisdictions, because chapter keys are derived from citation text and are too coarse for dash-form numbering. Texas is the exception and uses `chapters`, because its keys carry the code prefix (`Prop|209` versus `BusOrgs|22`) that a bare section prefix would discard.

Prefixes are tested **longest first, across all regimes**, not in declaration order. Acts nest as strings:

* `35-8A-315` starts with both `35-8A` and `35-8`
* `38-33.3-308` starts with both `38-33.3` and `38-33`

Shortest-match-wins would file every Uniform Act citation under the superseded act it replaced. `matchDeclaredRegimes()` also returns **every** match rather than the first, so a citation drawing on two acts is reported as ambiguous instead of being filed under whichever regime happened to be declared first. That distinction is not cosmetic: filing on first match initially hid twelve ambiguous Virginia sources, because Virginia's acts all sit in title 55.1 and the Property Owners' Association Act was declared before the Condominium Act.

Where two acts share a prefix, as Georgia's do in chapter 44-3, a prefix cannot tell them apart and a `section_ranges` rule must be used instead. Ranges accept hyphenated section numbers compared within one chapter stem; see 12.14.

### 11.6 Known Parser Limits

`citationRegimeKey()` derives an act key from citation text and is deliberately simple. Two limits must be understood before trusting any act-level statistic:

1. **Dash-form numbering collapses.** Arizona sections `33-1242` (Condominium Act) and `33-1803` (Planned Communities) both reduce to chapter key `33`. Arizona consequently reported as 0 percent multi-regime and was briefly treated as a unified-act control case. It is not one. Virginia collapses the same way within title 55.1.
2. **Loose numbers in citation text.** `citationStripNonSectionNumbers()` removes parenthesised years and currency amounts before parsing, because `ORS 65.357 (2023)` otherwise yields a phantom section `2023`, and `revenues of $500,000 or more` yields phantom sections `500` and `000`. Threshold statutes state their thresholds in dollars, so this noise is systematic rather than rare.

Use `--explain` (section 11.7) to see exactly what the parser makes of any citation before drawing a conclusion from an aggregate.

A related caveat applies to link screening: `verifyCandidateContainsSection()` passes when **any** cited section is found on the page, not all of them. An `ok` verdict on a regime-spanning citation therefore validates only one regime's page. `ok` means "at least one cited section is displayed," not "this citation is fully correct."

### 11.7 Command Reference

All commands are read-only unless stated otherwise. None makes AI calls except `try_profile_qualified_discovery.php`.

```bash
# Validate the regime registry. Run after ANY hand-edit.
# Exits non-zero on structural errors; warnings are advisory.
php docs_factory/utilities/regime_registry.php --validate

# Coverage report: which declared regimes have sources, which are ambiguous.
php docs_factory/utilities/regime_registry.php --report [--jurisdictions=us/az,us/va]

# Inspect one citation exactly as the parser sees it.
php docs_factory/utilities/citation_regimes.php --explain="A.R.S. 33-1242 and 33-1803" --jurisdiction=us/az

# Corpus-wide act-spanning analysis (act granularity; see 11.6 limits).
php docs_factory/utilities/analyze_citation_regimes.php [--jurisdictions=...] [--verbose]

# Regression test for the governs_topic admission gate and the verify_topic_match
# text reading. Stubs the AI client, no cost, restores every file it writes.
php docs_factory/utilities/test_governs_topic_gate.php

# COSTS MONEY. Measures whether a profile attribute changes the governing authority.
php docs_factory/utilities/try_profile_qualified_discovery.php \
  --jurisdiction=us/fl --set=threshold \
  --topics=disclosures/general_disclosures --model=claude-sonnet-5 \
  --out=docs_factory/gendocs/legal_packages/cache/probe.json
```

The probe supports two scoring modes because the axes differ in kind. `--set=regime` scores **on-target**: each leg has an expected act, and a leg passes only if it returns that act with no other association-type act mixed in. `--set=threshold` scores **differentiation**: there is no single right act to aim at, so the question is whether the answer moved across profiles. A threshold set collapsing to one answer is ambiguous evidence — either no threshold exists in that state or the model ignored it — and needs a human to read the cited provision.

### 11.8 Methodology Requirements For Future Measurement

These follow from defects already encountered and should be preserved.

1. **Measurement must not mutate the corpus.** `discoverSourceForTopic()` admits sources as a side effect. The probe deliberately calls `runRetrievalSourceSearch()` and `verifyCandidateContainsSection()` instead, so it writes nothing and needs no snapshot/restore. Do not grow an admission step into it. Verify by comparing a `rules.json` checksum before and after a run.
2. **Verify test fixtures; do not trust first match.** A fixture selected as "the first stored source citing 720.303" resolved to `720.3035`, an adjacent section whose page does not display 720.303. Stored citations routinely name several sections, so fixture selection by substring is unsafe.
3. **Add new source fields to the loader whitelist in the same change.** `loadRulesJsonFromBase()` rebuilds source and `topic_discovery` records from explicit field lists. This trap has consumed six fields — most recently `consolidated_citations`, `consolidated_notes` and `consolidated_at`, written by duplicate consolidation and found on eight live sources that the application could not see and would have erased on the next save. It is worth being blunt about why that number is six: the rule was written down here, repeated twice in the release gate, and annotated in the code beside five fields already lost to it, and it still recurred. A field dropped on read is invisible until something has already been lost, so no amount of reminding catches it at the moment it matters. `source_field_whitelist_test.php` now compares every persisted field against the whitelist and fails the suite if one is missing — prefer running the check over remembering the rule.
4. **Compare at the granularity of the effect being measured.** Act-level comparison is blind to threshold axes; see 11.6.
5. **Do not infer current model behaviour from stored data.** The corpus reflects the prompt and model in force when it was written.
6. **Removing a configuration key requires removing its reader in the same change.** `sourceDiscoveryPolicy()` rebuilds the policy array by direct array access on every key, so deleting a key from `config.php` while leaving its line there produces undefined-key warnings at runtime. This is item 3's trap in the opposite direction: that one drops a field on read, this one demands a field that no longer exists. Grep for readers after any config removal.
7. **Audit configuration keys for readers, and search beyond single-quoted PHP.** A key with no reader means the comment describing it is fiction. When auditing, note that keys are also consumed as bare identifiers in embedded JavaScript after `json_encode`, so a search restricted to `'key'` in PHP reports false positives; the jurisdiction alignment ratios and the profiler banner text are read exactly that way.
8. **A stub must implement every method the path under test calls.** `verifyFetchedContentMatchesTopic()` treats any failure as `uncertain` so that an AI outage cannot block discovery. That safety property also means a stub lacking `createMessage()` makes the call throw, get swallowed, and return `uncertain` — the suite then passes every assertion while covering none of the logic. This happened: the topic-match integration was added, the existing regression test passed unchanged, and the new path had never executed. When a function degrades gracefully, a passing test proves only that it degraded.
9. **A test that writes must restore everything it writes, not only the obvious file.** `test_governs_topic_gate.php` correctly snapshotted `rules.json` from the start, but each stubbed call also appended a calibration sample, dirtying a tracked cache on every run. Per-model bucketing kept those zero-valued samples out of real budgets (see 10.4), which is the only reason it was harmless.

### 11.9 Evidence-Backed Claims And Jurisdiction Health Checks

A registry claim verified once is not verified forever. Legislatures amend acts, renumber sections, and occasionally move an obligation between regimes, so the registry needs a mechanism that notices when a claim has gone stale rather than relying on the date it was last reviewed.

Every claim may therefore carry an `evidence` block naming the authority, the URL, and the exact quote that supports it:

```json
"evidence": [{
  "claim": "ORS 65 director duties apply regardless of incorporation",
  "authority": "ORS 94.640",
  "url": "https://www.oregonlegislature.gov/bills_laws/ors/ors094.html",
  "quote": "whether or not the association is incorporated under ORS chapter 65",
  "checked_on": "2026-09-13"
}]
```

```bash
php docs_factory/utilities/regime_registry.php --health [--jurisdictions=us/or]
```

The check re-fetches each authority and confirms the quote still appears. It exits non-zero when any quote has gone missing, so it can gate a release or run on a schedule. Evidence may be attached to the jurisdiction, to a regime, or to an overlay; claims with no evidence are reported as unverifiable rather than assumed sound, and a jurisdiction absent from the registry is reported as needing bootstrap rather than treated as an error. That makes the check safe to run against jurisdictions the system has never visited.

Four behaviours exist because each was a real false result during construction:

1. **The section-anchored excerpt is checked before the raw page.** Preferring whichever text is longer inverts the priority: on client-rendered sites the page shell is larger than the excerpt while containing none of the statute, which reports a confident "the law has changed" for a law that has not.
2. **A page under 2000 characters with no section text is inconclusive, not failed.** Several chapter URLs return a table of contents; searching one produces a false negative that looks authoritative.
3. **A missing section symbol is tolerated.** `verifyCandidateContainsSection()` returns nothing for `Ala. Code 35-20-1` but succeeds for `Ala. Code § 35-20-1`. Evidence records are hand-written, the requirement is invisible, and the failure presents as a law change rather than as a malformed citation, so the checker retries with the symbol inserted.
4. **An unreadable page is reported separately from a vanished quote.** Both used to return `quote_missing`, which told operators a located act was unproven when the only real problem was a publisher's website. Utah's Community Association Act was recorded with the right section, URL and quote and still reported as though nothing had ever been found for it.

The verdicts a check can return:

| Verdict                | Meaning                                                                 |
| ---------------------- | ----------------------------------------------------------------------- |
| `ok`                   | Quote found in the section text or on the page.                         |
| `quote_missing`        | Section text **was** read and the quote is genuinely absent. The real "law may have changed" signal. |
| `text_unreadable`      | Page fetched, but no section text could be located in it — typically a site that renders its text in the browser. Says nothing about the law. |
| `unverifiable_format`  | The cited document is a PDF whose text could not be extracted. PDFs are read, not refused — a chapter PDF is often the only readable copy a legislature publishes. |
| `unreachable`          | The page did not respond.                                               |
| `inconclusive`         | Page too short and carrying no section text; likely a contents listing.  |
| `incomplete`           | The evidence record itself lacks a URL or a quote.                      |

Only `quote_missing` warrants confirming against the official source before editing the registry — there the quote really is gone, whether because the law changed, the citation was wrong to begin with, or the publisher restructured the page. The remaining verdicts describe the publisher's site, not the statute, and editing the registry in response to one would discard a sound claim.

#### Auto-ratification mechanics

`regimeAutoRatifyAssessment()` accumulates **every** failing rule into one blocker list and treats a jurisdiction as eligible only when that list is empty. No rule short-circuits, so it is wrong to describe any rule as firing first or as taking precedence; they are simultaneous conditions, and a jurisdiction can fail several at once.

Two details matter when reading a result:

1. `min_confidence` is tested **only** against claims carrying a `bootstrap_confidence`, meaning claims an AI proposed. A hand-authored claim never received a score and is judged on corroboration alone, so a registry of hand-authored claims is unaffected by that threshold at any value.
2. Evidence rules are per evidence record, not per claim. A claim with three evidence records is checked three times for live quote presence, so one stale quote among several blocks the whole jurisdiction.

There is deliberately **no official-host requirement**. Source discovery had already settled that question the other way — authority is a preference, official tried first, a secondary publisher accepted only when no official page proves out, and the winning tier recorded. A veto here contradicted that and made the states whose own legislatures publish unreadable pages unratifiable even when their statutes verified word-for-word on a readable mirror. Evidence records carry `authority_tier` (`official` or `secondary`) so provenance stays visible instead.

#### Reading what the publisher actually serves

Three measured behaviours, each of which turned a sound Utah provision into a false failure:

* **PDFs are read.** `regimeFetchPdfText()` uses the same extractor as source screening, `extractPdfTextFromBytes()`: poppler's `pdftotext` when installed, Ghostscript otherwise (section 12.26). Utah's chapter PDF yields 240,000 characters of clean statute text while its per-section HTML yields none.
* **A shell page is followed.** `regimeRecoverSectionPageUrls()` looks for same-directory pages whose filename repeats the cited section's numbers in order. Utah's `57-8a-S103.html` is a 3KB navigation shell; the versioned page beside it carries the section. Several candidates are returned because the first filename match is often a related page — Utah lists a `_bills.html` first — and a wrong guess simply fails to verify.
* **Quote matching tolerates a missing space.** Collapsing runs of whitespace is not enough when the space is *absent* rather than doubled: le.utah.gov renders `(2)This chapter applies` where the record reads `(2) This chapter applies`. That one character was the entire failure.

#### Revocation requires a regression

Revocation answers "did something that **did** corroborate stop corroborating?", so it fires only on an actual verification failure. Declaring a new claim with no evidence yet is an expansion of scope, not a regression — revoking on it would discard a standing, corroborated result over a claim nobody has examined, which is what would have happened to us/ca when an extra overlay was added. An unevidenced claim still blocks *promotion*, which is the rule that belongs to it. A human ratification is never revoked automatically.

#### Refreshing a quote the law has moved past

`regimeRefreshStaleQuote()` runs only on `quote_missing` — the section was read and the recorded passage is genuinely not in it, which means a stale record rather than an unreadable site. Utah's 57-8-2 quote predated the 2026 amendment.

Three constraints keep it honest. The replacement must itself verify before it is kept. It is chosen for applicability language rather than being any sentence that would pass, because any sentence from the right section verifies and an arbitrary one would prove only that the section exists. And `previous_quote`, `recaptured_on` and `recaptured_because` are stored, because an amendment that changes an act's scope is exactly what a reviewer needs to see — the old passage is retained rather than quietly overwritten.

`regimeAutoRatifyPolicy()` deliberately carries **no local defaults**. It throws when `config.php` has not been loaded rather than substituting literals, because a local default that drifts from the configured value applies a different threshold than the one an operator reads in configuration. This mirrors `sourceDiscoveryPolicy()`, and the hazard is not hypothetical: the removed fallback specified `0.75` against a configured `0.5`.

#### Evidence is kept even when it cannot be re-read

A bootstrap that locates an act but cannot re-read its quote once used to discard the passage, leaving `evidence: []` — a state indistinguishable from never having looked, and reported to operators as though nothing had been recorded about the act. The passage is now retained with its verification verdict attached.

`regimeAdoptRecordedFindings()` additionally adopts passages already sitting in `bootstrap.findings` onto regimes that carry no evidence, so a jurisdiction recorded before this change recovers without paying for a fresh search. It runs inside `regimeRatifyFromEvidence()` — the single decision path — so the admin button and the command line cannot disagree, and the result is persisted even when the outcome is `blocked`, which is the case that needs it.

Adoption asserts nothing. Every adopted record is re-checked by `regimeAutoRatifyAssessment()` and still blocks ratification if it does not verify. Matching is **exact only** — regime key equal to finding type, or normalised act name equal to label. No prefix or range heuristics: Utah's two acts differ by a single trailing letter (`57-8` against `57-8a`), and a "close enough" rule would file one act's scope provision under the other.

### 11.10 Admission Gates: What Actually Decides

Admission is decided by two hard rules and one preference. There is no confidence threshold at all.

| Rule                                        | Status                             | Where                                                      |
| ------------------------------------------- | ---------------------------------- | ---------------------------------------------------------- |
| Cited section present on the retrieved page | **Hard gate, unconditional** | `verifyCandidateContainsSection()` in the candidate loop |
| HTTPS                                       | **Hard gate**                | `require_https_url`                                      |
| Official versus secondary authority         | Ordering preference, not a gate    | `jurisdictionAuthorityPreference()`                      |
| Topic match against retrieved text          | Flags for review, never rejects    | `verify_topic_match`, section 11.11                      |

The containment rule has deliberately **no switch**. A candidate that fails it is skipped and the next candidate is tried; when all are exhausted the topic returns `no_verifiable_page`. It also subsumes reachability, since a page that cannot be fetched cannot be shown to contain the section, and it rejects bills and session laws, which are changes to the law rather than the law of record.

Authority is a preference rather than a requirement. Candidates are ordered official-host-first, so an official source is always tried before a commercial publisher such as Justia or Cornell LII; a secondary source is accepted only when no official page proves out, and the tier that won is recorded as `official` or `secondary` so it stays visible downstream rather than silently equivalent to the statute site. The per-jurisdiction escape hatch is `source_discovery.authority_preference = "secondary_only"` in that jurisdiction's `rules.json`.

Confidence plays no part, and the setting that once expressed it has been **removed rather than lowered**. It was measured not to predict correctness: regime probes reported 0.90 to 0.92 on four citations that were all unreachable, and evidence-stage records only ever took two values, 0.9 and 0.3, which makes a fractional threshold meaningless. Deleting the key rather than defaulting it to zero is deliberate, because a dormant threshold invites a future maintainer to "just raise it a little" and reintroduce a gate on a signal that does not discriminate. This is the same finding as section 11.3 arrived at from a different direction: confidence grades the model's belief about itself, and the gates that work grade facts about the page.

Removing it also retired the `low_confidence` coverage-gap preset, which offered operators a filter named *Sources below the confidence floor* that could never return a row once the floor was zero — and would have surfaced noise as though it were a defect list if it ever did.

Confidence thresholds that remain elsewhere are legitimate and unrelated, because they grade different questions: `legal_check_auto_apply.min_confidence_default` gates whether AI-recommended text is applied without human review, and `governing_suggestions_config.min_confidence` gates whether an extracted value is written into an empty profile field. Both are decisions about accepting *generated output*, not about whether a citation is real.

#### A configuration switch must have a live reader

Until 2026-09-14 the policy array advertised three switches — `require_cited_section_present`, `require_reachable_url`, and `require_official_domain` — that were read **only** by `assessSourceDiscoveryCandidate()`, a function left behind with zero callers when retrieval-grounded discovery replaced it. The failure mode was not merely cosmetic: `require_official_domain` defaulted true and therefore asserted the opposite of the live behaviour, which knowingly admits secondary publishers. A maintainer reading the configuration would have drawn a false conclusion about what the corpus contains.

The function and the three switches were removed. The rule that follows is narrow and worth enforcing in review: **a switch in `$source_discovery_policy` must be read by code on the live path.** Confirm by grepping for readers outside `config.php`, and prefer exercising the gate over reading it, since reading is exactly what produced the wrong conclusion.

The same audit should extend to operator-facing text, which misleads more directly than a comment does. The source-search results panel stated *"Automatic admission threshold: N% confidence, valid official HTTPS source, and reachable URL"* — three claims, all false by then: confidence gated nothing, official was a preference rather than a requirement, and reachability had been subsumed by the containment test. Interface copy describing a rule set is a second place the rules are written down, and it drifts exactly as comments do.

### 11.11 Topic-Match Verification Against Retrieved Text

Containment proves *identity* — the cited section is displayed on the page. It cannot prove *aptness* — that the section addresses the topic being asked about. The `governs_topic` field of section 11.3 asks that second question, but it asks the model, which answers from training knowledge without reading the page it just proposed.

`verify_topic_match` closes that gap using evidence already in hand. `verifyCandidateContainsSection()` fetches page text through the generic `fetchSourceExcerptForRecommendation()` and returns it as `$check['excerpt']`, so the check costs one small model call and **no additional fetch**.

Its behaviour is deliberately weaker than a gate:

1. A `no` result sets `coverage: partial` and appends an explicit review reason. It never rejects a source.
2. The verdict and its reason are recorded as `topic_match` and `topic_match_reason` on the source verification block.
3. The check exists to catch clear mismatches, not to impose a second hard requirement, so any AI failure or malformed response is treated as `uncertain` and changes nothing.

**Why this generalises, and why it previously did not.** The capability existed before but was wired to `fetchSpecializedSourceContent()`, whose registry holds exactly one entry: an Alabama GraphQL fetcher added because that site is a client-side SPA whose rendered HTML contains no statute text. Gated that way, the check was a no-op everywhere else. Measured across us/ca, us/fl, us/nv, us/al, and us/or, a generic excerpt was available for 15 of 15 sources while the specialised fetcher covered 3 of 15 — and the Alabama rows returned byte-identical lengths from both paths, because the generic fetcher already routes through the specialised one. Alabama therefore needs no special-casing at the call site.

Discrimination was confirmed against live text for Cal. Civ. Code § 4765: `architectural/approval_authority` returned `yes`, and `reserves/funding_requirements` returned `no` with the reason that the section concerns architectural approval procedures rather than reserve studies. Contrast that with confidence, which does not separate good from bad in either direction.

The check runs at admission, so it applies to **newly discovered sources only**. Sources admitted before it existed carry no `topic_match` value, and absence of the field must not be read as a passing verdict. Configuration is `verify_topic_match` (`SOURCE_DISCOVERY_VERIFY_TOPIC_MATCH`, default on); the cost is one small call per admitted source.

Cases C and D of `test_governs_topic_gate.php` cover this behaviour without AI cost. Case C is the one that matters: the stub reports `governs_topic: "yes"` while the text reading returns `no`, and the assertion is that coverage is downgraded to `partial` anyway. That is the whole point of the check — a reading of the page outranks the model's claim about a page it did not read.

### 11.12 Relevance Screening Is Deterministic, Not AI

The Jurisdiction Sources tab presents two sequential operations that are easy to conflate, and conflating them produces wrong expectations about how much verification a corpus has actually received.

1. **Screen source pages.** Re-runs the containment test against each stored source and reports whether the page still displays its cited section.
2. **Verify All Source Relevance.** Scores each source against each topic using `scoreInventoryItemAgainstSource()`, which is a keyword and tag match, **not a model call**.

The scoring runs on one of two paths, which is worth knowing when reading records. A source that carries explicit `topic_keys` tags is scored against those tags alone: a sentinel 10 when the topic is listed, 0 when it is not. A source with no tags falls to `scoreInventoryItemAgainstSource()`, where a matching cited section number scores 4 and each additional shared content word scores 1. The admission threshold for the untagged path is `evidence_fuzzy_relevance_min_score` (default 3), clamped below 10 so the explicit-tag path always counts as relevant.

Two consequences for maintainers and for UI wording:

* The **Auto-matched (not reviewed)** badge means a deterministic match, not an AI reading. Documentation and interface text must not describe it as AI-verified. The existing tooltip states this correctly and should stay that way.
* Records carry `decision: deferred` until a human reviews them, so a status line reading *N pending of N* immediately after a completed run is the normal resting state, not a defect.

This is precisely why section 11.11 matters. Before it, nothing in the pipeline read statutory text semantically; identity was checked deterministically and relevance was matched lexically, leaving aptness entirely to the model's unread self-report.

### 11.13 Check-Run Cache Invalidation When The Corpus Changes

A check run is a cache keyed to the source list that existed when it ran. Replace or extend that list and two separate things go stale, not one.

**Records.** `loadCheckRun()` partitions stored records against the live sources. Survivors are kept; the rest move to `retired_records`, which is never deleted, so a record returns automatically if its source returns. Matching is by canonical source location rather than citation string, because citations are routinely reformatted — a us/ca corpus refresh that rewrote section symbols would have discarded all 596 stored records under naive string matching, when in fact 176 still pointed at live sources and only 420 were genuinely orphaned.

**The run header.** This is the part that is easy to miss and was missed. The header fields — `checked_at`, `status`, `record_count`, `completed_count`, `total_count`, `last_source_index` — describe the *previous* corpus, and the operator UI reads them directly, so a replaced corpus still reported a completed verification dated weeks earlier. `last_source_index` is worse than a display defect: it is a resume position into the old list, and resuming at index 18 of a list that now holds 28 different sources restarts at the wrong source. On retirement these fields are moved to `superseded_run` for provenance and the UI degrades honestly to *no run yet*.

The general rule is worth stating plainly, because it generalises past this subsystem: **when invalidating cached data, invalidate the summary and header fields as well as the rows.** A header outlives the data it summarises and keeps asserting a conclusion the rows no longer support.

**Discarding drafts changes the header too.** A check run's `completed_count` is the number of topics with a draft. Discarding drafts (single or bulk) therefore recomputes it with `checkRunRefreshCompletedCount()`; left alone, the next 'Generate' reuses the saved run and reports a stale figure as "ready for review". The reused-run responses also carry a live `distinct_topic_count`, which the client prefers over the saved figure. The rule: a count shown as "what is ready" is derived from the rows at the moment of display, and a saved counter is only a cache. Pinned by `check_run_completed_count_test.php`.

A related invariant applies to jurisdiction metadata: the `last_verified` stamp in `rules.json` must not lag the newest `last_verified` among its own sources. A jurisdiction claiming to be verified earlier than the evidence it rests on will misreport review scheduling.

## Chapter 12: Source Health, Repair Boundaries, And Trust Provenance

This chapter covers the passive health snapshot surfaced in the Review table, the split between the two repair mechanisms operators can trigger from the Jurisdiction Sources tab, when a defective source is rejected rather than repaired, and two traps found while building this: one where an act-spanning citation was flagged as a defect it is not, and one where a stored "link checked OK" status turned out to prove nothing about the link itself.

### 12.1 The Health Column Is A Snapshot, Not A Check

Three per-source operations exist and must not be conflated, because they differ in cost and in what they prove:

| Operation                                       | Cost                                | What it proves                                                                                                             |
| ----------------------------------------------- | ----------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Integrity check (`sourceIntegrityFindings()`) | Free, offline                       | Structural defects already visible in stored data: bad URLs, act-spanning or act-unrecorded citations, unmatched citations |
| Link screening (`checkSourceLinks`)           | Free, but fetches every page        | Whether the cited section is still displayed today                                                                         |
| Relevance verification                          | Free, deterministic (section 11.12) | Whether a source is tagged or scored against a topic                                                                       |

`sourceHealthSummary()` (`docs_factory/utilities/source_health.php`) does none of these itself. It reads whatever the three checks have already recorded — `link_status` on each source, the last relevance run's header, and a fresh (free) integrity pass — and reports it as a single per-jurisdiction rollup for the Review table's Health column. Running it never changes anything on disk; it can go stale the moment a source is added or a page changes, and its only guarantee is that it reflects the most recent check of each kind that was actually run.

The Health pill's number is the count of sources affected by the **worst-severity** finding, not the number of finding categories. An earlier version showed category count and reported "1" for a jurisdiction where 17 sources needed review — a smaller number for a larger problem. A trailing `+` marks that lower-severity findings also exist, kept out of the headline number so it never collapses two facts into one.

### 12.2 Source Provenance: Legacy Sources Are Not Verified Sources

`sourceHasReliableProvenance()` classifies a source as reliable only when it carries `discovered_at` or `topic_discovery` — i.e., it was admitted by a discovery pass that checked its origin. Measured 2026-09-15: 86 of 240 stored sources (36 percent) carry neither field. Most still check out — 65 of the 86 hold a current `link_status: ok` — so the right response is a trust tier, not a purge: a legacy source's link can be perfectly healthy while its provenance (was the right body of law chosen, was the topic match checked) was never established by anything this system can verify after the fact.

This tier gates two things:

1. **The discovery skip-gate.** A fresh "Search for Official Sources" run skips a topic already covered by a *reliable* source, since re-searching only spends money to relearn what is already known. A legacy source does not qualify for the skip — it is searched again like an uncovered topic, because its origin was never checked and leaving it unexamined would let a suspect citation sit unexamined indefinitely. An explicit override (`force_research`) exists for an operator who wants a second opinion even on a reliable source.
2. **The "Already listed" label.** A topic already covered by a reliable source reads "Already listed." A topic covered only by a legacy source reads "Listed (unverified origin)" in a distinct color, so a legacy source's presence is never mistaken for a vetted one.

### 12.3 Repair Is Two Independent Mechanisms

`sourceIntegrityRepairableCodes()` and `sourceIntegrityFreeRepairableCodes()` in `docs_factory/utilities/source_integrity.php` gate two mechanisms that must not be merged:

| Mechanism                                                                                    | Codes                                                                              | Gate                                                 | Cost |
| -------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------- | ---------------------------------------------------- | ---- |
| `sourceIntegrityRepairTopic()` — AI search, once per governing act                        | `uncodified_url`, `insecure_url`, `act_not_recorded`, `citation_unmatched` | Requires the jurisdiction's regime entry`verified` | Paid |
| `sourceIntegrityRebuildContentsPageLinks()` — deterministic URL rewrite from the citation | `url_is_contents_page`                                                           | None                                                 | Free |

`url_is_contents_page` was originally placed in the AI-search list. That was wrong in a way that produced a visibly wrong instruction: every group's "what to do" text is overridden to "Confirm this state's governing acts first" whenever a code sits in the AI-search list and the acts are not yet confirmed, regardless of whether *that* code's own repair depends on the acts at all. A landing-page link has nothing to do with which act governs a topic, and rebuilding it needs no act confirmation — so an unconfirmed jurisdiction was telling operators to solve a link-quality problem by confirming legal authority, which does nothing for it. The fix was to give the free mechanism its own list, checked independently by the frontend before the AI-repair gate is even considered.

### 12.4 Rejection Is Not Deletion, And Is Distinct From The Chapter 11 "Never Delete" Rule

Section 11.1's rule against deleting a source and re-searching is about a specific, measured failure: deleting Oregon's only source for a topic and re-searching returned a materially worse replacement, leaving the topic with **no** authority at all — a silent gap, which this subsystem treats as worse than a flagged defect.

Source rejection is a different action with a different safety property. When the AI-search repair has been genuinely attempted for a citation-level defect and confirms no replacement, `sourceIntegrityRejectUnrepairable()` sets the same `admission_status: rejected` the reviewer's own manual "Reject this entire source" control already sets. The record, its citation, and the reason stay on disk; a badge marks it Rejected; one click restores it. Nothing is silent, and nothing is gone — only its use as authority stops, and generation falls back to the resolver chain for that topic instead of citing a source proven wrong.

`sourceIntegrityCitationLevelCodes()` intentionally holds only `uncodified_url`, `insecure_url`, and `citation_unmatched` — defects that are properties of the citation or the document type, wrong for every subject the source covers. `act_not_recorded` is deliberately excluded: it means one subject was searched without naming an act, which says nothing about whether the citation itself is sound, and rejecting the whole source over it would discard good subject mappings for a bookkeeping gap. `citation_spans_acts` is excluded for the reason in the next section.

A rejected record must be **kept, not deleted**, because it is also discovery's memory. `sourceDiscoveryRejectedCitations()` builds the list of citations a jurisdiction has set aside by reading its rejected source records, and `discoverSourceForTopic()` refuses to admit any citation on that list. Deleting a rejected record removes the citation from the list, and the subject then looks uncovered: the next search proposes the same citation, verifies it on the page, and admits it again. Deletion is only appropriate for clutter — an exact duplicate or a test entry — never for a citation judged wrong.

### 12.5 One Act Can Govern Several Association Types: `citation_spans_acts` Is Informational

A finding once reported "this citation covers more than one of the state's governing acts, so it cannot be matched to a single kind of association" as a defect. The inference is false in general, proven by the jurisdiction registry's own data: California declares a single act, `common_interest` (Davis-Stirling), whose `covers_association_types` lists condominium, planned_community, and cooperative together. Act count does not determine association type, so a citation naming two acts is not evidence of ambiguity — for the jurisdictions that do declare several acts, `covers_association_types` is not even recorded, so the original claim had no data behind it in either direction.

The check is now `info` severity: it reports the fact (a citation names sections from more than one act) without implying a defect, because nothing downstream selects sources by act — selection is by `topic_keys` — and a citation naming both acts a subject is governed under is usually the fuller answer, not a mistake.

This check is also unrelated to section 12.6 despite sitting next to it in code. Confirmed by testing already-rebuilt Alabama sources with proper section-specific deep links: they still span acts, because the citation text itself bundles both with "see also," independent of what the URL resolves to. Reading the URL and reading the citation text are two different, independent checks; an earlier comment in the code claimed one explained the other, and it was wrong.

### 12.6 Detecting Table-Of-Contents Links, And Why A Stored `ok` Can Still Be Misleading

`sourceUrlIsContentsPage()` flags a URL when the citation names a section but the URL identifies none — but a stored `link_status: ok` does not automatically disprove the guess, because of how content verification actually works for some hosts.

`fetchSourceExcerptForRecommendation()` checks `sourceContentFetchers()` (`docs_factory/utilities/legal_maint.php`) before reading a page at all. When a host is registered there, it calls a specialized, citation-keyed fetch — for Alabama, a direct GraphQL request to the legislature's own API — and never touches the stored URL if that succeeds. Measured directly: fetching Alabama's stored landing page with curl returns 59,401 bytes of Next.js shell and **zero** bytes of statute text, yet every citation checked against it scored `ok`, because the specialized fetcher supplied the real text through a side channel the stored link plays no part in. A person who opens that link sees only the landing page.

The rule that follows: `link_status: ok` is trusted as evidence the *stored link itself* displays the content only when the host has no specialized content fetcher (`sourceUrlUsesSpecializedContentFetcher()`). For a host on that list, `ok` proves the citation is real and findable somewhere, not that the link is good. A host with no specialized fetcher — Nevada's PDF manual is the control case — has no such side channel, so its `ok` genuinely came from reading the fetched page, and is trusted.

### 12.7 Deferred Findings: When "Confirm The Acts" Stops Being A Real Instruction

Several findings can only be repaired once a jurisdiction's governing acts are confirmed (`verified: true` in the regime registry). That instruction is a real next step only while confirming the acts is still worth attempting. Once a paid search has already been run (`bootstrap.generated_on` present on the registry entry) and the acts are still not confirmed, repeating the same instruction asks the operator to fix a stuck finding using a step already shown not to work.

Such findings are moved out of the counted, headline "N kind(s) of problem found" line into a separate, uncounted, unlabeled-as-urgent section — collapsed, titled by count, with its own explanation of why nothing is offered — rather than either staying in the alarming list or being hidden entirely. The subsystem's long-standing rule (11.3, 12.4) is that a flagged, visible item is safer than a silent one; a permanently unresolvable item wearing the same badge as an actionable one is a different failure of the same kind, misrepresenting urgency rather than existence.

A manual "an attorney has confirmed this" override was built as the completion path for this state, then deliberately removed. This application's operating premise is that an admin runs it without routine attorney involvement, and every generated document already carries a mandatory attorney-review instruction before use — so a rubber-stamp control asserting legal confirmation, recorded only as an admin's own click, misrepresented what had actually been established. If a future need for a genuine human-confirmation path arises, it should capture who confirmed the acts and how, not merely that a button was pressed — this was a considered removal, not an oversight, and should not be silently reintroduced.

### 12.8 Stale Async Poll Callbacks Can Overwrite A Finished Result

Any status line fed by `setInterval` polling a server-side progress file has a race that `clearInterval()` alone does not close: it stops *future* ticks, but a tick already suspended on its own `await` will still resolve and repaint the DOM after the main operation's own result has been shown. The visible symptom is a spinner and a stale "in progress" message that never clears, because no later tick exists to correct it.

The fix is a boolean guard (e.g. `progressStopped`) set in the main operation's `finally` block, checked immediately after the poll's own `await` resolves, before that callback touches the DOM. This is distinct from the timing bug in 11.9's "processed" counter — this one is about a callback executing after its result is no longer wanted, not about the number reported inside it. Both the confirm-acts flow and the source-discovery search in `pages/admin_legal_packages.php` had this race; both needed the same guard.

A related repaint trap: a poll that rebuilds an animated element restarts its animation. The source-search status box was rebuilt every 1200 ms while its pulse ran 1600 ms, so the fade-out never finished and read as a hard cut. `_sourceDiscoveryProgressPaint()` replaces only the wrapper's contents and leaves the animated element alive. Any polled status with a CSS animation needs the same treatment.

### 12.9 PHP Does Not Allow Reference Assignment Inside A Ternary

`$bucket = $cond ? &$a : &$b;` is a syntax error, not a warning. A conditional choice of which array to append to and read from must be written as an `if`/`else` that performs the reference assignment (`$bucket = &$a;`) on each branch separately.

### 12.10 The Regression Suite Is The Record Of Why These Rules Exist

The rules in chapters 11 and 12 were each written after a defect, and most of those defects shared one shape: a check that confirmed something easy and reported it as something hard. A year matched as a section number. A page heading accepted as statutory text. A count of findings labelled a count of sources. A deferred problem rendered as a clean bill of health. Every one of them looked like a green light, which is why prose alone does not protect them — a future change can satisfy the sentence in this guide and still break the behaviour it describes.

`php docs_factory/tests/run_tests.php` (also `composer test` / `npm test`) runs every regression test in one pass and exits non-zero if any fails. It discovers `docs_factory/tests/*_test.php` and the older `docs_factory/utilities/test_*.php`, which stay where they are because this guide links to them by path. Assertions are deliberately worded as promises about behaviour — `an UNREACHABLE site is never settled`, not a method name — so a failure reads as the broken guarantee rather than as a broken function.

Two rules of the suite matter beyond convenience. A test must build its own scratch jurisdiction and delete it, never asserting against live jurisdiction data: an early version pinned itself to one state's pending findings and reported failure the moment those were legitimately cleared. And a file that finishes without asserting anything is treated as a failure, not a pass — exiting 0 having checked nothing is the most expensive green light available, because it looks like coverage.

Tests that need a local web-server fixture live in `docs_factory/tests/needs-fixture/` and are excluded from the run. They are not obsolete; their fixtures were never committed, so every assertion fails with `unreachable`. A test that fails for a missing fixture trains the reader to ignore red, which is worse than having no test at all. See the README there for what each one covers and how to restore it.

### 12.11 A Page Can Name The Cited Section And Still Contain No Law

Section 12.6 covers a stored `ok` that proves the citation is findable somewhere rather than at the stored link. This is the next layer down: an `ok` that proves nothing was read but a heading.

`verifyCandidateContainsSection()` returned `contains: true` on three conditions — the page was retrieved, the cited section token appeared as a locatable heading, and the page was not a bill. None of them asks whether the statute is present. Alaska's cross-reference endpoint (`statutes.asp?type=xRef&sec=`) answers every request with a section heading, a history note and a site disclaimer: 595 bytes, no operative text. Fourteen sources verified against it and every one scored `ok`. A keyword check would not have caught it either — for AS 34.08.800 the heading is literally "Obligation of good faith", so searching the excerpt for the phrase succeeds while the law itself is absent.

`excerptLooksHeadingOnly()` now runs inside that function and yields a distinct `heading_only` verdict. The threshold was measured before adoption, not chosen: with the heading and the site's own apparatus removed, the failing response leaves 4 words, Alaska's *shortest* real statute — a single sentence — leaves 23, and a long one leaves 68. Re-screening all 266 stored sources produced zero sources that had been `ok` and no longer were.

Two properties of that verdict are deliberate and should not be casually changed.

It is **not** in `sourceIntegrityCondemningLinkStatuses()`. A condemning verdict means the page was read and is definitively not the cited law, which justifies eventual auto-rejection. `heading_only` means the opposite: the page names the *right* section and simply is not displaying it. Alaska's citations were all correct; the fetcher was wrong. Treating this as condemning would have auto-rejected eight sound sources over a site quirk. For the same reason it ranks just below `ok` in `SOURCE_LINK_STATUS_RANK` — a live page naming the right section is a better link than one that has lost it entirely.

The boilerplate patterns it strips are **case-sensitive and anchored to exact site wording**. A first attempt stripped from the word "notice" case-insensitively and deleted the operative text of five sound sources, "notice" being among the commonest words in association statutes ("Notice of meetings", "shall give notice of"). Loosening these patterns to catch a new site will silently condemn real law elsewhere; add a narrow pattern for the new site instead, and re-run the estate dry run before trusting it.

### 12.12 A Page Can Carry Plenty Of Text And Still Be Citing The Law Rather Than Stating It

The third door into the failure of 12.11, and the one the previous two rules were blind to by construction. Containment proves the section number is on the page; `excerptLooksHeadingOnly()` then proves the page carries *some* text. Neither asks what that text is.

Arkansas's three sources rested on a 2009 legal guide published by a literacy charity, and the passage stored as proof for two of them was the guide's **footnote block** — roughly forty references in a row, `10 Ark. Code Ann. § 4-33-203.  11 Ark. Code Ann. §§ 4-33-701, 820.` A footnote block is long and wordy, so the heading-only bar clears it comfortably. A citation check was satisfied by a citation list, and it stood as the authority for `business_judgment`, `standard_of_care` and `duty_of_loyalty`.

`excerptLooksLikeCitationList()` now runs after the heading-only rule and yields a distinct `citation_list` verdict. Two signals, **both required**, measured across all 90 passages on file on 2026-09-21:

| | failing block | highest/lowest sound passage | rest of estate |
|---|---|---|---|
| citation markers per 100 words | 9.34 | 2.50 | ≤ 0.96 |
| share of words left as prose | 0.36 | 0.81 | > 0.90 |

The bars sit at 4.0 and 0.60 — in the open space between those columns rather than up against real law. Applied to the whole estate the rule flags the two Arkansas blocks and nothing else.

Requiring both signals is what keeps cross-referencing statutes safe. A definitions or quorum section quotes other sections heavily — Alabama's § 10A-3-2.06 is the densest sound passage on file — but it still reads as sentences, so its prose share stays high. A floor of eight markers stops a short passage qualifying on density alone: two references in twenty words is denser than the footnote block and is simply a statute pointing elsewhere.

Like `heading_only`, this verdict is **not** condemning and ranks just below `ok`. The Arkansas guide genuinely discusses the cited sections; the read landed on its apparatus. The repair is to read the document differently, not to conclude the citation is wrong.

One thing this rule deliberately does not do is judge *what kind* of document was read. Arkansas's third source stored a court opinion — real prose, correctly not flagged here — which is a separate question from whether a passage is law at all.

### 12.13 Preferring Official Sources Only Works On Sources The Search Returned

Discovery has ranked candidates official-host-first for some time, and the ranking is correct: `sourceDiscoveryEvaluate...` orders every candidate by `sourceDiscoveryIsLikelyOfficialHost()` before trying any, and records the admitted tier as `official` or `secondary`. What the ranking cannot do is prefer a page nobody found. When a web search returned only a mirror, the mirror was ranked first *because it was the only candidate*, verified perfectly well, and was admitted.

Measured 2026-09-21: 14 of 253 screening-`ok` sources carried no official URL at all.

| host | sources |
|---|---|
| california.public.law | 7 |
| colorado.public.law | 5 |
| case-law.vlex.com | 1 |
| nevada.public.law | 1 |

This is not a statement about those states. California had 18 sources on leginfo and 3 on senate.ca.gov at the same time; Nevada had 34 official and one stray. The gap was supply, not judgment — every one of the 13 mirror URLs had an official equivalent that resolved and verified on the first attempt.

`sourceOfficialUrlForCitation()` closes it by **constructing** the publisher's URL from the citation rather than waiting for a search to surface it, and discovery tries that ahead of every returned candidate. Two properties are load-bearing.

**A builder refuses rather than guesses.** Each returns `''` when it cannot be confident: an unmapped California code (Gov, Bus & Prof) is not built as `CIV`, a Nevada citation with no NRS marker is not built at all, and a jurisdiction with no entry produces nothing and falls back to ordinary ranking. Every URL a builder returns is a claim about where a state publishes its law.

**A built URL is a proposal, not proof.** It enters as one more candidate and still has to pass `verifyCandidateContainsSection()`. The builder proposes; the gate disposes. Nothing here can admit a source the normal gates would have refused.

Repair of what was already stored is [repoint_to_official.php](../../utilities/repoint_to_official.php), dry-run by default. Two of its choices are deliberate:

The mirror is **kept as an alternate**, not discarded. Colorado is why — the state publishes whole titles as PDF, so its official link is authoritative but far worse to read than a mirror's section page, and a director clicking through deserves both. And the utility **rebaselines what it moves**, because changing where a passage is read from makes the stored proof differ, which change detection would otherwise report as an amendment nobody made (section 12.10). Repointing without rebaselining manufactures a review queue out of its own repair.

One finding from the first run is worth recording, because it shows the cost of a mirror is not only provenance. Colorado's § 38-33.3-308 baseline was not the statute: it was a Q&A commentary *about* the statute ("CCIOA mandates that...", "Question 18: Does a member have the right..."). Meeting-notice guidance for Colorado had been resting on a third party's paraphrase. Repointing replaced it with the codified section.

**The need for a new pattern used to be invisible.** `repoint_to_official.php` printed a "no official pattern" count and nothing accumulated it, so a state could collect mirror-backed sources indefinitely with nothing ever saying so. [infer_official_url_pattern.php](../../utilities/infer_official_url_pattern.php) is the watcher: it reports any jurisdiction holding mirror-only sources with no builder entry, which is free and deterministic to compute from data already on disk.

It then answers the question rather than only asking it. **The pattern rarely needs researching** — a state normally gathers official links before it picks up a stray mirror, so the answer is already in its own `rules.json`. The learner reads those citation/URL pairs and recovers the template, and it recovers all three hand-written builders exactly:

| jurisdiction | learned template | support |
|---|---|---|
| us/ca | `...?lawCode=[code]&sectionNum=[section].` | 18 |
| us/co | `...crs2024-title-[head_padded].pdf` | 7 |
| us/nv | `...NRS-[chapter].html#NRS[chapter]Sec[tail_squashed]` | 12 |

Three details in `sourceCitationUrlTokens()` carry that result and should not be simplified away. `[code]` exists because California keys the code into the query — without it a Corporations Code cite would be rebuilt as `CIV` and resolve to a real but **wrong** section. `[head_padded]` exists because Colorado files title 7 as `07`, and a learner that treated "38" and "07" as different shapes would report no consistent pattern and send someone to research one that was already on file. And values shorter than two characters are never substituted, because rewriting every stray `7` in a path corrupts the template silently.

`[title]` (`sourceCitationTitle()`) exists because Maine files each title in its own folder (`statutes/13-B/title13-Bsec602.html`, `statutes/33/title33sec1603-102.html`). Before it existed, the pattern learned from Title 33 links carried "33" as fixed text and built every Title 13-B link to the Title 33 section of the same number. That page shows the same section number, so the code's containment check passed it, including in the pattern's own proof; the AI excerpt reader caught it (2026-10-13). Only a title the citation names outright counts ("Tit. 13-B", "13-B M.R.S.", "25 Del. C.", "68 Pa.C.S."). `sourceLearnedTemplateFitsTitle()` refuses to build from a learned pattern whose fixed path holds a number but not the citation's title, unless the title heads the section number (Ala. Code § 10A-3-2.06). The pattern's proof now takes its made-up section from whichever held-out test has a number shape to imitate, not only the first: Maine's first test, "§ 605", has none, which had made a correct pattern unprovable.

A learned pattern is proved before it is kept: one pair is **held out** of the inference, the template rebuilds that citation's URL, and the page must display that section. Validating against an input would be a learner grading its own homework. Nevada shows why the majority vote matters too — 12 stored links carry the section anchor and 9 point at the bare chapter page, and the deep link correctly wins.

Patterns learned this way are recorded in `official_url_patterns.json` with `human_confirmed: false`, and a hand-written builder always outranks one. The verification gates do the reading that a person would otherwise do: a heading, a citation list, or the wrong section cannot pass them (sections 12.11-12.12). Where a jurisdiction has fewer than three official links on file there is nothing to learn from, and the tool says so and points at `jurisdiction_recon.php` rather than inventing a pattern from two examples that agree by coincidence.

### 12.14 Act Ranges Use Hyphenated Section Numbers, And Act Identity Comes From Name Or Range

Most US codes number sections as chapter-dash-section (`47-257`, `27-31-100`, `44-3-80`). The regime range parser read only plain numbers, so it took the first two numbers joined by a dash: Connecticut's `Conn. Gen. Stat. §§ 47-200 to 47-295` became the range 47 to 200, and South Carolina's `27-31-10 through 27-31-550` became 27 to 31. Neither state's citations could then match its own act, and every source reported "this citation does not fall under any act recorded for this state." Connecticut showed 51 items needing a look immediately after a clean search; after the fix it showed none.

`regimeParseCitationRange()` now recognises a hyphenated section on either side of `to`, `through`, `thru`, or a spaced dash, and returns it as two strings. `regimeSectionInRange()` compares such a range within one chapter stem: `regimeSectionParts()` splits `27-31-100` into stem `27-31` and number 100, and a section in a different stem never matches. Three properties are pinned by `docs_factory/tests/regime_range_test.php`:

* **A text containing hyphenated sections never falls back to the numeric parser.** `§ 47-200 et seq.` returns no range at all rather than the range 47 to 200.
* **A letter suffix sorts after its base.** `47-261e` falls inside 47-200 to 47-295.
* **Flat and dotted ranges are unchanged.** California's 4000 to 6150, Michigan's 559.101 to 559.276 and Oregon's 62.800 to 62.815 still parse as plain numbers.

The second fault was in the bootstrap. It grouped probe answers into acts by comparing act names verbatim, so "Common Interest Ownership Act" and "Common Interest Ownership Act (Connecticut General Statutes Chapter 828)" became two regimes for one act, and the state was recorded as having two acts. It now treats two answers as the same act when `regimeActNameKey()` agrees — parentheticals, a leading place name and a leading "the" removed — or when `regimeRangesOverlap()` finds the two ranges share any section.

**Never infer that two regimes are one act because their match rules coincide.** Georgia's Condominium Act (44-3-70 to 117) and Property Owners' Association Act (44-3-220 to 235) are different acts that were both recorded with the prefix `44-3`. Merging regimes by identical match rule silently filed every condominium section under the property-owners act, which is worse than the ambiguity it removed. Overlapping ranges are the evidence of one act; a shared chapter prefix is not.

### 12.15 A Separate Search Per Act Needs Search Instructions For Every Act

A confirmed jurisdiction declaring several acts is searched once per act, and each pass sends that act's `qualifier` to the model so the search is aimed at it. A regime with an empty qualifier cannot be searched on its own: its pass repeats the ordinary search word for word, costs a second search, and records the answer against whichever act happened to be looping. The bootstrap writes an empty qualifier, and a confirmation step can mark an entry verified, so this state was reachable for any new multi-act jurisdiction.

`regimeSearchPasses()` now returns one pass per act only when the entry is verified, declares at least two acts, and every act has a qualifier; otherwise it returns a single ordinary pass. Every caller goes through `discoveryRegimePasses()`: the interactive search, the batch queue, and the repair count. When the guard was added it changed nothing in the estate: Oregon (3 acts) and Utah (2) have qualifiers and keep their passes, and every other multi-act state was unconfirmed and already searched once.

The integrity report follows the same rule. In a confirmed state whose acts cannot be searched one at a time, `act_not_recorded` goes to the deferred group instead of offering "Repair using AI", because the repair could only repeat the search that left the act unrecorded.

### 12.16 Checks That Run Themselves

Two checks that used to need a separate operator step now run as part of the operation they serve. Both follow the principle that an operator should not be asked to perform a step the app can perform.

**After a source search.** When "New Search for Official Sources" finishes, the admin page runs the same `sourceIntegrityCheck` action as the 'Check Source Health' button, once per searched jurisdiction, and reports in the closing message either that nothing needs a look or how many items do. The action includes the automatic settle step (`sourceIntegritySettleExhaustedSources()`) and refreshes the Review table's Health pill, so the result is identical to pressing the button. The command-line discovery worker does not run it; after a batch sweep, run the check from the page or through `source_integrity.php`.

**Before "Only missing or out of date" generation.** With that option, `runSourceValidityCheck` screens every active source once (`screenSourceLink()` and `applySourceLinkVerdict()`, saved to `rules.json`) before any topic is judged, then `buildPlaceholderCheckRecords()` skips a topic unless it is missing or stale:

* **Missing** — the topic resolves to a parent tier's file although this jurisdiction has a source of its own for it.
* **Stale** — a source linked to the topic carries a `topic_discovery[topic].verification.change` record, which is written only when a re-screen finds the cited section's wording differs from the accepted baseline.

Skipped topics come back with reason code `not_missing_or_stale`. The Readiness column's amber "stale" count uses a different signal and must not be reused here: it compares the later of a topic's file date and its last accepted review with the newest `last_verified` stamp of **any** source in the jurisdiction, so re-verifying one unrelated source marks every older topic stale. That is acceptable as a year-end review cue, which is why amber appears only when the review is overdue, but as a regeneration trigger it would redraft most of a jurisdiction for no change in law. Screening makes no AI calls, so the upfront pass costs page fetches only, one per distinct source.

**What a generate request reports.** `runSourceValidityCheck` returns `generated_count`, the topics that have a synthesis record not in the run before the request (`countNewlyDraftedTopics()`); a replayed run returns 0. The page's dialog and the batch log use it, and use `distinct_topic_count` (every topic the run holds, including activated and kept drafts) only to say how many existing drafts there are. Reporting the total as "ready for review" told an operator that drafts were generated when a replay or an 'only missing or out of date' run had kept them all. Pinned by `check_run_completed_count_test.php`.

**A saved run is not replayed over a missing topic.** A non-forced generation replays the saved run, with no AI call, when it is complete, its sources are unchanged and the topic text still matches its records. A relevance check restamps the run's source fingerprint, so a source admitted after the drafts were made (a search, or a whole-document read) leaves the fingerprint matching and the replay hides the new subject: nothing is drafted, the closing message still says "N drafts ready", and the Next step 'Generate Adaptive Topics' never clears. With 'Only missing or out of date', `checkRunUndraftedTopics()` therefore also looks for subjects that have an active source, no text of their own, general guidance to draft from and no synthesis record in the run, and refuses the replay when it finds any. Without that option a replay is unchanged, since a full redraft of every topic is what skipping the replay would cost. Pinned by `check_run_undrafted_topics_test.php`. Since 2026-10-14 a replay under that option is also refused whenever the drafting decision itself has a topic to draft in scope (`synthesisDraftPlan()`, the same rule the Review table counts). An out-of-date text still matches its own record, so the checks above replayed it: Mississippi's four texts, then counted out of date, showed "Generate Adaptive Topics (4 stale)", and a click answered "Nothing new was generated". The Next-step button also ticks the Topics tab's "Only missing or out of date" option, since that is what it runs.

### 12.17 Tables Of Contents: Detected, Skipped, And Used Only To Find Other Pages

A chapter page usually opens with a list of every section title. Because that list names the cited section, it satisfied the containment test even where the page's statute text was never read. hopb.co's Arkansas Horizontal Property Act page is the known case: it "verified" § 18-13-101 on its contents list alone.

`excerptLooksLikeContentsListing()` yields a distinct `contents_listing` verdict. Measured over all 128 stored passages on 2026-09-23, that listing carried 19 section headings at 14.4 per 100 words, while no sound passage carried more than 5 headings or 0.9 per 100 words. The rule requires at least 8 headings **and** 5.0 per 100 words: density alone would condemn a one-sentence statute, since a 9-word section with one heading scores 11.1. Like `heading_only` and `citation_list`, the verdict is not condemning; the page may well hold the law further down.

Two further behaviours follow from the same page:

* **Extraction skips the navigator.** On that page the navigator is a large block of plain text, not a list of links, and for a short provision it is longer than the section itself, so the longest-match rule chose it. `extractSectionExcerptsByDom()` now passes over any container that looks like a contents listing, which lets the one-sentence § 18-13-101 anchor on its real text.
* **A contents page is a locator, never evidence.** When a candidate is rejected as a table of contents, `sourceDiscoveryTocSectionLinks()` reads the page's same-host links whose text or address names the cited section and adds them to the candidate queue, where each must pass the normal containment test. The contents page itself is never admitted. Many publishers put every section on one page, as hopb.co does, and yield no links; the method helps only where sections have pages of their own.

### 12.18 Reading Official Hosts That Behave Unusually

Four host behaviours each made a sound official source look unreachable. Each was fixed without loosening verification.

* **Missing certificate chain.** `www.legislature.mi.gov` sends only its leaf certificate. Browsers complete the chain by fetching the intermediate named in the certificate's Authority Information Access field; PHP's curl and OpenSSL do not, so Michigan read as unreachable and discovery settled for commercial republishers. `repairTlsChainForUrl()` fetches that intermediate, has OpenSSL verify it against the real root store, and caches it per host only if it chains to a trusted root. Nothing from the unverified connection used to learn the address is treated as content. Michigan went from 2 sources to 23, 21 of them official, while expired and self-signed certificates are still refused. A certificate that cannot be repaired gets its own permanent `tls_untrusted` verdict rather than a transient "unreachable".
* **Session tokens in addresses.** An ASP.NET cookieless token such as `/(S(...))/`, or a `jsessionid` or `PHPSESSID` parameter, works today and expires later. The right response is to strip the token, not to reject the host: `sourceUrlStripSessionToken()` removes it. Discovery tries only the clean address and moves to the next candidate if that fails; screening switches a stored source to the clean address when the clean address still displays the cited section. Rejecting ASP.NET hosts would have discarded all of Michigan's official sources. `sid` is deliberately left alone because some code sites use it for a section id.
* **Hosts that never answer HEAD.** `www.oregonlegislature.gov` holds a HEAD request for the full timeout while serving GET normally, and it hosts about 50 stored sources. `sourceDiscoveryCheckUrl()` retries a silent HEAD with a ranged GET of the first kilobyte and treats 206 as success.
* **Capitalised section headings.** South Carolina prints `SECTION 27-30-110.`, and a case-sensitive section prefix left every section on scstatehouse.gov unanchored, so the state looked walled when it was not. `citedSectionHeadingRegex()`, which finds where a section **starts**, is case-insensitive for that prefix. `looksLikeDifferentSectionHeading()`, which decides where an excerpt **ends**, stays case-sensitive: loosening both truncated three Alaska sources to nothing and moved the estate from 244 sound sources to 241. The asymmetry is deliberate and tested.

The method matters as much as the fixes. Each change was measured as a before-and-after screen of every stored source, not only on the state that prompted it; the South Carolina fix alone would have shipped a net regression.

### 12.19 Walled States Get One Publisher Probe, Ever

Some states publish their code where no fetch can read the statute: a portal shell, text rendered in the browser, or a host that refuses automated requests. For these, discovery tries a single "publisher probe" (`sourceDiscoveryProbePublisherGate()`): one paid search restricted to code publishers, then up to `max_candidates_per_topic` free page tests of what it returns, skipping official hosts because an official host proving out would mean the wall was never the problem.

The outcome is recorded in `rules.json` under `source_discovery.publisher_probe` either way, by `sourceDiscoveryRecordPublisherProbe()`. A success also writes the gate the state needs (`authority_preference: secondary_only`, `search_domains`, `learned: true`), which is the diagnosis that previously had to be made by hand for Colorado and Texas. A failure is recorded as settled, and `sourceDiscoveryPublisherProbeAllowed()` never offers it again, so no later run pays twice for the same answer. Georgia and Arkansas are recorded failures.

Request pacing was examined at the same time and is not a bottleneck. At `host_pacing_secs` 0.4, pacing accounted for 0 to 14 percent of screening time, because a fetch averages about 0.8 seconds and the pacing window has usually elapsed by the time the next request is ready. The whole estate screens in two to three minutes. Cross-host parallel fetching was considered and declined: it would save about two minutes, would break the per-source progress, Pause and Stop that screening provides, and would require rebuilding `throttleHostRequest()`'s one-request-per-host guarantee.

### 12.20 A Citation Can Name A Section That Does Not Exist

Containment passes when **any** cited section is on the page (11.6), so a citation can be admitted while also naming a section the code does not contain. North Carolina's planned-community sources cited § 47F-4-109 and § 47F-3-107.2; chapter 47F has no Article 4, and its index goes from 107.1 straight to 108. Both appear to be condominium-act numbers (§ 47C-4-109 is real) carried across to the parallel act.

Removing a section from a citation edits the law a source states, so it requires two independent signals, because a missing page alone is also what an outage, a site redesign, or a renumbering looks like:

1. **The pattern is proven.** The section's own page, built by the jurisdiction's URL builder, returned HTTP 404 while another page on the same host screened `ok`.
2. **The official index agrees.** `sourceCitedSectionExistence()` reads the chapter index from `sourceOfficialChapterIndexBuilders()`, and the index omits the section or marks it repealed or reserved. An index yielding fewer than five sections is not trusted and reports `unknown`, which never counts as absence.

`sourceCorrectNonexistentCitedSections()` runs inside `applySourceLinkVerdict()`, so every screening path applies it. It removes only a **secondary** section, records the original citation in `citation_corrections` with the reason, and writes a `sourceCitationCorrected` audit entry. The section a citation rests on is never removed; it is recorded in `nonexistent_sections` and reported as `cited_section_not_in_code`, a citation-level code offered for repair and rejected if no replacement verifies.

The same check runs at admission in `discoverSourceForTopic()`: a nonexistent secondary section is dropped before the source is saved, and a candidate whose primary section does not exist is refused.

Where a jurisdiction has no index builder, the check reads the page its hand-written URL builder produces, when that page is the whole chapter (`sourceOfficialUrlIsChapterWide()`): Nevada's chapter HTML lists 274 sections of chapter 116 and Colorado's title PDF 1,268 of title 38. Reading such a page completely stands in for the 404, since the page is the same for every section. Two rules keep it safe:

* **"Repealed" is ignored on full text.** Statute prose mentions repeal in ordinary sentences, so only a real index may mark a section repealed.
* **A learned pattern is read as an index only once proven.** A learned template can name a page narrower than the chapter. Connecticut's, resting on one link of 22, hard-coded chapter 828 of title 47, which would have made every other 47-series section absent. Section 12.21 sets out the proof a learned or AI-proposed pattern must pass first, and the range guard that applies to it afterwards.

Texas's chapter page is served empty and its text arrives through a separate fetcher, so it yields no sections and reports `unknown`. Hand-written indexes and builders protect North Carolina, Nevada and Colorado; proven patterns add Florida (chapter index) and Oregon (whole-chapter page, on the chapter it was proven on). Elsewhere existence is `unknown` and nothing is removed.

### 12.21 Official Link Patterns Are Learned, Then Proven, Before Anything Relies On Them

A link pattern does two jobs. Discovery uses it to try the official page first, where a wrong pattern only wastes a fetch. Existence checks (12.20) use it to decide that a cited section is not in the code, where a wrong pattern would edit a citation. The second job is why the proof is strict. The earlier single held-out test passed Oregon's `ors0[chapter]`, correct for chapter 94 and wrong for chapter 100, and Connecticut's one-link pattern. (Placeholders are written in square brackets here; in the patterns themselves they are braces.)

Everything lives in [url_pattern_learning.php](../../utilities/url_pattern_learning.php). `urlPatternEnsure()` runs automatically at the end of every source search for each searched state, and [infer_official_url_pattern.php](../../utilities/infer_official_url_pattern.php) runs the same function from the command line. A state with a hand-written builder is skipped.

**Proposal.** The free learner comes first. It learns separately for each official host, because Florida's links split evenly between `leg.state.fl.us`, whose paths carry a hundreds folder, and `flsenate.gov`, which does not. Among the shapes it sees, it keeps the one that rebuilds the most stored links exactly, not the most common one, and `[chapter_padded3]` exists for Oregon's zero-padded chapters. Only if the learner cannot produce a pattern usable for existence checks is one AI call made. When the learner's pattern already passed, the AI is given that pattern and only the examples it rebuilds, and asked for the chapter index alone, since Florida's mixed edition years otherwise made a proven pattern look inconsistent.

**Proof** (`urlPatternProve()`, page fetches only):

1. The pattern must build a page displaying the section for unseen citations, one held out from every chapter the state's links span.
2. A made-up section in a real chapter must not display, which catches sites that echo any address.
3. A whole-chapter page must list the tested sections and not the made-up one.
4. A proposed chapter index must do the same.

**Use.** `sourcePatternExistenceMode()` trusts only a passed proof, and only for chapters it was proven on unless it held across two or more. On a learned page or index, a section outside the span of listed sections is `unknown`, never `absent` (`sourceSectionWithinListedRange()`), and "repealed" is ignored because such a page may be full statute text. Only a hand-written index may mark a section repealed.

**Recording.** Each attempt is saved in `official_url_patterns.json` with its proof and the number of official links it saw, and is repeated only when that number grows. A free-only attempt that fell short is still retried once with AI allowed. `--force` repeats an attempt after the learning itself changes; that is a developer step, not an operator one.

First results, 2026-09-24: Florida gained a proven index (`/Chapter[chapter]/All`) after the AI found it; Oregon, Alabama and Alaska gained proven patterns; the proof rejected Michigan's existing learned pattern, which failed on § 559.512. Virginia, Washington, Arizona, Connecticut and Utah produced no pattern that passed. A read-only pass over all 164 cited sections in Florida and Oregon found none missing from the code.

### 12.22 A Declared Act Missing Evidence Gets Its Own Search

The bootstrap asks about association types, so it never looks for an act declared for another reason. North Carolina's Unit Ownership Act, the older condominium act, had no evidence for exactly that reason, which blocked confirmation of the whole state and left the operator with no next step. On 2026-09-24, thirteen states had declared acts no search had ever looked at.

[regime_evidence_search.php](../../utilities/regime_evidence_search.php) closes that gap from the operator's own "Confirm this state's governing acts" button, which now runs, in order:

1. **The free re-check** of evidence already on file.
2. **For each act owing evidence** (`regimeEvidenceSearchOwed()`: no record with both a page and a quote, or a record whose page the last confirmation could not read, and no attempt by the current method):
   * **Free scan first.** `regimeEvidenceScanOpeningSections()` builds the act's opening sections with the state's official link pattern, reads them with our own fetcher, and asks a small AI call, with no web search, for the scope sentence. Alaska's Horizontal Property Regimes Act (AS 34.07.010) was found this way after two web searches had failed, because Alaska's statute viewer cannot be read by a web search but can by our fetcher.
   * **Then one web search** for the act by its recorded name and citation, restricted to official sources. If it names the right section but cannot quote it, the section is read with our fetcher and the sentence chosen from the real text; that recovered Alaska's UCIOA scope passage (AS 34.08.010).
   * **Then, only if no official page proved it, one search of code publishers** (same preference as source discovery, governed by `publisher_fallback_enabled`). Colorado's CCIOA could not be read on the legislature's site. The record carries `authority_tier` so a secondary page stays visible.
3. **The general bootstrap,** only if the acts are still unconfirmed and it has not already run for the state.

The AI proposes; code disposes. `regimeEvidenceVerify()` keeps a record only when the cited section belongs to that act (`matchDeclaredRegimes()`) and the quote is on the page (`checkRegimeEvidence()`). A verified record replaces any record lacking a page or quote, since those prove nothing and would keep the act unconfirmed. A record whose page cannot be read (us/ga's condominium proof sat on a publisher that refuses automated reads) is moved to `superseded_evidence` when a readable one is found, rather than deleted.

Every attempt is stored on the act as `evidence_search`, found or not, with `REGIME_EVIDENCE_SEARCH_VERSION`. An attempt by the current method is never repeated, with one exception: an attempt that learned nothing, because the page did not answer or the AI's reply could not be read, is marked `transient` and gets one more try. Raising the version when the method improves makes unsettled acts searchable again with no one re-running anything. The integrity report does not treat a state's acts as exhausted while any act still owes a search, and the panel names that act and offers the search.

Self-reported confidence gates only a claim whose proof does not verify. us/sc's Homeowners Association Act was quoted word-for-word from the official page at a stated 0.40 and was held for a person on that number alone.

A web search costs roughly 60,000 to 70,000 input tokens per act, because search results are large; the free scan costs a few thousand. The per-act record keeps each to one attempt.

### 12.23 A Citation Bundling Several Acts Is Split, and Each Section Must Earn Its Subjects

In a state with parallel acts, a search asked for "the" statute has nowhere to put the alternatives, so it bundles them. On 2026-09-25, 114 of 319 sources cited more than one act. Texas stored § 82.109 (condominium quorum), Bus. Orgs. Code § 22.153, and three chapter 209 sections as one election/quorum source linked only to chapter 82. Screening passed because § 82.109 was on that page; nothing else was ever checked. § 22.153 turned out to be the annual meeting section, and the chapter 209 sections cover notice and ballots.

[source_split.php](../../utilities/source_split.php) replaces such a record:

1. **Pieces.** `sourceSplitPieces()` groups the cited sections by act (declared act, overlay, or else chapter), each under the code it was cited with. Chapter references such as "ch. 209" are not sections. The sections are the ones screening reads (`citationVerificationTokens()`), and each new record's citation must read back as exactly its section, under the same chapter and act (`sourceSplitCitationKeepsSection()`). The code writes "designation § section" where that reads back (Texas, Michigan, New Hampshire); otherwise the AI rewrites the citation per section in its own style, once per citation (`aiCitationSectionCitations()`, cached with the citation's other readings, asked only in a real split), and its answer is held to the same test. A section neither can write is never written: the source is left whole, retried if the AI did not answer, and settled (`split_checked.outcome = citation_unwritable`) if it did. Until 2026-10-14 the citation was rebuilt from the raw parser, which wrote New Hampshire's "356-B:40-c" as "§ 356" and Illinois's "765 ILCS 160/1-35" as "§ 765"; the one such record still in use (us/nh #3, filed under five subjects) is now set aside by the rule for disputed sources below.
2. **Each section on its own page.** The state's official link for that section is tried first, then the original's links. A section no page displays is not carried over.
3. **Each section against each subject.** One small AI call per section and subject (`verifyFetchedContentMatchesTopic()`), judged per section because that check reads only the opening of its text. A subject goes only to the sections whose own text addresses it. An inconclusive check keeps the section; a clear "no" drops it.
4. **No forcing.** A subject no section addresses is not carried over. General guidance is used there until a better source is found, which is more honest than a citation with no bearing on the subject.
5. **Repair-forward.** New records are written first, then the original is marked Rejected with `admission_rejected_by = auto_split` and a reason listing what was kept and dropped. It stays on file and can be restored. If no section could be read at all, the original is left untouched.

Every attempt is recorded on the original as `split_checked` with `SOURCE_SPLIT_VERSION`, so none is paid for twice. A new source that bundles acts is split as soon as a search admits it, in `discoverSourceForTopic()`. Stored bundles are split automatically by 'Check Source Health': after its three checks, `_srcRunAutomaticFixes()` confirms the governing acts (`confirmJurisdictionActs` with `auto=1`, which runs the targeted evidence search once per act and the general bootstrap only if it has never run for the state) and then splits every candidate, one source per request (`sourceSplitBundled`). Its summary sits at the top of the report. Split originals are listed apart from rejections, since they were replaced, not found wanting. The relevance check reads up to 4,000 characters of each section during a split, not the 1,200 used at admission, because a long section's operative text often comes after its opening.

The Texas link builder now also builds Business Organizations Code pages (`BO.22.htm`), read and confirmed on 2026-09-25.

**The same check for any source filed under several subjects.** A single-act source can be padded as badly as a bundle: us/tx § 209.00505, the architectural review section, was filed under 18 subjects by a bulk import, assessments and entity type among them. `sourceSplitNeedsCheck()` therefore also selects any source filed under two or more subjects that nothing has checked. If its own text addresses every subject, it is left alone and marked `all_subjects_confirmed`; otherwise it is narrowed exactly like a bundle (§ 209.00505 kept 2 of its 18). Records a split or narrowing creates are marked `created_by_split`, since each was just checked subject by subject; one that merged into an older record with other subjects is checked itself.

**Pieces never merge back into their original.** Duplicates are identified by page plus primary section, so the piece "§ 82.109" matched its own bundled original and merged into it just before that original was retired, which cost Texas its quorum source in the first run. `addAdmittedDiscoveredSource()` now takes the index of a record that may never be merged into, and the split passes the original's. Every kept section is its own record.

**Replaced originals are deleted after 30 days.** A rejected record normally earns its keep: it stops a search re-admitting a citation someone refused, and it can be restored. A split original does neither usefully once the split has proven out, since a returning bundle is simply split again on arrival. `sourceSplitPurgeReplacedOriginals()` runs inside every saved-sources check and deletes one only when all hold: rejected by the split (`auto_split`) and never restored; rejected more than `SOURCE_SPLIT_PURGE_AFTER_DAYS` (30) days ago; its split recorded in the audit log, which keeps what it was and what replaced it; and every piece it produced still active, so the original remains as a fallback if a piece is later set aside. Rejections by a person, by a repair, or for an unreadable page are never deleted. Check-run records point at sources by position, so the same step renumbers them and drops evidence about the deleted sources. The report notes each clean-up.

**Topic text follows its sources.** Two gaps would have let old sources survive a split in the generated text. First, generation was given every source, rejected ones included, so Texas election/quorum would have been drafted from both rejected bundles alongside § 82.109. `normalizeSourcesForCheck()` now marks rejected sources (keeping their positions, which several callers rely on), and `filterSourcesConsultedForTopic()` and the evidence loop exclude them. Second, "Only missing or out of date" counted a topic as out of date only when a cited statute's wording changed. When accepted text is applied, or found already on disk, `recordTopicSourceBases()` now stores a fingerprint of the sources it was generated from (`topicSourceBasisSignature()`, in `rules.json` under `topic_basis`); the option also treats a topic as out of date when that fingerprint differs from its current sources or was never recorded. Topics accepted before this existed therefore regenerate once, which is right after a split.

*Narrowed on 2026-10-14: out of date now means the law changed, or the text cites something that isn't law.* The fingerprint rule above redrafted a topic whenever a section was added to or dropped from its sources, or none had been recorded. On 2026-10-14 that would have redrafted about 220 topics in 26 states with no evidence that one was wrong. It included all 35 of California's (never recorded), and New Hampshire's 18 (text changes recorded on a source already set aside). Meanwhile the Review table, which used a different rule, showed them as up to date: a "Generate Adaptive Topics (1 not started)" click in Connecticut would have drafted 3. One rule now decides both (`topicTextStaleReason()`, used by `synthesisTopicSkip()` and `jurisdictionReadinessSummary()`). A topic's own text is redrafted when the cited text of a source still in use for it changed (`law_changed`), or when the text cites a section the official code was shown not to contain (`nonexistent_sections`) that no source in use cites (`cites_non_law`). A section added, merged, split or moved, or a text accepted before its sources were recorded, is not a reason, because the law the text states is the same. Nor is a section whose only source was set aside for linking a bill. A first version of this rule counted those as "not law", but a bill usually amends sections already in force: Mississippi's HB 1554 amends §§ 79-11-267, -283 and -287, all current law. Four Mississippi texts citing them correctly were redrafted, and the redrafts cited them again and stayed "out of date". The fingerprint is still recorded, but nothing decides by it. Under the final rule, the only topic owed was Connecticut's missing one. A related replay fault is fixed in `checkRunUndraftedTopics()`: a draft that was accepted and written to file no longer counts as drafted once that file is gone. Connecticut's architectural-approval text was retired on 2026-10-13 when its only source turned out to be a bill. A new source was admitted, and the saved run kept being replayed while 'Next step' asked for the topic to be drafted.

**A subject that loses its last source falls back to general guidance.** A jurisdiction's own topic file shadows every parent tier, and generation used to draft any subject with a local file even when no local source remained, handing the AI every source in the state; four Oregon subjects were drafted that way after the split. Now a subject with no source of its own is never drafted outside the fallback (`/default`) jurisdictions. `retireUnsupportedTopicFiles()` takes a local text out of use when its subject has lost its last source — a rejected source covered it and no active one does — moving the file to `cache/retired_topics/` (outside every folder scanned for topics) so the resolver falls through to `us/default` or `global/default`, and only when that general guidance exists. It runs in every saved-sources check and after every source save, and applying a draft for such a subject is refused. A subject that never had a source is left alone: its text was written as best practice, not from sources that later failed (retiring those too would have taken out 29 more texts, Alabama's newly accepted candidate_eligibility among them).

**A fault found while building this.** `makeConfiguredAiClient('')` treated the empty string as a model name, so every "Repair using AI" run since the feature was added failed instantly: 49 runs, none successful. The repair then treated "no search ran" as "searched and found nothing" and rejected nine sources in California, Michigan and Alaska. The factory now treats an empty override as "use the configured model"; the repair rejects nothing unless a search actually ran, and tags its rejections `auto_repair`. The five still rejected were restored, each noting why.

### 12.24 When A Subject May Be Searched Again

Every source search records an answer per subject in `rules.json` under `topic_status`, with a `recheck_after` date. Nothing reruns on its own: until that date, the search skips the subject and the preview under "New Search for Official Sources" counts it as recently answered. The date decides only when paying to ask again becomes sensible, and that depends on what could change the answer.

| Answer | `reason_code` | Offered again | Why |
|---|---|---|---|
| The search could not run | `search_failed`, `unreadable_response`, `write_failed` | After 1 day | A temporary failure, worth retrying soon. |
| A citation was found but no page displayed it | `no_verifiable_page` | After 30 days | Depends on websites, which change often. |
| A source was accepted | `admitted` | After 30 days | Only while a verified source still covers the subject; once it is split away or rejected, the subject is open again at once. |
| No law governs this subject here | `no_authority_found`, `topic_not_governed` | Next law-change date | Only an amendment can change it. |
| A source was found, but none of its sections addresses the subject | `no_relevant_section` | Next law-change date | Recorded by a split or narrowing; the same search would return the same sections. |

The law-change dates are set in `docs_factory/config.php` as `law_change_recheck_dates` in `$source_discovery_policy`, default January 1 and July 1 (environment override `SOURCE_DISCOVERY_LAW_CHANGE_RECHECK_DATES`, comma-separated month-day values). Most states' new laws take effect on one of those two dates, so a subject settled in September becomes searchable again on January 1, the first day an amendment could be in force. Texas usually uses September 1, so a Texas change waits until January 1; adding April 1 and October 1 would catch it sooner but would also make every settled subject payable twice as often. `nextLawChangeRecheck()` computes the date.

A settled answer covers only the acts already searched (`acts_searched`). An act never searched for a subject is a new place to look, so that pass is still offered whatever the date says. Answers recorded before this rule existed were re-dated on 2026-09-26: 82 of them moved from about September 2027 to January 1, 2027. Removing a source reopens the subjects it alone covered, whatever their date says; see section 12.33.

**Searching an act a subject has no source from.** A normal search skips a subject once any verified source covers it, whichever act it comes from, while the integrity report lists acts that cover no subject ("none from Virginia Real Estate Cooperative Act") and advised searching them, which the search could not do. The opt-in `fill_missing_acts` option ("Also search each act with no source yet") runs the pass for an act only where no source still in use covers the subject under that act (`sourceDiscoveryTopicHasActSource()`: the source's recorded act, or its citation matching the act) and no settled answer exists for it. The preview and the search apply the same test; the preview reports what the option would add. For Virginia on 2026-09-26 that was 36 searches: 21 Cooperative Act, 13 Condominium Act, 2 Property Owners' Association Act.

### 12.25 Several States At Once: Session Locking, Per-Run Storage, And The Per-Jurisdiction Write Lock

Working several states at the same time, from separate tabs or through the batch runner, exposed three independent serialization or collision problems. Each has its own fix, and the fixes do not substitute for one another.

**PHP's session file lock serialized every request from one browser.** `legal_maint.php` calls `session_start()` at the top, and PHP's default handler holds an exclusive lock on the session file for the whole request. Every action a browser sent, from any tab, therefore queued behind the slowest one in flight, so generating topics for one state stalled another state's health check. The request router now calls `session_write_close()` before its `switch ($action)` for every action except `listJurisdictions`, the only one that persists session data (`ownJurisdiction()` writes `own_jurisdiction`). `$_SESSION` stays readable for the rest of the request, so `requireLegalMaint()` and the other auth checks are unaffected. A new action that must write `$_SESSION` has to be added to that exception, or its writes will be silently discarded. The `flock` calls elsewhere are not a comparable problem: `AiCallCalibrator::recordSample()` does take one lock shared by every jurisdiction, but holds it only for a read-modify-write of a small file, never across an AI call, and `discovery_batch.php`'s `run.lock` is per run directory.

**The batch runner's resume and last-run records were one fixed `localStorage` key each**, shared by every tab on the origin. Two tabs running the batch on different states overwrote each other's saved progress, and "Resume" could restart a stale, unrelated batch. `lp_estate_health_run` and `lp_estate_health_last_run` are now registries: one JSON object per key, keyed by `_estateHealthRunKey(jurisdictions, layer)`, a small order-independent hash of the sorted jurisdiction list plus the layer. Resume, Dismiss and the "Checked N jurisdiction(s)" line look up the entry matching the **current tab's selection** rather than "whatever was saved last". Do not embed the jurisdiction array in an `onclick="..."` attribute with `JSON.stringify()`: its double quotes end the attribute early. `_dismissEstateHealthProgress()` re-reads the selection instead for exactly that reason.

**Two tabs on the same state still race on `rules.json` and the check-run file.** Neither fix above prevents that: the session lock is released early on purpose, and the storage registries only keep saved progress from colliding. `acquireJurisdictionRunLock($jKey, $layer)` and `requireJurisdictionRunLock($jKeys, $layer)` in `legal_maint.php` close it.

* The lock is a file under `cache/locks/<jurisdiction>__<layer>.lock`, created with `fopen(..., 'x')`. Creation is atomic, so two requests arriving in the same instant cannot both succeed, and there is no check-then-write window.
* It is **advisory, per jurisdiction and layer, and held for one request**. The system layer and an author layer for the same state do not block each other.
* A refused request exits with HTTP 409, `code: jurisdiction_locked`, before any file is touched, and its message names the holder's start time. `call()` in `admin_legal_packages.php` already throws `Error(data.error)` on any non-2xx response, so the message reaches every existing error path with no client change.
* Release runs from `register_shutdown_function`, so every exit path frees it: `jsonExit()`, a thrown exception, a fatal error. There is no release call to forget at each return.
* A lock older than 6300 seconds (105 minutes) is treated as abandoned and reclaimed, so a killed PHP process cannot wedge a state permanently. The figure must stay above the longest legitimate single request: `_runSynthesisPass()` aborts a synthesis request at an absolute 90 minutes (`absoluteTimeoutMs`), so anything shorter would let a second tab reclaim the lock of a run that is still working. If that client cap is ever raised, raise `JURISDICTION_RUN_LOCK_STALE_SECS` with it. A stuck lock therefore clears itself within 105 minutes at worst.
* `*.lock` is already excluded by `.gitignore` and `deploy-exclude.txt`, so the lock directory needs no new rule.

Every action that writes a state's files takes the lock immediately after authentication and parameter validation: `sourceIntegrityCheck`, `checkSourceLinks`, `runSourceValidityCheck` (relevance checks **and** topic synthesis), `confirmJurisdictionActs` (system layer), `sourceIntegrityFixContentsLinks`, `sourceIntegrityRepair`, `sourceSplitBundled`, `sourceReadDocument`, `upgradeToOfficial`, `sourceReviewTextChanges`, `applyAcceptedDecisions` (not for a dry-run preview), and `runAiSourceDiscovery`. The last is the only one that accepts several jurisdictions in one request, and it locks every validated key before any work starts, so a conflict is reported up front rather than after a paid search has begun on the first state.

**The page shows the lock before a click.** The lock file also records the action, the layer and who started it. `getRunLocks` (read-only) returns the locks still held, leaving out stale ones, with a plain label for each action (`jurisdictionRunLockLabel()`). In `admin_legal_packages.php`, `call()` marks a state busy the moment it sends one of those actions, and `_applyRunLocks()` greys every button that would start one for a busy state: inline `onclick` handlers named in `RUN_LOCK_TRIGGERS` with the state as their first argument, plus 'Generate' in the Topics tab and the three controls that act on the selected states (any busy state greys them). A greyed button keeps its click so its tooltip and a short notice can say what is running and since when; a capture-phase listener stops the click before its handler. The page asks for the locks every 5 seconds while any is held and every 30 seconds otherwise, so other tabs and admins show up too, and re-applies after any redraw. Adding a button that starts a locked action means adding its handler to `RUN_LOCK_TRIGGERS`, and adding a locked action means adding it to `RUN_LOCK_ACTIONS` and both label lists.

**What it does not cover, and why that is deliberate:**

* **It does not queue or retry.** The second request fails fast and the operator retries. Waiting inside a request would hold a PHP worker and an HTTP connection open against a lock whose holder may run for many minutes.
* **Read-only actions are not locked**: `getReviewStatus`, `getSourceReadiness`, `getTopicReadiness`, `getJurisdictionHealth`, `getCheckResults` and the like. A status refresh must work while a run is in progress; that is the point of the progress polling.
* **The lock is per request, not per batch.** A batch takes and releases it once per action per state, so between two of its own steps another tab's request can slip in. Two tabs batching the *same* state therefore interleave rather than corrupt, and the loser of a given request gets the 409 and records it as an error line in that state's batch log. Two tabs on the same state remains unsupported; the lock makes it safe, not useful.
* **Other entry points are not covered.** CLI utilities and tests that call the library functions directly never go through the router, so they do not take the lock. Do not run a CLI repair against a state a browser tab is working on.
* **It does not protect against a second admin editing the same state's topic text** through the Topics tab's own save path; that path is a different set of actions and is not locked.
* The AI account check (`_aiAccountBlocked`) is per tab. One tab noticing a refused account stops its own batch; another tab keeps running until it sees its own refusal.

Adding a new action that writes a jurisdiction's files means calling `requireJurisdictionRunLock()` right after its auth checks. It is easy to forget because nothing fails without it: two tabs simply corrupt each other, rarely, and only under overlap. Release Gate item 13 lists it for that reason.

### 12.26 Reading PDFs: poppler First, And What Better Text Exposed

Indiana's only text source was a PDF. The app read it with Ghostscript's `txtwrite`, which emits positioned word fragments, so a section such as IC 32-25.5-3-1 arrived as `Sec. 1. (a) A / and / association; / members of the / current roster of all`. Sections still anchored, because the number is found by heading, but the relevance and synthesis steps were reading scrambled sentences.

**The reader.** `extractPdfTextFromBytes()` now prefers poppler's `pdftotext` (reading order) and falls back to Ghostscript when poppler is absent. `PDFTOTEXT_BIN` overrides the path; `PDF_TEXT_READER=poppler|ghostscript` forces one reader, for measuring. The production image already carried `poppler-utils`; the dependency lists and the deployment verification commands now name it. A host without poppler still works, only slower and with scrambled order.

**Measured over all 227 PDF-hosted sources (23 states), each reader in its own process:** poppler 74 s, Ghostscript 203 s. 226 sources screen identically. The one difference, a South Carolina Attorney General opinion letter cited as § 33-31-1601, is poppler being right: the section is only mentioned in prose, and Ghostscript's fragments had matched it as if it were a heading.

**Better text exposed two latent anchoring faults.** Both cost sound Maine and Minnesota sources their `ok` on the first run (5 of 227 became `heading_only`):

* **Running page headers.** Maine's PDFs repeat the section heading at the top of every page. `extractSectionExcerptsByTextScan()` took the LAST heading match, correct for a table of contents that precedes the real section, but here the last match was the final page's header followed only by a footer: an 88-character excerpt. It now takes the last match that has a body (40 words within 600 characters) and falls back to the plain last match, so a genuinely short section still anchors.
* **Date footers.** `Generated 10.20.2025` reads as a section number to `looksLikeDifferentSectionHeading()` and ended the excerpt. A US date is now never a section heading.

Both are pinned in `section_anchor_test.php` (group E).

**Limits poppler does not remove.** Indiana's PDF is a scan with an OCR text layer, so headings carry OCR slips ("Approyal", "Repealbd", "homeowners asSociation"). Section numbers still read correctly and the AI steps tolerate the slips, but this is a weaker source than an official page; its host (`media.hd.pics`) is a third-party file host, so it is tiered secondary. Ghostscript's other `-dTextFormat` modes were tried and do not help.

**Do not treat `-` and `.` as interchangeable in section numbers.** Tested on all 14 sources that currently screen `section_missing`: it rescues none, and it would let `32-25.5-3-3` match `32-25-5-3-3`, a different section. The variation that does occur, Unicode hyphens and dashes on publisher pages, is already folded by `normalizeLegalTextWhitespace()` before matching.

**How readers are organised.** One index above `sourceContentFetchers()` in `legal_maint.php` lists every reader: format readers (HTML, PDF), section locators, host adapters, and link builders. Format readers are generic and serve every jurisdiction; only host adapters (Alabama, Alaska, Texas) are per-site, and only for sites a plain fetch cannot read. Before adding an adapter, check whether a generic reader already covers the site.

**Measuring a reader or anchoring change.** `compare_pdf_readers.php` screens every PDF-hosted source with each reader and lists verdicts that differ, then `screen_source_links.php --jurisdictions=all --dry-run` covers the rest. Fetched pages and extracted text are cached per process, so the tool runs each reader in its own process; two readers in one process silently reuse the first one's text. A caution on the live estate screen: flsenate.gov currently answers the same URL intermittently with a 376-byte stub (HTTP 200, no statute text) and takes 7 to 15 seconds otherwise, so Florida sources flip between `ok` and `section_missing` between runs and `test_governs_topic_gate.php` skips most of its cases. Neither is a regression.

### 12.27 Act Match Rules Must Match Their Own Evidence

Each act's `match` rule decides whether a citation "falls under" that act. The AI proposes the rules at bootstrap and nothing checked them. Indiana recorded `32-25-1` (Chapter 1 of a nine-chapter article) for condominiums and `25` for the homeowners act whose sections begin `32-25.5-`; every Indiana citation matched no act, and the automatic check rejected all five sources as "the wrong body of law" (2026-10-01). The trailing dash is deliberate: `32-25-` and `32-25.5-` cannot claim each other's sections, which a bare `32-25` would. `audit_act_matching.php` reports any act that cannot match its own evidence citation, and the sources rejected for that reason; `act_match_rules_test.php` pins Indiana.

A second class of fault matched an act's first article only. West Virginia `36B-1`, Rhode Island `34-36.1-1`, Missouri `448.1`, Maine `1601` and Louisiana `1121` each matched the evidence section but missed the last section their own `citation_prefix` records, so most real citations matched nothing. Vermont recorded one act (27A) twice, as condominium and planned-community acts, both with prefix `1`, which also claimed the cooperative act's 11 V.S.A. § 1584; it is now one `common_interest` act with per-article prefixes. The audit therefore also tests both ends of every act's and overlay's recorded span ("§ X to § Y"). Overlays are span-checked only, because their evidence may be the importing section in the association act (ORS 94.640).

Illinois cites as chapter, act and section: `765 ILCS 160/1-35`. The parser read 765 and 160 as sections, so the automatic split retired every Illinois source and replaced it with an unusable "§ 765" piece. `citationStripNonSectionNumbers()` now removes the chapter-and-act designation before section parsing. Numeric ranges also accept a lettered inserted section (MCL 559.184a).

**Codes whose section numbers repeat.** Maine, New York and Illinois number sections flat within each title or law, so "§ 718" can belong to any of them and the number alone cannot name the act. A match rule may therefore carry `citation_patterns`: regular expressions tested against the citation text (Maine's nonprofit act is `\b13-B\b`; Illinois' condominium act is its act number `605/`). Use one only where prefixes and ranges cannot tell acts apart.

**Adding an act by hand.** The 'Governing acts' section above a state's sources (reached from the Acts column's tick, the next step, or the report's 'Review this state's acts') has an 'Add an act' form: name, citation range, what it governs, whether it applies in addition to the main act, and, only where the range cannot be worked out, the section prefixes that identify it. `regimeBuildActNode()` derives the match rule from the range (`regimeRuleFromSpan()`) or takes the prefixes; with neither there is no act, and a name already recorded or a rule identical to an existing act's is refused. It is recorded with `bootstrap_status = person_added` and no passage, so its citations are recognised at once but nothing confirms it until a passage is found. Acceptance of a state's acts remains one flag for the whole list.

**Bootstrap-derived rules.** `bootstrapChapterStemPrefixes()` now ends every prefix in its delimiter and returns nothing for a flat number or a title-only stem. On 2026-10-01 it had produced `101` for Maine (Title 13-B, §§ 101–1406) and `5` for Maryland (§ 5-201), each claiming a whole title. A missing rule is reported for hand entry; a wrong one silently admits or rejects sources. `regimeParseCitationRange()` reads whole numbers only, after it parsed "317A.001 to 317A.909" as 1 to 317 and "605/1 to 605/35" as 1 to 605. `--add-acts` adds acts a state did not declare without replacing those it did (Maryland had only its cooperative act). A state with no acts at all also gets its nonprofit overlay now; that path used to drop the answer.

**Act rules now repair themselves.** Every fault above was first fixed by hand. Each 'Check saved sources' run now does the same work by itself, before anything else, free and without AI:

+ `regimeRuleFromSpan()` builds a rule from both ends of the act's recorded span, one prefix per differing chapter or article ("§ 36B-1-101 to § 36B-4-120" gives 36B-1- to 36B-4-), so the rest of the title is left alone. The bootstrap uses it for every new act and overlay.
+ `regimeRepairEntry()` merges an act recorded twice with identical rules (Vermont), and replaces a rule that misses its own span or evidence with the rule the span implies. It does so only when the new rule matches everything the old one missed and takes no stored citation from another act. The old rule is kept on the act as `match_replaced`; anything it cannot prove is reported for review instead.
+ `sourceIntegrityRestoreActMatched()` then restores sources rejected only as "does not fall under any act" that a recorded act now covers, unless something replaced them. A source whose section is already on file in use gives that record its subjects instead. Replacement is now recorded on the rejection as `admission_replaced`; older records are read from their reason text.
+ The bootstrap also treats two answers that open at the same section as one act, which is how Vermont's 27A was recorded twice under different names.

`audit_act_matching.php` uses the same citations as the repair, so the two cannot disagree. Evidence that names no section, such as Massachusetts' "Section 2: Application of chapter", is skipped by both.

**Where the official code cannot be read.** Tennessee publishes its official code through LexisNexis, and Justia mirrors it; both answer automated reads with a "prove you're human" check, which this application does not try to get past. The bootstrap used to accept a domain if its page was large enough, so it accepted Lexis's challenge page and searched only there, finding nothing. A domain must now show statute text (section headings). The search is also widened to the hosts on which this state's own admitted sources were last read showing their sections, because those are proven to carry the code and to answer. Tennessee's Condominium Act was then recorded from a law firm's complete reproduction of the act. Each piece of evidence carries `authority_tier` (`official` or `secondary`), so an act recorded from a secondary publisher says so wherever it is shown. **New Jersey is the opposite case.** Every public page showing N.J.S.A. text refuses software (Justia answers 403), and 31 of 35 subjects searched on 2026-10-02 ended "no verifiable page" although the model had named the right sections. The Legislature publishes the whole code as plain text, refreshed every weekday (`https://pub.njleg.gov/statutes/STATUTES-TEXT.zip`). [statutes_nj.php](../../utilities/statutes_nj.php) (file names put the kind first and the state last, so every reader of one kind sorts together: `statutes_nj`, not `nj_statutes`) keeps a copy in `cache/statutes_nj` (not committed or deployed), fetched again only when the Legislature's copy is newer and at most once a day, indexed once per copy, and registered in `sourceContentFetchers()` by address, so a Justia, FindLaw, Casetext or public.law page for a New Jersey section is verified against the official text while the person still gets a link they can open. A section the file lacks is answered as not found, never as an outage. With it the Condominium Act's proof verified and a test search was accepted. Candidate pages are now ordered with bills and session laws last (`urlPathLooksLikeBill()`), because eight of them used up a search's whole attempt budget before the publisher page the model had chosen was tried. A page that answers 401, 403 or 451 refuses software and is recorded as unreadable, not unreachable (`regimeFetchStatusIsRefusal()`): "unreachable" means try again later, and a refusal never changes, so New Jersey's 'Confirm this state's governing acts' step, whose condominium proof sat on Justia, stayed on offer and did nothing each click (2026-10-02). An unreadable proof gets one more targeted search for a readable page, then becomes a decision for a person.

### 12.28 Reading a Whole Document

Discovery is topic-first: it searches once per subject and then needs a page that displays the cited section. Where a state publishes its act as one document, that fails subject by subject even though every section is already on file. Indiana's homeowners act is one PDF, and 26 of its 35 subjects ended "no verifiable page" (2026-10-01).

`document_ingest.php` reads the document instead. `documentIngestSegment()` splits its text into the sections of the state's recorded acts. A section number appears several times in such a document (contents list, running header, real heading), so the occurrence with the longest body is kept. `documentIngestJudge()` asks the AI once per section which subjects its own text addresses, then confirms each proposal (for subjects still lacking a reliable source) with the same per-section relevance check admission uses. Only a confirmed "yes" counts, and every answer is kept in the section index (12.29). Each section first passes the ordinary page check, so repealed, heading-only and contents-list text is refused here as elsewhere, and a section a person rejected is skipped. Admission goes through `addAdmittedDiscoveredSource()`, so a section already on file gains the subject rather than being added twice.

Section anchoring did not recognize Indiana's "IC" heading designation, so every Indiana section anchored on the document's contents list and the relevance check read a list of section numbers. `IC` is now an accepted heading prefix (declared in Indiana's citation profile, 12.31), and `sectionHeadingTokenAt()` is the one place that recognizes a heading. Indiana's stored excerpts change with this; the next screening reads the real sections and its automatic comparison should settle the differences as a change in reading, not in the law.

The button is 'Read a whole document' in each jurisdiction's Sources register. It offers the documents already on file (a PDF, or a page that two or more sources share) and also accepts a typed address. A typed address must be public http or https, because the server fetches it.

**Read before searching.** A source search now first reads every document on file that has not been read yet (`documentIngestReadPending()`): a PDF, or a page that two or more sources share. A document is read again only when it owes work (12.29); a page holding fewer than five of the state's sections is recorded without any AI reading. One discovery run reads at most 2,000 sections per state (`document_read_sections_per_state`, far above the largest state's whole backlog of 472) and stops reading at about \$300 of its own spend across all states in the run (`document_read_run_budget_usd`); both are in `config.php` under `$source_discovery_policy` and can be set there or by environment variable (`SOURCE_DISCOVERY_DOCUMENT_SECTIONS_PER_STATE`, `SOURCE_DISCOVERY_DOCUMENT_RUN_BUDGET_USD`). They are guards against a runaway, not budgets: a run that reaches either shows a red box in the results panel naming the state and what was left, and records it in the audit log; what is left stays owed for the next run. Measured 2026-10-02 on Idaho's 107-section nonprofit act: 229,111 input and 6,233 output tokens, \$0.78 at the Sonnet rate, \$0.0073 per section and about 1.9 seconds per section. Allowing for more confirmations where subjects are wanted, plan on \$0.007 to \$0.012 per section; the whole estate's 5,000 unjudged sections is therefore about \$35 to \$60. A subject the reading covers is then skipped by the search as already covered, so the paid per-subject search runs only for what is left. A subject that already has a reliable source was already skipped; it is searched again only when a person asks for a re-search, when a state with several acts lacks a source under one of them, or when a repair replaces a defective source.

**Outside the recorded acts is not a reason to reject.** A source whose citation falls under no recorded act is flagged for repair. If the repair search finds no replacement, the source is now kept and noted as information (`repair_checked.outcome = no_replacement_found`), because every such case examined on 2026-10-01 was a gap in the recorded acts rather than wrong law. Other citation faults (an uncodified or insecure link, a section that does not exist) are still rejected when nothing replaces them. A state with no acts recorded at all no longer flags its sources this way.

### 12.29 Remembering What Was Read: The Section Index

Reading a document costs an AI judgment per section, and those judgments used to be thrown away: only an admitted pairing survived, so a new subject, a second run or a refused admission paid to read the same sections again. [section_index.php](../../utilities/section_index.php) keeps them in `jurisdictions/<state>/section_index.json`, per document and per section, against a hash of the section's own text. A section records the subjects it was `examined` against and the `topics` it was proposed for (`proposed`, then `yes`, `no` or `uncertain` once confirmed, with the outcome of any admission). Section text is not stored; the index is judgments, rebuilt from the source document.

- A section whose text changes loses its judgments (the law changed); one the document stops carrying is marked missing, not deleted.
- A subject added later costs one reading per section and re-confirms nothing already answered.
- The index is saved whether or not `--apply` is given, because it holds judgments, not sources. Admission from it is free, so a report-only run is never wasted.
- A document owes work only if some section is unjudged against some subject, a wanted proposal is unconfirmed, or a confirmed one is not yet admitted (`sectionIndexOwesWork()`). A refused section or a failed admission waits 30 days before it is tried again.
- Sections that sit next to each other in the document (same chapter stem, consecutive numbers) and are all confirmed for one subject are admitted as one source from three up, cited as a range (`O.C.G.A. §§ 14-3-851 to 14-3-859`; `765 ILCS 160/1-30 to 1-35` for act-citing states). The page check proves both end sections; the sections between were each judged and checked when read. A gap in numbering ends a run, so a range never names a section the document lacks. A range is its own source identity (`sourceCitationSignature()` includes the end section), because otherwise it merged back into its first member and silently narrowed to one section. `consolidate_adjacent_sources.php` folds runs admitted one by one before this existed; a member left with no subject is kept, marked Rejected (`auto_consolidated`). Georgia was the only state with runs (13 sources for fiduciary liability exposure became 5).
- A link to a spot within a page (`#NRS116Sec3103`) is the page itself and is read once, and so are addresses differing only in letter case; an address under `/archive/` is an old edition and is never read, and of one page under several edition years (`crs2015-title-07.pdf`, `crs2024-title-07.pdf`) only the newest is.
- A section already judged against every current subject in another indexed document is not judged again (`sectionIndexJudgedElsewhere()`, matched by section number): a mirror of an act already read costs nothing. Illinois's estimate fell from 48 readings to 35 this way.
- **How a section is cited.** `documentIngestDesignation()` chooses the designation, in this order: the act a document names most often in its own text (`(765 ILCS 605/9.1)`, needs two mentions and no tie); then the designation whose existing sources cite the most sections this document carries (so Maine's Title 33 files as `33 M.R.S.`, not Title 13-B); then the most common among sources citing the page. A designation of an act ends in `/` and builds `765 ILCS 160/1-35`; any other builds `Ind. Code § 32-25.5-3-3` (`documentIngestCitation()`). Dotted designations such as `A.R.S.` count (a rule requiring two letters in a row had hidden `33 M.R.S.`).
- **Cost is measured, not assumed.** Classification and confirmation return their token usage (`aiResultUsage()`), reads report it, and a discovery run adds it to its running cost and to the reading ceiling. Whole batches 2026-10-02: Idaho \$0.0073, Alaska/Mississippi/North Dakota \$0.0074 and the twelve largest states \$0.0081 per section; about \$30 for the estate's roughly 4,000 sections. Those figures used the configured Sonnet rate of \$3/\$15; Sonnet 5.5's published rate is \$2/\$10 (the price table in `config.php` was corrected on 2026-10-02), so the true cost was about two thirds of them.
- **Prompt caching.** The subjects list is the same for every section of a read, so `documentIngestClassifyMessages()` puts it first and marks it for the provider's prompt cache; each later section reads it at a tenth of the input price. Measured on five Idaho sections: 1,681 tokens written once, then read on every following call, and a classification went from about \$0.005 to about \$0.003. Two rules matter. The marker goes on the last block that stays identical, never on the section: the provider's top-level automatic `cache_control` marks the last block, which here changes on every call, so it would pay the 25% write premium each time and never read. And cache tokens are costed (`aiResultUsage()`: writes 1.25x, reads 0.1x in `input_tokens`), because the provider's own input count leaves them out. The cache lives five minutes and each read renews it, so a read run keeps it warm; other calls (the per-subject confirmation, the web searches) share too little to cache.
- `document_ingest.php --plan` fetches each document and counts the sections still to judge, for free, before anything is paid. `--coverage` reports, per subject, whether the index covers it, has it pending, judged every section and found none, or has not examined it. "Found none" says nothing about law outside the documents on file, so it never ends a search.
- **Heading lists (2026-10-11).** Some chapter pages list every section heading with no law under it, and link to the page that has the text: Virginia's `/vacode/` chapters ("Read Chapter" leads to `/vacodefull/`), Minnesota's `/statutes/cite/` pages ("Full Chapter Text"), Idaho's ("Download Entire Chapter"). Their headings segment as sections, so the finder recorded them as an act's text page and the reader catalogued hundreds of sections that the page check then refused one by one (Virginia: 144, all unjudged). `documentIngestPageIsHeadingList()` tells such a page from text by the page check's own test, `excerptLooksHeadingOnly()`, applied to the page's sections: lists score 0.80 to 0.99 and pages of text 0.00 (short sections alone are not the signal: Florida's chapter 617 and Rhode Island's index pages have them and carry their text). A list is never recorded as an act's text page; the finder follows its link to the full text instead. `documentIngestHeadingListRoute()` picks where the text is read from: the whole-chapter link (`documentIngestFullTextLink()`, same site and named for the same chapter), else the pages its section links lead to (the contents-list reader), else the page is recorded with `heading_only` and read again after a year. `documentIngestCandidates()` substitutes a recorded list's `full_text_url`. Records made earlier are re-examined, fetching only, at the start of each state's reading (`documentIngestRetireHeadingLists()`); a list that links to its sections is marked `reread` and its refused headings dropped, with judgments kept. The same change fixed `documentIngestBlockText()`, whose `strip_tags()` call discarded the rest of a page after one apostrophe inside a single-quoted attribute (Virginia's `title='Chapter 18. Property Owners' Association Act'`), so Virginia's Condominium Act text read as no sections at all. **Dated versions (2026-10-11):** Virginia prints a section changing on 1 January 2027 twice, "§ 13.1-870. (Effective until January 1, 2027) …" and "§ 13.1-870. (Effective January 1, 2027) …". `sectionHeadingTokenAt()` did not accept the parenthetical, so only 29 of the Nonstock Act chapter's sections were found and § 13.1-870 (directors' standard of conduct) was missing; it now finds 201. `documentIngestSegment()` ends each dated version at the next dated heading of the same number, so the two are never joined, and keeps the version in force today (`documentIngestHeadingVersion()`), whatever their lengths. A document recorded under the older segmentation is read again by setting `reread` on its index record, which `sectionIndexMergeDocument()` clears. `sectionIndexOwedSections()` counts only the sections a contents list can fetch, so such a list no longer stays owed forever.
- **Admin page layout (2026-10-11).** The jurisdiction and topic selectors, quick picks, saved scopes, advanced keys and the per-run spending limit live in one always-visible Scope block (`#scopeBlock`) above both run paths; the topic selector scopes searching only, and the Process panel's checks always cover whole libraries. The per-run limit (`#runSpendLimitField`, saved with `_setAdminPref('runSpendLimit')`) is passed to `openSpendLedger` as `limit_usd`; `AiSpendLedger::limitForRun()` holds it to the configured maximum, a blank uses the default, and the ledger stores it as `first_limit_usd`, which is also the step for "raise the limit". The button search (`_sourceSearchRun`) opens its own ledger, so it too stops at the limit. `_runStripSync()` repeats the active run's progress (batch or button) in a strip pinned to the top while the original status is scrolled out of view; it copies the run's status HTML and clicks the real Pause and Stop buttons, and drives nothing itself. The Process panel's options are grouped (free checks, search and repair, drafting), `_estateApplyPreset()` sets the quick picks and fires each box's change handler so dependent boxes enable as usual, and every checkbox ID is unchanged.
- **Contents lists (2026-10-03).** Many state sites publish a chapter as a list of section links, with each section's text on its own page (Ohio's codes.ohio.gov, and the contents pages of Washington, Florida, Arizona and others). Such a page has no section bodies, so it used to be recorded as "too few sections" and skipped. `documentIngestContentsEntries()` now reads the page's links (same host, a label that opens a section under one of the state's recorded acts, and a title from the link or from the table row or list item around it); a section number cited in running text is not an entry. `documentIngestScreenTitles()` makes one small AI call per 40 titles asking which subjects each TITLE suggests, remembered per title and subject in the index (`kind: contents`, `contents`). Only sections whose title made them a candidate for a wanted subject are fetched, through the ordinary page check, and then judged and confirmed exactly as in a whole-document read; each is admitted on its own page and tier, never as a range. A candidate page is one cited by two or more sources, a PDF, or a source whose citation names a chapter or act and no section (a chapter source added by hand is enough). Titles are weak evidence and only choose what to fetch; nothing is admitted without its own text confirming the subject. Coverage from a contents list never says a subject is "not addressed", since most sections were never read. Pages recorded as too few before this existed are read once more (`contents_checked`). The topic-first search already followed a contents page to one cited section (`sourceDiscoveryTocSectionLinks()`); this applies the same idea to a whole chapter. Measured on Ohio ch. 5311: 36 section links with titles, from one free fetch. `--plan` reports a contents list as its entry count. **An act's text page:** each act in the registry may carry `text_pages` (with `text_pages_by` and `text_pages_on`), the page that lists or contains its sections; they are read as candidates even when no source cites them. `documentIngestDiscoverTextPages()` finds them automatically at the start of a discovery run, free: from a page known to hold one of the act's sections (its evidence page or a saved source) it follows same-site links that look like a chapter, title, part or whole act, and records one only after reading it and finding at least five sections under that act. Measured: Ohio's chapters 5311 and 5312 were found from one section page each, and Florida's `Chapter718/All` from a section page. An act searched without success is not searched again for 90 days (`text_pages_searched_on`), and a person's entry is never replaced. When the free search finds nothing, `documentIngestTextPageProbe()` makes one bounded web search for the act's chapter, title or whole-act page (two searches at most, official sites preferred, a code publisher only as a fallback), at most once a year per act (`text_pages_probed_on`) and at most four per state per run. The model only proposes pages: `documentIngestVerifiedTextPage()` reads each, official first, and records one only if it carries at least five sections of that act. The search's tokens and search requests are added to the discovery run's cost and to the document-reading ceiling; a request that could not reach the AI service is not recorded and is retried. `php docs_factory/utilities/document_ingest.php --jurisdiction=us/az --text-pages` runs the free search and lists each act's page; adding `--probe` allows the paid search. A person can enter or clear the pages in an act's expanded Review ('Where this act\'s text is online'). Whole-document fetches use a 90 second timeout: Florida's chapter 718 takes about 38 seconds to arrive, and the ordinary page timeout had returned nothing for it (a delay between requests made no difference in 24 attempts).

### 12.30 Replacing Secondary Sources With Official Pages

A source admitted from a code publisher or a law firm's page is a fallback. [official_upgrade.php](../../utilities/official_upgrade.php) upgrades it, and runs by itself at the end of every discovery run (and from the admin action `upgradeToOfficial`):

1. **Free check.** A state with an official URL pattern (hand-built, or learned and proven by `url_pattern_learning.php`) rebuilds each secondary source's official address and keeps it only if that page displays the cited section.
2. **Search.** A state with no pattern cannot learn one, because learning needs five working official links. One bounded web search per source (at most eight per state per run, spread across chapters) looks for an official page for that exact citation, and the same section check decides.
3. **Learn, then finish free.** Once five official links exist the pattern is learned and the free check finishes the rest.

The secondary page stays as an alternate link, and the stored passage is re-recorded as a change of location, not an amendment (`officialUpgradeRepointed()`, which `repoint_to_official.php` now shares; that script also repoints official pages that show the wrong page, such as a chapter index, which this module leaves alone). `official_upgrade` is deliberately not on the `loadRulesJsonFromBase()` field list: that list writes its default into every source of every state on the next save, and unknown fields already survive a read. Each source remembers what was tried (`official_upgrade`): a free check repeats only when the state's pattern changes, a search at most yearly, and three misses in a row settle a state for a year. Tennessee (2026-10-01): six searches found no official page, because its official code is behind a "prove you're human" check; its sources stay on the secondary publisher and say so.

**Learned "secondary only" gates are revisited (2026-10-12).** When the official site cannot be verified once, the publisher probe records `source_discovery.authority_preference = secondary_only` with `learned: true` and confines searches to the publisher (`search_domains`). Ten states learned this on 2026-09-29/30, and nothing revisited it: the upgrade above was blocked and every search went to one site. District of Columbia's searches all went to a law firm whose Condominium Act PDFs then returned 404 (six sources), while `code.dccouncil.gov` read fine. `sourceDiscoveryRevisitLearnedGate()` now lifts a learned gate once at least two active sources on official hosts screen ok. It sets `official_first`, drops the search restriction, keeps the publisher under `publisher_fallback`, and records `gate_lifted` with the old reason. It runs free at the start of every discovery run for each state and of every upgrade pass. A gate a person set (no `learned`) is never touched. DC also gained a hand-built builder (the Council's per-section page), and its upgrade moved all 24 law-firm sources to official pages. On that date, HI, IA, IL, MD, NH, TX, UT and WA met the condition and lift on their next run; Montana (no official sources yet) stays gated. `official_upgrade.php` run from the command line had also been failing silently, because it never loaded `section_index.php`; it does now.

### 12.31 A State's Citation Habits Are Data

Heading prefixes (`NRS`, `IC`), Illinois's `765 ILCS 160/` act prefix and Texas's same-numbered chapters in different codes were exceptions hardcoded into shared functions, found one failing state at a time. They are now a `citation_profile` on the state's entry in `jurisdiction_regimes.json`, read by [citation_profile.php](../../utilities/citation_profile.php): `heading_prefixes`, `act_prefix` with `act_prefix_replacement`, and `code_names`. `citationParts()` reads a citation as (act, section) pairs, and an act can match by identity (`match.acts`, for example `765 ILCS 160`) instead of by guessing from a section number. The functions take an optional jurisdiction key; without one they use every state's profile. The registry validator rejects a profile whose patterns do not compile. Adding a state's quirk is a data edit, not a code change.

### 12.32 Shared Plumbing: Rules Writes, AI Replies, The Daily Check

Three pieces other features rely on, added 2026-10-01:

- **Rules writes.** A state's `rules.json` is written only through `saveRulesJson()` or, for a small change, `updateRulesJson()`, which loads the file as it is now, applies the change and saves, under a lock (`cache/locks`) and atomically, so a long search or check cannot overwrite what another wrote meanwhile. Fields the reader does not know are kept. Older import and backfill scripts still write directly. The section index (`section_index.php`) uses the same locking and atomic write for its own file.
- **AI JSON replies.** [ai_json.php](../../utilities/ai_json.php): `aiResponseTextForJson()` joins a reply's text blocks with no separator (a web-search citation block can split a JSON string), `aiExtractJsonObject()` finds the object, and `aiJsonRepair()` makes one tool-free rewrite request. Every AI reply that must be JSON goes through these.
- **The daily check.** [estate_check.php](../../utilities/estate_check.php) runs the free estate-wide checks (act-rule repairs, restored sources, the registry validator in plain words) and is run by the admin page itself when the last report is over 20 hours old; its report appears on the Review Status tab only when something changed or needs a person.
- **Act names are names only.** The bootstrap asks the model for an act's name "as the statute states it", and it sometimes appends what it could not find ("…Subchapter 2). The retrieved pages give no formal short title."). Twenty names in fourteen states carried such remarks, and the name is shown in Governing acts, spliced into integrity-report sentences, and joined into the statutory framing of the AI search prompts (`registryDerivedStatutoryFraming()`). `regimeCleanActLabel()` in `regime_registry.php` removes a remark sentence after the closing parenthesis, a trailing `; …` or `, which …` clause, and remark clauses inside a parenthesis, and returns what it removed; a name with no remark is returned exactly as given (`D.C. Code` and `Pa.C.S.` contain periods that are not sentence ends). The bootstrap applies it to every name it records, `regimeFindingMatchesNode()` compares cleaned names on both sides, and `migrate_act_labels.php --apply` cleaned the stored names (original kept as `label_original`; keys, match rules, evidence and confirmations untouched). The same remarks also sit in the stored citation range (`citation_prefix`: 24 of 168, such as "…(Chapter 85, Subchapter 2). I did not retrieve the subchapter's first section, so the start of the range is unconfirmed."). That field is parsed to build matching rules (`regimeParseCitationRange`, `regimeRuleFromSpan`), so it is never rewritten; `regimeCleanCitationPrefix()` cleans it for display (the acts list) and for the AI prompts that quote it (the text-page probe and the evidence search). The finding "No saved source cites the … yet" says that the act is listed under Governing acts and only has no sources of its own.

### 12.33 What Counts As A Covered Subject, And Who Decides

A subject is skipped by a source search, and left out of the "Gaps" count, when it is **covered**. `sourceDiscoveryExistingRegistration()` decides, and it takes a flag, `$requireAdequate`.

| Caller | Rule |
|---|---|
| Automatic: `sourceReadinessSummary()`, the integrity report, the batch 'Search for missing sources' step, whole-document ingestion | A source tagged for the subject, not rejected, with a usable link (`link_status` empty, `ok` or `no_url`) and a record of how it was found (`sourceHasReliableProvenance()`). |
| Manual 'New Search for Official Sources' (the live preview, the pre-run preview and the run all send `strict_coverage`) | The automatic rule, plus `sourceCoversTopicAdequately()`: the AI's rating for that subject on that source must reach `SOURCE_TOPIC_MIN_CONFIDENCE` (0.5, defined in `config.php` because the admin page reads it too), unless a person has confirmed the subject. A source with no per-subject rating keeps its tag, since subjects admitted from a whole-document read have none. |
| A row's one-off 'Next step' search | The automatic rule. |

**Why the strict rule is manual only.** Automatic counts feed the Next step column. Applying the rating test there turns every weakly rated subject in every state into a prompt for a paid search that nobody asked for. Keep any rule that feeds an automatic count stable; before tightening one, count its effect across every saved jurisdiction (the number of searchable gaps under the old and the new rule) and tighten it only if the change can be explained in a sentence. The manual search can be stricter because an operator chose to run it and sees the preview first.

**Removing a source reopens its subjects.** The `saveRulesJson` admin action compares the active topic links before and after a save. `sourceDiscoveryReopenAfterRemoval()` sets `recheck_after` into the past for each subject that lost its last active link, so the next search asks again even inside a 30-day or law-change window. It fires for a deletion, a rejection, and a person unticking a topic in the Review panel; subjects another active source still links are left alone. System rejections (`auto_split`, `auto_repair`, `auto_exhausted`) do not pass through this action. Discarding a draft touches no source and reopens nothing.

**A person's coverage decisions** are stored on the source's per-subject discovery record (`topic_discovery`), which the loader preserves.

- `confirmed_by_person`: the person overrode a low rating for this subject.
- `added_by_person`: the AI never linked this subject; the person did.
- `removed_by_person`: the person unticked an AI link. The subject leaves `topic_keys`, but its record stays so the Review panel's 'Topics adopted by AI' line still shows what the AI linked.

The Review panel's 'Other topics' list comes from `topic_catalog`, returned by `getRulesJson`, grouped by likelihood: the same category as the AI's topics, subjects with no source yet in the jurisdiction, then the rest.

**"Has a confirmed source" has one definition.** `sourceLinkedTopics()` returns the subjects an active source is on file for, skipping a subject when that source's own `governs_topic` is `no`. The readiness counts (`authority_count`, the Review Status table) and the Topics tab's 'Source verified' / 'No source confirmed' tags (`confirmed_topics` from `getCheckResults`) both use it, so they cannot disagree. A relevance-check flag never counts: it marks few sourced subjects relevant, so a tag built on it labelled every draft in a fully sourced state 'No source confirmed'; and it can mark a subject no source is filed under, which left that subject out of 'inherited' (general guidance standing) yet undraftable, because generation drafts only subjects with a tagged source, so 'Generate Adaptive Topics' never cleared. Any new place that asks whether a subject has a source calls this helper rather than re-deriving the answer.

**What the batch runner does so a state is not left owing work it could do.** `Process Selected Jurisdictions` and `Run Next Steps for Selected` share one per-state sequence: the structural check and page screening, the automatic fixes, the search for missing sources, topic generation, acceptance and writing. Finishing a step can surface the next one: drafting re-reads every source and finds changed sections to compare, a search files a source under several subjects, and clearing drafts that await review frees drafting. A fixed order would therefore leave a Next step behind that one more pass would clear, so the sequence ends with `_estateSettle()`.

- *It reads what is still owed and repeats what the app can do itself.* Each round reloads the state's readiness and takes the first Next step that needs no person and is not optional, then does it when the run's ticked options allow: the check and automatic fixes, screening the remaining pages, writing accepted topics, and at most one more search and one more drafting pass (each followed by acceptance and writing, if ticked).
- *Drafting waits for pending reviews only when it would replace them.* `_estateGenerateTopics()` holds back while drafts await review if drafting would regenerate a topic that has a pending draft: one with no file yet (`ready_pending`) or a stale one with a draft. A pending draft for a topic whose text is current is kept by the 'only missing or out of date' run (`checkRunKeepSkippedRecords()`), so it no longer blocks drafting the topics that are missing. A forced redraft replaces every draft and never waits.
- *It is bounded.* Four rounds at most, and it stops as soon as a round leaves the same Next step as the one before, so a step that cannot clear does not repeat.
- *It stops at anything that needs a person* (unconfirmed governing acts, proposed sources to approve, drafts outside the acceptance limits) and at a paid step whose option is not ticked.
- *A search's follow-up check keys on every source it saved.* `runAiSourceDiscovery` returns `sources_saved`, which includes sources read from a document already on file; `summary.admitted` counts only sources the AI search itself admitted. A document read can file one source under several subjects with nothing yet checked, which blocks drafting, so the follow-up check runs when either figure is above zero.

**One search routine.** Every source search runs through `_sourceSearchRun()`: 'New Search for Official Sources' (the search setup's button and a row's Next step) and both batch search steps, 'Search for official sources' (`checks.searchFirst`, run before the automatic fixes, whether or not the state's sources are settled, with the selected Topic/Subtopics and the search setup's two options) and 'Then search for missing sources' (`checks.searchMissing`, settled states only). It allows one search at a time (`_sourceSearchOwner` names which one is running), polls progress for its caller to display, shows and saves results (a batch adds each state's to the panel), runs the free records check on what was saved, the paid automatic fixes only when the caller asks, and the duplicate screen. Callers decide only what to ask and how to report it, so the paths cannot drift. Before any subject is searched, a search reads documents already on file and compares matching sections of sibling acts (`sectionParallelSweep()`, inside the same reading ceiling and Stop), and `previewSourceDiscovery` counts both, so a search with only those owed still runs.

**A batch run has a spending limit.** `$max_batch_dollar_limit` (config.php, \$200 by default, 0 for none) caps the approximate AI spending of one 'Process Selected Jurisdictions' run across all its states and steps. The run opens a ledger (`openSpendLedger`, `HOAKit\AI\AiSpendLedger`); `call()` sends its scope with every request while the run lasts; `ProviderAiClient` costs each AI response under that scope at the `$ai_cost_estimates` rates (the same estimate as `estimateAiSpendUsd()`) and, once spending reaches the limit, sends nothing more. The refusal does not touch the site-wide account notice. The long loops (drafting, the discovery topic loop, document reading and section comparisons) check `aiSpendLimitReached()` beside their Cancel checks and stop cleanly, because a refused call recorded as an answer would read as a placeholder draft or "nothing found". Every response reports the ledger (`spend_ledger`); at the limit the page pauses the run at the end of the step in hand, keeps the interrupted state as the place to resume, and asks how much more to allow, offering the configured amount. The amount entered is checked on the server (`raiseSpendLedger`, above zero and at most `BATCH_SPEND_STEP_MAX_USD` per entry) and recorded in the audit log. Cancel leaves the run paused, and 'Resume' continues the same ledger and asks again. A call already under way when the limit is reached completes, so a run can end slightly above it. The search for a state's governing acts runs in a separate process (`bootstrap_jurisdiction_regimes.php`); it now receives the run's scope (`--spend-scope`) and is not started once the limit is reached. Until 2026-10-14 its AI calls were spent outside every run's limit.

**Automatic follow-up.** A 'Next step' the software can do itself is started without a click (`_autoFollowUp()`, `$auto_follow_up_policy` in config.php). Once the Jurisdiction Sources table has worked out every state's Next step, the states whose first step is initial source screening, 'Run Check Source Health', or 'Search for missing sources' with `missing_source_searches` on, are run one at a time by the same runner as 'Run Next Steps for Selected': screening, the automatic fixes, the search for missing sources where the sources are settled, and the settling rounds. Initial screening no longer starts separately when readiness loads; it shares the daily gate, region restrictions, and spending limit. It never drafts or writes Adaptive Topics. Progress, Pause and Stop are in 'Setup & Maintenance', and the screen is not taken over. Guards:

- **Regions:** only jurisdictions whose key starts with a prefix in `jurisdictions` (`AUTO_FOLLOW_UP_JURISDICTIONS`, default `us`). Others keep their button for a person.
- **Established jurisdictions only:** a jurisdiction with no sources on file is never run. Its 'check' is setting the jurisdiction up with paid searches for its governing acts, not follow-up. The first trial on 2026-10-14 picked 76 jurisdictions, mostly non-US placeholders, and was stopped at the first (Ajman), whose acts search had run.
- **One spending limit per page load:** `spend_limit_usd` (0 by default, which turns automatic runs off; set `AUTO_FOLLOW_UP_SPEND_LIMIT_USD=10` to allow up to \$10; never above `$max_batch_dollar_limit`). At the limit the run pauses without asking. 'Resume' asks, as for any run.
- **Once a day across all admins:** `once_daily` (`AUTO_FOLLOW_UP_ONCE_DAILY`, default on) permits at most one automatic follow-up run per calendar day in the server's timezone. The first nonempty queue reserves the day under the same server lock as its jurisdiction claims, before work starts. Reloading, opening another browser, changing the reasons, or closing an unfinished run does not start another automatic run that day. An empty queue does not use the day's allowance. Manual checks and searches remain available; turning this flag off restores the previous per-page behavior.
- **No repeats for the same reasons, from any page or admin:** a run first claims its states on the server (`claimAutoFollowUp`, `autoFollowUpMemoryUpdate()`, `cache/auto_follow_up.json`, under a lock) and records each one when it finishes (`recordAutoFollowUp`). A state finished for the same step and reasons is not run again, so a step the run cannot clear stays listed for a person instead of being paid for on every page load. A state claimed by another open page is left to that page. A claim that never finishes (the run paused at its limit, or the page was closed) lapses after `AUTO_FOLLOW_UP_CLAIM_HOURS` (6). The first version kept this in each browser, and a second browser opened on 2026-10-14 could have run the same states again.
- **Never beside a person's run:** it does not start while another run is in progress, and it starts no step that needs a person.
- **Switches:** `health_checks` (`AUTO_FOLLOW_UP_HEALTH_CHECKS`) turns the whole feature off; `missing_source_searches` (`AUTO_FOLLOW_UP_MISSING_SOURCE_SEARCHES`) leaves searches to a click.

*Drafts that can never be written are not counted.* `jurisdictionReadinessSummary()` leaves a draft out of the 'to apply' and 'to review' counts when its subject has lost its last source (`jurisdictionTopicLostItsSource()`), because applying it is refused until a new source is found. Counting it left 'Write 1 accepted Adaptive Topic(s) to file' on the Next step column permanently, since the run's write step skips it every time. Such a draft is for the Topics tab to discard.

A single row's Next step button chains the same way for source work (`_runNextStep()`: check, screen and search, each at most twice) and then stops. Its topic steps act after one `confirm()` each (`_generateTopicsFromNextStep()` drafts the missing or out-of-date topics through `_runSynthesisPass()`; `_writeAcceptedFromNextStep()` calls `applyAcceptedDecisions`); they do not chain, because drafting spends money and the person decides when to continue. A step that only navigated while labelled as an action left the operator with nothing generated.

**The three kinds of confidence share a label and nothing else.**

- *Evidence (relevance) records* carry a fixed 0.9 (the source matched the subject) or 0.3 (it did not clearly map). That is a flag, not a rating, and it is not a dependable coverage signal: a well-supported subject can carry the 0.3 flag. Do not build rules on it.
- *Draft topics* carry the AI's rating of its draft, capped at 0.3 when a source link is unreachable and at 0.6 when the cited section could not be matched on its page, so an ungrounded draft cannot be bulk-accepted on rating alone.
- *Source ratings per subject* (`topic_discovery`) are the AI's opinion of how well the source covers the subject, clamped to 0 to 1 with no floor. Admission depends on the cited section appearing on the page, not on the rating.

**The rating does not identify landing or index pages.** Sources whose own notes say only a contents, index or chapter page was seen are mostly rated 0.5 or higher, and they pass the page check, because the notes describe what the search snippets showed, not the page the system fetched, and a chapter page often contains the section. The rating test catches the clear case, a chapter-level citation tagged for many subjects and rated low. A rule keyed on a citation naming no section was tried against the saved estate and changed no count, so none exists.

**When reading these counts, say what is being counted.** The Sources header counts every record, rejected ones included ('Show rejected'); only the others are active. A "skipped" figure counts subjects, not sources, and one source can be tagged for a dozen subjects.

### 12.34 The Reader Doctor: When Reading A Site Breaks

Almost every defect found while building source discovery was in how pages are *read*, not in the law: Alabama's data service dropped an argument our request used, Michigan prints the Act's own "Sec. 106." under the code heading, Virginia lists headings on one page and the text on another. Each one looked like "the page has no law", and Alabama's cost real data (27 sources lost their verified status in one pass). The Reader Doctor notices such faults, protects the data meanwhile, diagnoses the cause with AI, and repairs site problems with data, not code. Files: `docs_factory/utilities/reader_doctor.php` (incidents, evidence, diagnosis, actions), `docs_factory/utilities/site_rules.php` (reading rules), `docs_factory/utilities/reader_doctor_cli.php` (command line).

**Detection and protection (free, automatic).** A reading fault has a signature the law does not: many sources on one site failing the same way at once. `applySourceLinkVerdict()` snapshots a source just before an ok-to-failure flip (`reader_flip`), and `saveRulesJson()`, the single write path, runs `readerIncidentGuardRules()` over the whole file. When at least 3 sources, and at least half of a site's sources that were reading, flip to the same verdict within 24 hours, an incident opens (`cache/reader_incidents.json`) and every flipped source is put back exactly as it was. The new reading is kept as `link_suspect`, so nothing is hidden. While the incident is open, later failures on that site are held the same way. A suspicion clears when its source reads correctly again, and the incident resolves when none are left. One broken source is never an incident and is reported as before. The verdicts counted are the ones a reading fault can produce (`READER_FLIP_STATUSES`); `unreachable` keeps its own outage tolerance. An open incident is the first Next step for its state ("Look at a reading problem on …"), so drafting and the settle loop wait until it is resolved.

**Site reading rules (`gendocs/legal_packages/site_rules.json`).** A rule tells a fixed interpreter how to get a section's text from one site: which request to make (GET or POST, a URL and JSON body filled from the section-number placeholder and the source URL), where the text is in the answer (a JSON dot path, or an XPath in a page), and which lines to drop. Alabama's GraphQL reader written as a rule matches the PHP adapter byte for byte (`site_rules_test.php`). An **active** rule is tried before the built-in readers, so it can route around one that broke. The interpreter never runs code. It fetches only from the rule's own site family (`siteRuleBaseDomain()`), refuses private and loopback addresses, follows no redirects, sends only listed headers, caps answer size, and runs patterns under a low backtracking budget.

**Evidence and diagnosis (paid, small).** `readerEvidencePacket()` gathers, for free: the stored records and their last good readings; a live fetch of sample pages (noting pages built in the browser); a scan of the site's own scripts for data endpoints and GraphQL operations, ranked by the page's path and parameter names (on Alabama it finds `codeOfAlabamaSection` and the endpoint without a browser); what our reader made of each page; a same-site source that still reads; and, read-only, the source of the reader's own pipeline functions. An optional HAR file the admin saves from the browser adds the site's data requests, with every header (cookies, tokens) removed. `readerDiagnose()` sends the packet to the AI, marked as untrusted data, and gets back a classification (`site_changed`, `site_quirk`, `our_bug`, `source_wrong`, `law_changed`, `transient`), a plain explanation, and either a proposed rule or a developer report. The AI cannot choose a rule's site, state, status or id (`readerNormalizeProposedRule()`). Calls are charged to the run's spending ledger and stop at its limit.

**Proof gate.** `readerProveRule()` runs the proposed rule *alone* (no fallback to another reader) through the ordinary page check: every held source must now read, no source on the site that reads today may stop reading, and an AI judge must agree each excerpt is the cited statute's own text. A failed proof goes back to the AI with the reasons, three attempts at most. A proven rule is stored as `proven` and waits for a person.

**What the admin does.** The Reader problems panel (top of the Review Status tab) shows each incident with its explanation. When direct evidence records HTTP 401, 403, 405 or 429, the panel consistently displays **Automated access blocked** and a plain-language summary of the observed response, even if separate AI diagnoses classified it differently. The explanation says: "This can occur if a site resists automated access like this; it does not establish whether the block is temporary or permanent. The last good readings remain held. Re-check later or investigate a permitted access method." The original AI analysis stays on file for the downloadable report. This status describes the sampled requests, not a claim that every request is always blocked. A temporary site failure without blocked-request evidence is marked **Temporary site failure**; the last good readings stay held, and the incident can be checked again later. For a proven repair the panel shows what the rule reads and asks "Does each one read like the statute itself?". **Approve** makes the rule active, screens the held sources again (free) and resolves the incident when they read; **No** turns the rule off and marks the problem as needing a developer. **Diagnose again** and **Diagnose with a HAR file** (with step-by-step instructions) rerun the diagnosis. **The law really changed** appears only after a diagnosis says the law changed; **The source was wrong** appears only when diagnosis identifies an incorrect stored source. Either action releases the held sources to their new, failing readings and closes the incident, unless the live evidence shows access was blocked. **Download report** gives a self-contained Markdown report (what happened, evidence, commands that reproduce it, the AI's analysis, the last rule tried and why it failed). **Open a GitHub issue** is switched off by default (2026-10-12: GitHub is optional, and an admin with no GitHub experience needs none of it). It appears only when `READER_GITHUB_ISSUES=on` (config.php's `READER_GITHUB_ISSUES_ENABLED`), `GITHUB_ISSUE_TOKEN` (permission to create issues only) and `GITHUB_ISSUE_REPO` (`owner/name`) are all set in the server's `.env`; the issue is labelled `reader-bug` and can be assigned to Copilot. Everything else about reader problems works with it off, and Download report gives the same report as a file to send to a developer. Active rules are listed under "Site reading rules in use", each with Turn off.

**Automatic diagnosis.** Process Selected Jurisdictions diagnoses a new incident in a state after that state's steps, within the run's spending limit, but only in a run that already allows AI (a search, the automatic fixes, or drafting). A run of free checks logs the problem and leaves it for the Diagnose button.

**Command line.** `php docs_factory/utilities/reader_doctor_cli.php --url=… --citation=… [--jurisdiction=us/xx]` prints the evidence for one page (free); `--incident=<id>` uses a stored incident, `--list` lists them, `--har=file` adds a HAR, `--json` prints the whole packet, and `--diagnose` asks the AI.

**Deployment.** Everything runs on the production server; nothing depends on `APP_ENV`. The AI writes only the two data files above, never PHP. `site_rules.json` is data like `rules.json`: commit it so approved repairs ship with the code. If a deploy ever replaces it with an older copy, the broken reading comes back, the guard sees the mass failure again and holds the data, and the incident reappears.

**Advisory detectors (2026-10-12).** Two more free, deterministic detectors cover what a mass flip cannot, found when District of Columbia's six of 24 law-firm links went 404 (a quarter, not a burst) while a "secondary only" setting confined every search to that firm. `readerAdvisoryFindings()` reads only a state's rules: (1) **host decay**: at least 3 sources, and at least 20% of a site's active sources, answering `not_found` (a page that cannot be reached is outage-tolerated elsewhere and is not counted); (2) **config drift**: a person-set "secondary only" gate while at least two official sources screen ok (a *learned* gate is lifted automatically, §12.30), and a `search_domains` restriction on a site that is decaying. `readerAdvisorySync()` runs after every save of a state's rules (`saveRulesJson()`), opens an advisory incident (`advisory: true`, status `needs_person`), keeps its counts current, and resolves it when the cause is gone; a dismissed one stays quiet unless it gets worse by three. Advisory incidents hold nothing, so their Next step is optional and never blocks drafting, and a batch run never diagnoses them automatically (diagnosis is a button). Each card shows the explanation, a suggested step and samples; when official pages read, a free **Move to official pages** button runs `upgradeToOfficial` without the search. Report and GitHub issue work as for any incident. `php docs_factory/utilities/reader_doctor_cli.php --scan [--jurisdiction=us/xx]` runs the detectors over the whole estate without writing. Replayed on DC as it stood at the 2026-10-12 commit, both fire; the rest of the estate scanned clean. `test/` states are skipped unless forced.

**Added 2026-10-12.** (a) *Mass additions-only changes* (`readerMassAdditionChanges()`, signature `mass_change`): at least 3 sources, and at least 20% of a site's active sources, with a pending change record that the AI has not yet compared, at least 20 words added and none removed, all noticed within a day of the latest. Michigan's truncated excerpts made 15 sections read as 400 to 600 words "added". It is an early warning only: the AI comparison in 'Check Source Health' still settles these for cents, and the incident resolves itself when the comparisons move the baselines. (b) *The daily check runs the free scan* (`estateCheckRun()` in `estate_check.php`): every state's rules go through `readerAdvisorySync()`, so decay and drift surface without a save of a state's rules; a report-only (`--dry-run`) run counts them (`reader_findings`) and writes nothing, and the admin page refreshes the Reader problems panel when a run opened any (`reader_opened`). Automatic AI diagnosis from the daily check is deliberately not done, because it would spend unattended.

**Server data goes back into git by a routine commit (decided 2026-10-12).** Approved reading rules (`site_rules.json`), reader problems, the registry and every state's rules are written on the server, and a deploy that replaced `site_rules.json` with an older copy would bring the broken reading back (the guard would re-hold the data and the problem would reappear, but the approval would be lost). [commit_data.sh](../../utilities/commit_data.sh) commits only the legal-package data folder, never code, and never `admin_prefs/` (one person's screen state):

- `docs_factory/utilities/commit_data.sh` reports what it would commit and changes nothing; `--apply` commits (one commit, naming the states and kinds of file); `--apply --push` also brings in others' commits (`pull --rebase --autostash`, so screen-state files that change constantly never block it) and pushes.
- It stops without committing if something else is already staged, and on a conflict (the same data file changed in two places) it abandons the rebase, pushes nothing, leaves its commit in place and says so.
- Run it on the machine that owns the checkout, not inside the web container. A nightly cron entry is enough; its header has the line.
- The one thing to avoid is two places writing the same data files. Let one of them (the server, once an admin works there) be where the data is worked on, and treat the other as code only, or the conflicts above will be routine.

**Limits.** A fault in the reader's general logic (Michigan's label line, the `strip_tags` apostrophe, the `too_few` test) is not a site rule's job. The Doctor makes it visible quickly, keeps the data safe, and hands a developer a ready reproduction. A rule can also express some such quirks for one site (`extract.ignore_lines`), which is a stopgap, not the fix. Mass flips and the advisory detectors above read page screening and stored settings; mass refusals during whole-document reading and mass "changed section" reports are not yet incidents.

### 12.35 The AI Excerpt Reader: Where A Section Starts And Ends

The code's reader finds a cited section's heading well but often gets its end wrong. A pilot on 2026-10-13 ([AI_Reader_Pilot_2026-10-13.md](../../Documentation/AI_Reader_Pilot_2026-10-13.md), tool `ai_reader_pilot.php`) found the stored excerpt wrong on about a third of sources that screen "ok". The failures included running into the next sections (South Carolina's capitalised "SECTION", PDFs), into navigation and footers (Maine's footer date changes on every read, a source of false "changed section" alerts), holding both dated versions (Virginia), and starting at the wrong subsection (Wisconsin). Haiku 5.5 located the section correctly on all 39 pages tested, at about 1.7 cents a page. Excerpts are stored as evidence, compared for change alerts, judged for subjects, and used to ground drafting, so boundaries matter.

[ai_excerpt.php](../../utilities/ai_excerpt.php) makes the AI the arbiter of boundaries during screening (`screenSourceLink()` calls `aiExcerptReview()` on each page after the code's own check):

- **Only quotes.** The model returns verbatim quotes of the section's first and last words. `aiExcerptLocate()` checks both are on the page and cuts the span itself, so the model never writes statute text. The span must name the section near its start. A quote that is not on the page gets one retry with the reason. The start is the heading nearest before the end, because a chapter page prints the heading in its contents list too. Very large pages are sent as windows around the section's heading.
- **What the AI reads.** The block text of the page's markup when it has markup (`aiExcerptPageText()`, through `documentIngestBlockText()`): a line break at every block element, and no tag stripping that one apostrophe in an attribute can derail. Otherwise, as for a PDF, it reads the plain text. The first estate run gave the AI the plain text. That had lost most of Virginia's section pages (595 characters instead of 6,811) and Arizona's statute bodies, so the AI rightly saw no section, and 149 of its answers had to be asked again. Quotes are matched allowing a space to be present or absent between characters (`aiExcerptFind()`), so the same page read either way locates the same quotes. Section numbers are matched on their own when a large page is cut into windows ("116.3109" is not "116.31095"). The page is recorded for the AI each time the code's reader uses it, not only when it is fetched, because many sources share one chapter page (69 on Nevada's NRS 116).
- **Paid once.** The quotes are kept on the source as `excerpt_anchors[url][section]`, with `status: located`, `version` (`AI_EXCERPT_VERSION`) and model. The first version's single anchor per page is still read (`aiExcerptAnchorsFor()`). Each later screening finds them again in the new page text for free. A changed footer costs nothing, an amendment between the quotes changes the excerpt (still free), and only a change to the section's first or last words asks the AI again.
- **Never overturns the code, but tells a person.** Where the AI finds no section the code found (for example, a manual that paraphrases the statute, or an opinion letter quoting it), the code's verdict stands. The anchor records `status: not_found`, `page_kind`, the AI's note and `disputes_code`, and the source health report lists it as "Someone should look at this" (`ai_disputes_page`, `aiExcerptOpenDisputes()`). Its **Keep this source** button (action `aiExcerptKeepSource`) records the person's decision and closes the dispute for good. Otherwise the source should be replaced. Where another source in the state already holds the section, the finding names it (`sourceIntegrityOtherCopies()`), and Check Source Health's automatic repair rejects the disputed source itself (`sourceIntegrityRejectRedundantDisputes()`, audit event `sourceRedundantDisputeRejected`, `admission_rejected_by = auto_redundant`) when nothing is lost: every section it cites, and every subject it is linked to, is held by another source that was read successfully, has no dispute of its own, and was shown to hold the section's text (a located AI anchor, or a site-specific reader); a bare small section number never counts as the same section. A section no other source holds does not stop it when that section is itself disputed on this page and the search for the state's own page has already found nothing (`sourceIntegrityOfficialRepairExhausted()`): the source then holds no text of its own, so only its subjects matter, and it is set aside once every one is held by another source shown to hold its text (`sourceIntegrityTopicHolders()`, `by_topic` in the plan, with its own reason naming those sources). us/nh #3, "N.H. Rev. Stat. Ann § 356", was the first (2026-10-14). It stays on file marked Rejected and can be restored in one click, no repair step restores it by itself, and a source a person chose to keep is never touched. The first run (2026-10-13) set aside two of the estate's 15 disputes: Nevada's Real Estate Division manual (`red.nv.gov`) for § 116.31152, and a Minnesota source citing §§ 317A.251 and 515B.3-103.

**A dispute the check can resolve is not put to a person.** `sourceIntegrityDisputeAutoFix()` decides, for each disputed page, whether Check Source Health resolves it by itself, and such a dispute is reported as information (`ai_disputes_page_autofix`) with "Next step" saying "Run 'Check Source Health'", not as "Someone should look at this". Four fixes qualify: the source has another link that shows the section's text, so the disputed link is removed (`sourceRemoveDisputedAlternateUrls()`, also applied whenever the source is screened; kept in `replaced_urls` as `commentary_link_removed`, audit event `sourceCommentaryUrlRemoved`; free); other sources hold every section and subject, so the source is set aside (above; free); the state's own section page can be built and has not been tried, so the source is moved there if the AI reader finds the section on it (a few cents); or no page can be built, so the check's bounded web search looks for the state's own page (`upgradeToOfficial` with `search_disputed`, disputed sources only, `officialUpgradeSearchDue()`: at most 8 a run, once a year a source, and none in a state where three searches in the year found nothing, or whose official site software cannot read). A failed move or search is remembered, so a fix is never promised twice. The AI reader saying the section is on the page with quotes that did not line up exactly (`unverified`) now counts as confirmation; before, such a move was neither kept nor recorded, and was retried and paid for on every check. A search that found a page the AI reader then gave no answer about is no longer recorded as "upgraded", which had hidden the source from the search for a year. First run, 2026-10-14: a Colorado source lost its second link, a 2021 bar-journal article, and kept the official Title 38 PDF; four Washington sources moved from a chapter index or a law firm's handbook to their official section pages; New Hampshire's "§ 356" was searched for and nothing was found (\$0.12 in all). When none of those fixes is left and no link of the source was shown to hold any cited section's text, the last one is to set the source aside (`set_aside`; `sourceIntegritySettleExhaustedSources()`, `admission_rejected_by = auto_exhausted`), as for any page without its section. Its subjects become gaps for the search for missing sources. It returns by itself once the AI reader finds the text on its page: the restore half now also requires that no AI dispute is open, since otherwise the code's reader, which had found only the number, brought it straight back. It waits while its site has an open reading problem. A person is asked only when the source does hold another cited section's text, so setting it aside would lose that. Tennessee's § 66-27-311 was the first, on 2026-10-14: a 2015 legislative-commission comparison table that lists the section only by its heading.

**A source's other links.** A source may list several pages, but screening reports one verdict, from its best link. A failing second link (`link_url_status`) is therefore reported separately, and only when it says something about the page. A link the app could not read (blocked, unreachable, unreadable, a certificate fault: `SOURCE_LINK_UNREAD_STATUSES`) is not reported while the main link works; a site-wide case is already a reading problem. Before 2026-10-14 it was "Someone should look at this", with a rebuild button that rebuilt the same address: six California sources, whose official leginfo links refused the app while california.public.law showed the same sections. A link read and found wrong (no section, only its heading or a contents line, repealed, or gone: `SOURCE_LINK_WRONG_PAGE_STATUSES`) is removed by the check, next to a link shown to hold the section's text (`sourceDisputedAlternateUrlsRemovable()`, kind `failing_link_removed`, kept in `replaced_urls`; reported as `alternate_link_autofix` until then). Only a wrong link with no proven sibling is still reported (`alternate_link_failed`). An AI dispute whose automatic fix must wait for a site's reading problem is reported as `ai_disputes_page_waits` and is not counted as work for the check.

**Readable copies when the official site refuses the app.** A source with no readable, proven link gets the same section on a page software can read, added beside its official link (`source_mirror.php`, action `addReadableCopies`, run by Check Source Health's automatic fixes and counted in "Next step"). A source qualifies when every link is unreadable, is on a site with an open reading problem, or was read only before its source was held. The official link stays first and is the page cited. The copy's address is learned from the state's own proven copies, per publisher and per code (`readableCopyTemplates()`: "civil_code_section_5300" for Civ. Code § 5300, the section number being the only part that changes). Only pages that read correctly count, including after their site's reading problem opened, and an address that does not contain its own section number teaches nothing. A built page is added only if `verifyCandidateContainsSection()` finds the section on it. The source is then screened again, so it reads from the copy, and its hold lifts. A reading problem closes by itself once no source on its site is held. An address that failed is not fetched again for `READABLE_COPY_RETRY_DAYS` (30). Nothing is searched for. The only cost is the AI excerpt reader's first read of each new page.

First run, 2026-10-14: leginfo.legislature.ca.gov refused the app from 2026-10-13, and 17 California sources linked only there were running on readings from 2026-09-21. All 18 qualifying sources got a california.public.law copy, including #14, whose earlier copy was the wrong section. All 18 screened ok (\$0.13). Both California reading problems closed, and California had no Next step left.

A passage recorded before passages noted their page (`excerpt_url` empty) is taken to come from the source's first-listed page. A reading from another of its pages therefore waits for that page instead of being compared with it. Without this, three California readings from the new copies were reported as changes in the law against leginfo passages from September; those three records were cleared. Automatic follow-up treats a reading problem that needs no person as no obstacle, and runs the first step after it that software can do, because the check may be what repairs it. The "not healthy" rating of a disputed source comes from this finding, not from its link, which may read fine: the Nevada manual is read successfully by the app, yet shows "Request Rejected" to some browsers, because that site's firewall decides per request. A block page served as an ordinary HTTP 200 would defeat the access-block wording; none of the 814 pages fetched on 2026-10-13 began like one, so no body detection exists. Where the code missed a section of a single-section citation and the AI's quotes verify, the AI's span is used. A "not found" or failed quote is not paid for again for `AI_EXCERPT_RETRY_DAYS` (90).
- **Scope.** Every citation of one to six sections, on pages read by the general reader; site-specific readers (Alabama, Alaska, Texas, NJ, site rules) keep their own text. For a citation of several sections, each section the code found on that page is located (one read each) and the spans are joined in order. If any is not located, the code's excerpt is kept, and the located ones are remembered. A section the code did not find on a page is not asked about, because on a source with several pages it is usually on another. It is recorded as `not_on_page`, so it is not counted as owed.
- **Switching reader is not a change in the law.** The proof carries `excerpt_method` (`code` or `AI_EXCERPT_METHOD`, now `ai_reader_v2`), and so does each stored verification. When the method differs, `recordScreenedSourceProof()` takes the new passage as the baseline quietly (`rebaselined` records the earlier key), so the first AI reading of every source raises no "changed" alerts. The one exception is a pending change the AI comparison judged `law_changed` or `uncertain`: that alert stays for a person. Between two AI readings, a real difference is still reported. `ai_reader_v2` marks the change from plain text to block text. Bump `AI_EXCERPT_METHOD` whenever the text the AI reads changes, so passages cut from the old text are re-recorded, not reported; leave `AI_EXCERPT_VERSION` alone unless the stored quotes themselves are no longer valid, because bumping it pays for every read again.
- **Spacing is not a change.** `compareSourceEvidenceText()` treats two passages whose words join into the same characters as cosmetic. "directors.A. A director" read as plain text and "directors. A. A director" read as block text split into different words, and these alone raised 79 false alerts.
- **A passage from another page is not compared.** Each verification records `excerpt_url`, the page its stored passage was read from (`verified_url` is where the source was proven at admission, and a re-baseline does not move it). When screening reads a different page, for example the source's public.law copy because the official site refused requests, the comparison waits while the baseline's page is still among the source's URLs. If the source no longer lists that page (repointed, link replaced), the current reading becomes the baseline. Older baselines with no `excerpt_url` are compared as before and gain one when a reading matches. A change alert records `current_url`, and accepting it (by a person or by the AI comparison) moves `excerpt_url` too.
- **Disagreements become test cases.** Each one is appended to `cache/reader_disagreements.jsonl` (kind, page, both openings and endings) for fixing the code's reader.
- **Cost and limits.** Every call goes through the run's spending ledger, and Process Selected Jurisdictions now opens one when screening is ticked. `sourceReadinessSummary()` reports `ai_reads_owed` (section reads) per state, and the estimate shows "Screening reads N cited sections for the first time with the AI excerpt reader (about $X, once)". All sources once is about \$20; afterwards screening is essentially free.
- **Switches.** `AI_EXCERPT_READER=off` in `.env` turns it off (on by default); `AI_EXCERPT_MODEL` picks the model (default `claude-haiku-5`). The test runner turns it off for every test it starts, and `ai_excerpt_test.php` turns it on with a scripted model.

Verified live on 2026-10-13: the problem sources in MI, SC, ME, WI, WV, MN and AK were each corrected on first read and re-found for free on the second. A real screening of South Carolina raised no false change alerts (17 baselines re-recorded quietly). It also exposed one source whose "ok" dated from an older reader (a 2016 Attorney General opinion that only quotes § 33-31-1601), which the current code reader correctly rejects.

Whole-estate rollout, 2026-10-13: three passes over 1,870 sources in four parallel workers cost \$31.44 in total (\$25.92 for the first read, \$5.52 to re-read after the block-text fix, \$0 for the third pass, which only re-baselined). Anchors: 1,298 located, 48 sections not on the page, 75 not found, 43 unverified (each retried after 90 days). California's official site (leginfo) refused every request that day (HTTP 403), so its 25 section reads are still owed and two incidents are open; they need no action and complete on the first screening after the block lifts. Afterwards no change alerts were open on sources in use, and 72 sources carried disputes for a person: Washington chapter index pages (14), condolaw.net handbook pages (11), sdlegislature.gov (8), Alabama bill PDFs, and secondary commentary pages. Change alerts on sources a person has rejected are still recorded but are not shown or counted anywhere, so any whole-estate count must skip `admission_status: rejected` the way `sourceReadinessSummary()` does. A count that included them reported 182 open alerts when there were 3.

**Disputed pages repair themselves where the state's own page proves out.** `officialUpgradeCandidates()` includes a source whose main page has an open dispute, as well as sources on secondary sites. The upgrade then builds the state's official page (contents list, then link pattern; with `search`, one bounded web search). `officialUpgradeRepairConfirmed()` keeps the move only if the new page screened ok and the AI reader found the section there. A page read by a site's own reader (Alabama, Alaska, Texas…) needs no AI confirmation. If the AI gave no answer (budget, failed call), nothing is recorded, so the move is tried again on the next run. `officialUpgradeWithOfficialFirst()` drops each disputed page rather than keeping it as an alternate, and records it in `replaced_urls` (url, replacement, reason quoting the AI's note). Undisputed secondary pages are still kept as alternates. Check Source Health's automatic fixes run this step whenever a state has an `ai_disputes_page` finding. First run, 2026-10-13, with no web search: 47 of 72 disputes replaced, for about \$1 of AI reads. Examples: Alabama 2017 bill PDFs replaced by the code sections; a 1998 Colorado session law replaced by the 2024 statutes; Maine Title 33 pages replaced by the Title 13-B sections; Washington and South Dakota chapter pages replaced by section pages. Six moves were refused because the AI did not find the section on the official page. The remaining 25 disputes have no buildable official page (Utah and Tennessee commentary, Arkansas, Connecticut, Illinois' hopb.co, Hawaii, Nevada, Pennsylvania, a New Hampshire PDF), or the official page is the disputed one.

**Bills and session laws are screened in two layers.** A bill reproduces the cited section word for word, so it passes the "is the section on the page" test while being the wrong authority.

1. *The code's first screen (free, every screening).* `looksLikeBillOrSessionLaw()` reads the address (`urlPathLooksLikeBill()`, including the decoded query string, because some legislatures serve documents through a script that takes the file path as a parameter) and the opening 2,000 characters of **both** the cited section's excerpt and the whole page. The whole page matters: the excerpt starts at the section heading, below the bill's banner. Arkansas's `FTPDocument?path=%2FBills%2F2001%2FPublic%2FSB421.pdf` passed both of the old checks, and the 2026-10-05 move to official pages then treated it as Arkansas's official page for §§ 18-13-110 and 18-13-116. The marker list is short on purpose. Run against all 814 distinct pages behind the estate's admitted sources on 2026-10-13, it flags 7 of the 10 known bill pages and no code page; the other 3 (an Iowa study bill converted one word to a line, a Pennsylvania session law, a Vermont House calendar) are left to the AI. Markers that looked reasonable were rejected by that same run: "Enrolled Bills" (West Virginia's menu), "House Calendar" and "Senate Calendar" (Kansas and Minnesota menus), and "Session Law" (Maine's navigation on every statute page). A verdict of `bill_not_statute` is not counted by the reader-incident guard (`READER_FLIP_STATUSES`): many sources of one site citing bills (Mississippi's 16 on HB 1554) is a fact about what they cite, not a reading fault. A code-detected bill is never sent to the AI, which therefore cannot turn it back into "ok".
2. *The AI excerpt reader (the thorough screen).* Its prompt's first instruction is to decide whether the page is the codified law or a legislative paper (bill, study bill, resolution, session law, amendment text with strikeouts, committee report, calendar or journal), and to answer `page_kind: "bill"`, `found: false` for any of these. If it says "bill", `found` is forced to false. Trial, 2026-10-13, 42 pages for \$0.69: all 10 known bills recognised (Alabama, Georgia, Connecticut ×2, New Mexico, Mississippi, Pennsylvania, Iowa, Vermont ×2), 31 of 31 code pages not called bills (including West Virginia, Kansas, Minnesota, Maine, Iowa, Michigan and Illinois pages), and one catch the code screen cannot make: Rhode Island's `law06464.htm`, a 2006 session law whose "AN ACT" is printed "A N A C T". The AI reads a page once per source and section (a "located" answer is reused for free), so only pages read since this prompt are screened by the bill instruction; re-reading the estate to apply it everywhere is `AI_EXCERPT_VERSION`'s job, at about \$25.

When either layer identifies a linked bill, source screening removes that URL whenever the source has at least one other link. A bill is never evidence of the law, so it is not kept on the chance that the other links prove no better: the remaining links are screened on their own and the source fails honestly if they do. If another link had already screened ok with stored proof for every cited section it is named as the validated alternate; otherwise the first remaining link is named, marked `validated: false`, and the card says it is not yet confirmed. The admitted source stays; the removed address, reason, and remaining link are recorded in `replaced_urls` (`kind: proposed_bill_removed`) and the audit log, and shown on the source card. When the bill was the page the screening verdict came from, the verdict is taken from the best result among the links that remain, never from the bill. A source whose only links are bills is deliberately left alone: with no link at all, the app would call it a general reference with nothing to screen (`no_url`) and stop reporting it, which would skip the steps below. It gets `bill_not_statute`, is offered the repoint to its official page where one can be built (as for a heading-only page), and otherwise is set aside by the next Check Source Health (`sourceIntegritySettleExhaustedSources()`, `admission_rejected_by = auto_bill`, restorable in one click), with no replacement search first: a bill is never the law, whatever a search finds. Until then the report shows it as `bill_only_source` ("Check Source Health sets it aside by itself") and "Next step" counts it as the check's work, not a person's. Its subjects then become gaps that "Search for missing sources" fills with the codified section, as it did for Mississippi's 16 bill citations, which were set aside by hand on 2026-10-13 because the earlier rule waited for a search that the automatic repair never ran for this finding.

**A page read without its section is set aside the same way.** A source whose page loads but does not show the cited section (`section_missing`, `heading_only`, `contents_listing`, `citation_list`, `repealed`: `sourceIntegrityPageLacksSectionStatuses()`) is first offered the free move to the state's own page for the section, where one can be built, during screening. Otherwise the next Check Source Health sets it aside (`admission_rejected_by = auto_exhausted`) with no replacement search first. Until then the report shows `page_lacks_section` ("Check Source Health sets it aside by itself"), and "Next step" counts it as the check's work. Its subjects become gaps that "Search for missing sources" fills, and that search may propose the same citation on a page that shows it, which revives the record. The record also returns by itself if its own page shows the section again. A source on a site with an open reading problem (reader_doctor.php) waits, because there the reader, not the page, may be at fault. An outage, or a site refusing automated access, is still never grounds for setting a source aside. Until 2026-10-14 the rule waited for a replacement search for every subject, which nothing ran, so the source stayed in use and a person was asked what to do: us/sc #10, an Attorney General opinion letter linked for § 33-31-1601 that quotes § 33-31-1602 instead. A generic AI disagreement or an uncertain bill status leaves the URL for human review. If the bill was the source's first listed page, the screening that removes it records no passage from the bill. Baselines read from the bill are attributed to it (`excerpt_url`), so the next screening replaces them quietly rather than reporting the codified wording as a change in the law. Any earlier `official_upgrade` result, which chose the bill, is cleared so a real official page can still be sought.

**Screening version.** 'Check Source Health' reads again only the pages that never passed or last passed more than 30 days ago, so an improvement to screening used to reach a source already marked ok only when it next fell due: on 2026-10-13 none of the 28 sources on bill pages was due for another month. Each screening now stamps the source with `link_screen_version`, the value of `screening_version` in config.php's `$source_validation_policy`, and a page that passed under an older number is due whatever its age (`_srcScreenedCurrently()` in the page, used by the health check and the batch run's links step). The per-link reuse rule follows it: a link after the first keeps its old result only when the source's stamp is current, otherwise a bill listed second or third would keep its old "ok" for as long as an earlier link passed (Alabama's SB 283, listed third). **Raise `screening_version` whenever screening can judge a page differently than before**, and describe the change in the comment beside it. Version 1 is the original screening (sources never stamped count as 0, so also older); 2 is the bill checks of 2026-10-13. The effect of a raise is that each state's next 'Check Source Health' re-reads all its pages once: free, apart from the AI reader's first read of a section (about 2 cents), and none of the estate is re-read until someone runs a check.

**Which sections a citation cites: the parser proposes, the AI reviews.** Screening and the AI excerpt reader look for "section X", and X comes from `citationParsedTokens()`, a set of patterns. Citations are written by an AI in whatever style it likes, so no set of patterns is complete, and on 2026-10-13 it failed in two ways, each found by a person noticing a flagged card: a style it could not read (Massachusetts "Mass. Gen. Laws ch. 183A, § 6": "no section number"), and numbers it read wrongly (Illinois's "765 ILCS 160", Virginia's "Chapter 23.1, Title 55.1", Kentucky's "KRS 381.785 to 381.801", Maryland's "§ 5-6B-01 et seq.", South Dakota's "ch. 43-15A": searched for as sections). Patching the parser state by state was not the answer. Each distinct citation is now shown to the AI once (`aiCitationTokensEnsure()`, called by `verifyCandidateContainsSection()`; about 0.05 cent, no page text) and its answer kept in `cache/ai_citation_tokens.json`; `citationVerificationTokens()` returns `citationMergeTokens()` of the two readings. An audit of the estate's 1,371 distinct citations (cost \$0.62) decided the rule: the readings agreed on 1,312 (95.7%), and in the 59 others the AI was **not** the better extractor (it shortens "47C-3-108" to "3-108", "34-36.1-3.08" to "3.08", "33-31-830" to "830", and qualifies Louisiana's "1141.21" as "9:1141.21") but an excellent **reviewer** (it left out every act number and range and found sections the parser missed). So the parser's numbers, in the form the page prints them, are kept where the AI confirms them (the same number, a part of it, or a longer form ending with it after a separator), dropped where it does not (an act's number or range, a chapter, a title, a section named only in passing), and the AI's own numbers are added when the parser had none for them. Where the AI found no section, the parser's numbers stand if the citation says it names one (§, "section", "sec.", or Illinois's "ILCS n/n") and are dropped if it does not ("765 ILCS 160 (...Act)" is the whole act). With the AI off or over budget, the parser stands alone, as before. A citation with no number and no section marker is not sent. Every disagreement is appended to `cache/citation_disagreements.jsonl` (parser, AI, what was used), so a blind spot in the parser becomes a test case instead of a flagged source, as `reader_disagreements.jsonl` does for page reading. The answer is trusted only as far as it can be checked: each number must be a plain section number that the citation itself contains (an invented number, the middle of a range, or text smuggled into the citation is dropped; subsection markers are trimmed), and the page must then show that section, as for any source. The audit's answers seeded the cache; citations over 400 characters, which the audit had truncated, are asked fresh at their next screening.

**Citations the parser cannot read.** The section a source is screened for comes from the code's parser (`citationParsedTokens()`), and the AI excerpt reader is asked to find only a section the parser named, so a citation in a style the parser did not know reached neither: on 2026-10-13 four Massachusetts sources written "Mass. Gen. Laws ch. 183A, § 6" were flagged `no_section_token` while their sections plainly existed (the default Massachusetts pattern knew "M.G.L." and "G.L." only; it now also reads "Mass. Gen. Laws [Ann.]" and "Massachusetts General Laws, chapter X, section Y"). The AI's review (above) now covers this for any style: `verifyCandidateContainsSection()` calls `aiCitationTokensEnsure()`, and the AI reads the citation once (about a tenth of a cent, no page text) and the answer is kept in `cache/ai_citation_tokens.json` by citation, from where `citationVerificationTokens()` returns it to every step that asks, including the AI excerpt reader and the cost estimate. The answer is trusted only as far as it can be checked: each section must be a plain section number that the citation itself contains (an invented number, the middle of a range, or text smuggled in the citation is dropped; subsection markers are trimmed), and the page must then show that section, as for any source. Nothing is kept when the AI was not asked or did not answer, so it is asked again; "no section" is kept for 90 days. A whole chapter or act is never sent. Nebraska's "76-1,100" shows that section numbers may contain commas; the check allows them.

The same parser fault hid in Illinois citations, found 2026-10-13 from a source "765 ILCS 160 (Illinois Common Interest Community Association Act)" shown as a landing page that had "no section" on it. The numbers in an act's own name ("765 ILCS 160": title 765, act 160) were read as sections, so for every Illinois citation the page, and the AI, were asked for "section 765" and "section 160" as well; the AI answered, correctly, that the page held sections 1-1 through 99-5 and no section 765. `citationParsedTokens()` now removes the act prefix first (`citationWithoutActPrefixes()`, the state's own `act_prefix` profile): "765 ILCS 160/1-35" is section 1-35, and "765 ILCS 160" alone is the whole act, which is checked only for loading. A small section written after the act number (`765 ILCS 605/12`) is not a number the parser reads, so `aiCitationNamesSection()` also accepts the "ILCS n/n" form and the AI fallback reads the 12. Only Illinois citations changed (20 of 1,793 sources). `aiExcerptOpenDisputes()` now counts a dispute only for a section the citation still names, so a dispute recorded about "765" does not outlive the parser fix, or an edit to the citation.

**Act matching and duplicate detection: measured, and left to the parser.** Two other consumers still read citations with the parser: the act matcher (`matchDeclaredRegimes()`) and the duplicate check (`sourceDuplicateConsolidationKey()`). The AI's answer also carries the `act` and `chapter` the citation names (`aiCitationRead()`; all 1,365 distinct citations were read on 2026-10-13 for \$0.28), and `audit_citation_structure.php` compares the two readings without changing anything. Act matching: the readings agreed on 1,365 of 1,371 citations; the AI never matched an act the parser missed, and in six Louisiana and New Jersey citations it matched none, because it splits "12:226" into act "12" and section "226", and the registry's rules are written for the colon form. Duplicates: the 22 pairs it would not merge were all the same provision, with the AI labelling the chapter ("Title 5, Subtitle 6B") or the act ("Md. Code, ...") differently from one record to the next. The AI's sections are stable; its act and chapter labels are not. So neither consumer uses them, and they are kept only as the cross-check: run `audit_citation_structure.php` again after a new state or a parser change, and promote the AI's reading only if the disagreements start to favour it. The one real fault the comparison found was in the parser: a citation with no section sign ("RCW 64.90.405", "C.R.S. 7-128-401 — General standards...") used its whole text as its authority, so the same provision cited with and without its title was never grouped. `sourceDuplicateConsolidationKey()` now takes the text before the section number as the authority, which groups 20 more sets of duplicates (Colorado, Kansas, Louisiana, Michigan, New Jersey, Nevada, Oregon, South Dakota, Washington) and merges nothing that was grouped before; the automatic repair step merges them like any other duplicate (audit event `sourceDuplicatesAutoMerged`), and the preview shows them first.

## Release Gate Checklist (Do Not Ship If Any Item Fails)

Use this checklist for PR review and release readiness. If any item fails, stop and fix before merge.

1. Taxonomy Integrity

+ Any new topic/subtopic key is added in [docs_factory/gendocs/legal_packages/manifest.json](../../gendocs/legal_packages/manifest.json).
+ No ad hoc keys are introduced only in content files.

2. Resolver and Fallback Integrity

+ Resolution order remains unchanged: jurisdiction -> `us/default` -> `global/default`.
+ Changes preserve author-layer precedence over system layer.
+ Missing local coverage still resolves safely through fallback.

3. Layer Safety

+ Intended write target is explicit (author layer vs system base).
+ No unintended writes to system base during author-mode workflows.

4. Insert Contract Integrity

+ Canonical insert behavior remains explicit and testable.
+ No hidden remapping that obscures which insert contract was requested or resolved.

5. Workflow Safety

+ Verification produces review records before write-back.
+ Apply step is still gated by explicit human accept/reject decisions.

6. Sources and Rules Metadata

+ Updated jurisdictions include valid `rules.json` metadata (version, effective date, sources).
+ Source citations/URLs are present where required by workflow.

7. Cache and State Coherency

+ Cache invalidation paths were considered for changed resolution/content behavior.
+ No stale-state behavior remains in UI summaries, review lists, or status banners.

8. Diagnostics and UX Consistency

+ Operator-facing status text matches actual resolver/review behavior.
+ Error and warning messages are actionable and non-contradictory.

9. Documentation Synchronization

+ Architecture or workflow contract changes are reflected in this Technical Guide.
+ Supporting docs do not contradict the canonical guidance here.

10. Validation Evidence

+ Maintainer provides concrete verification evidence in PR notes (commands run, key paths tested, representative before/after behavior).

11. Governing-Document Override Integrity

+ `php docs_factory/utilities/govdoc_override_health.php` exits 0.
+ No extraction path can persist content that fails the completeness contract in section 10.1.
+ No retry path reduces the output token budget below the attempt that preceded it.
+ Truncated runs are still excluded from calibration sampling.

12. Source Qualification Integrity

+ `php docs_factory/utilities/regime_registry.php --validate` exits 0.
+ `php docs_factory/tests/run_tests.php` exits 0. This runs `test_governs_topic_gate.php` — which covers the `governs_topic` gate (cases A/B) and `verify_topic_match` (cases C/D) — along with every other regression test, and must leave the working tree clean.
+ Any new source or `topic_discovery` field is added to `loadRulesJsonFromBase()` in the same change. Enforced by `source_field_whitelist_test.php` in item 12's suite run, which is the check to trust — this rule failed six times as a written reminder (section 11.8, item 3).
+ No qualified rediscovery has been run against a registry entry whose `verified` flag is still false.
+ Admission remains gated on `governs_topic`, and a `no` result is still recorded rather than discarded.
+ Every switch in `$source_discovery_policy` has a reader on the live path (section 11.10).
+ `verify_topic_match` still flags rather than rejects, and records `topic_match` on admitted sources (section 11.11).
+ Check-run invalidation clears the run header, not only the records, and `last_source_index` cannot survive a corpus change (section 11.13).

13. Source Health And Repair Integrity

+ `url_is_contents_page` remains in `sourceIntegrityFreeRepairableCodes()`, not `sourceIntegrityRepairableCodes()` — its fix does not depend on regime confirmation (section 12.3).
+ A new citation-level defect code is added to `sourceIntegrityCitationLevelCodes()` only if it is wrong for every subject the source covers; per-subject defects (like `act_not_recorded`) must not condemn the whole source (section 12.4).
+ Any new stored source field (e.g. `admission_rejected_reason`) survives a load/save round trip. Covered by the suite run in item 12; no separate manual check is needed.
+ A host added to `sourceContentFetchers()` is also covered by `sourceUrlUsesSpecializedContentFetcher()`, so a side-channel `ok` cannot be read as proof the stored link displays content (section 12.6).
+ A host added to `sourceContentFetchers()` has been confirmed to return OPERATIVE TEXT, not a heading or metadata record. Fetch one real section and read it; a citation-keyed endpoint that answers every request is not evidence it answers with law (section 12.11).
+ Any change to `excerptLooksHeadingOnly()` keeps its boilerplate patterns case-sensitive and site-anchored, and is followed by a read-only re-screen of the estate showing no source losing its `ok` (section 12.11).
+ Any change to `excerptLooksLikeCitationList()` keeps BOTH signals required and re-measures them against the stored passages, since either one alone flags sound law (section 12.12).
+ A jurisdiction added to `sourceOfficialUrlBuilders()` has had ONE real section fetched from the built pattern and READ. A site answering 200 for any section number is not evidence the pattern is right (section 12.13).
+ A new builder returns `''` for any citation it cannot place with confidence — an unmapped code, a missing section token — rather than defaulting to the jurisdiction's commonest code (section 12.13).
+ `repoint_to_official.php` keeps the previous URL as an alternate and rebaselines every source it moves; a repoint that skips either step trades a readable link for a worse one, or reports its own repair as a change in the law (sections 12.10, 12.13).
+ An inferred URL pattern is accepted only after a HELD-OUT pair rebuilds and verifies, and is recorded with `human_confirmed: false`. Validating on a pair used to build the template proves nothing (section 12.13).
+ Any change to `sourceCitationUrlTokens()` preserves `[code]`, `[head_padded]`, `[title]` and the two-character minimum, and is checked against the three known templates the learner must still recover (section 12.13).
+ A finding whose only repair depends on regime confirmation is deferred out of the counted "problems" list only after a real search has already been attempted for that jurisdiction, never merely because confirmation has not been tried yet (section 12.7).
+ Any new `setInterval` progress poll checks a stop flag immediately after its own `await`, not only via `clearInterval()`, before writing to the DOM (section 12.8).
+ A change to how a site is READ (a new endpoint, a corrected extractor) is followed by `rebaseline_after_fetcher_change.php`, so stored passages are re-recorded rather than reported as statutory amendments nobody made (section 12.10).
+ A new `legal_maint.php` action that writes a jurisdiction's files calls `requireJurisdictionRunLock()` right after its authentication and parameter checks, and a new action that must write `$_SESSION` is added to the `listJurisdictions` exception before the router's `session_write_close()`. Nothing fails without either: two tabs corrupt each other rarely, or a session write is silently dropped (section 12.25).
+ `$staleSecs` in `acquireJurisdictionRunLock()` remains above the longest client-side request cap (`absoluteTimeoutMs` in `_runSynthesisPass()`), or a run still in progress can have its lock reclaimed (section 12.25).
+ No `JSON.stringify()` output is embedded inside an `onclick="..."` attribute; call a function that reads its state instead (section 12.25).
+ A change to PDF extraction or to section anchoring is measured with `compare_pdf_readers.php` and a whole-estate `screen_source_links.php --dry-run`, each verdict change read before shipping (section 12.26).
+ A move away from a page the AI excerpt reader disputes is kept only with `officialUpgradeRepairConfirmed()`'s approval, and the disputed page goes to `replaced_urls`, never to the alternates (section 12.35).
+ `-` and `.` in a section number are never made interchangeable in a matching pattern; Unicode dashes are folded by `normalizeLegalTextWhitespace()` instead (section 12.26).
+ `audit_act_matching.php` reports no act whose match rule fails its own evidence citation for any jurisdiction you bootstrapped or hand-edited; prefixes that end at a chapter boundary keep their trailing dash (section 12.27).

## Companion References

* [docs_factory/tests/README.md](../../tests/README.md) — regression suite (`composer test`)
* [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)
* [docs/project-summary.md](../../Documentation/docs/project-summary.md)
* [Topic/Subtopic Taxonomy Guide](Topic_Subtopic_Taxonomy_Guide.md)
* [Verify Source Process Guide](Verify_Source_Process_Guide.md)
* [Composition Tier Implementation Guide](Composition_Tier_Implementation_Guide.md)
* [Utility Inventory](Utility_Inventory.md)
* [Architecture Diagrams](Architecture_Diagrams.md) (rendered images; editable `.drawio` sources in `diagrams/` at the template root)
