<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/administrator_guide/Technical_Guide.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Jurisdiction Context Engine Technical Guide

> New to this system? Read [Start Here: How Jurisdiction Customization Works](Jurisdiction_Context_Orientation.md) first for plain-language orientation and a glossary of terms used below.

## Purpose

This guide is for maintainers, coders, and system architects. It explains how the Jurisdiction Context Engine is structured, how it resolves content, how the maintenance workflow persists state, and what architectural rules matter when you change the code.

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

The subsystem uses one canonical content unit: Context Entry.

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
- [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)
- [docs_factory/src/TemplateExpressionHandler.php](../../src/TemplateExpressionHandler.php)

2. Maintenance endpoint and persistence workflow
- [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)

3. Operator-facing maintenance UI
- [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

4. Package content and manifest references
- [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)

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

This chapter explains how runtime retrieval should behave when templates request Context Entry content. It focuses on resolution order, layer precedence, and safe expectations when jurisdiction-local content is missing.

### 2.1 Resolver Inputs

At runtime, resolver behavior is driven by:

1. a jurisdiction key derived from profile context
2. a topic identifier in canonical taxonomy format
3. an insert request (canonical insert model; legacy aliases may still appear at integration boundaries)
4. active layer context (system baseline with optional author-layer overrides)

These inputs must be treated as a coherent set. Partial assumptions, such as resolving by topic without insert-model awareness, create subtle output drift.

### 2.2 Resolution Order

The expected order for Context Entry resolution is:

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

| Role | Path | Visible in admin dialog |
|------|------|-------------------------|
| Base entry | `gendocs/legal_packages/jurisdictions/[jurisdiction]/[topic].md` | Yes, Topics tab |
| Association override | `userfiles/[assn_id]/Govdoc_Modified/[topic].md` | No |

When an override exists, `contextTopic()` returns it and never reaches the base entry.

This asymmetry is the single most important fact for diagnosis. The operator UI displays base entries only, so a corrupted override publishes defective content while the Topics tab still shows correct, complete text. Any investigation of wrong or missing legal content must compare the override against its base rather than inspecting the base alone.

Overrides are written only when extraction produces an actual modification. A topic that resolves as `unchanged` correctly leaves no override file, and resolution falls through to the base entry.

## Key Implementation Surfaces

### Resolver And Template Access

- [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)
- [docs_factory/src/TemplateExpressionHandler.php](../../src/TemplateExpressionHandler.php)

These files explain how templates obtain insert content, how fallback works, and how the legal-content functions are exposed to the evaluator.

### Maintenance Endpoint

- [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)

This file is the main implementation surface for:

1. source verification
2. review record loading and updates
3. accepted-change application
4. cache inspection and clearing
5. audit logging and archive maintenance

### Operator UI

- [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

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

- [docs_factory/gendocs/legal_packages/manifest.json](../../gendocs/legal_packages/manifest.json)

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

This chapter defines the contract for using Context Entries in any template, not only Directors Handbook.

### 4.1 Required Call Pattern

Templates must reference legal content using canonical key format:

1. `category/sub_key`
2. canonical insert contract (legacy alias handling is compatibility behavior, not primary architecture)

Resolver behavior and fallback semantics are implemented in:

- [docs_factory/src/LegalPackageResolver.php](../../src/LegalPackageResolver.php)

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
4. The issue can be handled with a source update, Context Entry parameter adjustment, or local override under an existing key.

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
2. Add its composition defaults to [docs_factory/gendocs/legal_packages/context_entry_catalog.json](../../gendocs/legal_packages/context_entry_catalog.json).
3. Regenerate queue and rollout artifacts.
4. Add baseline `global/default` content if appropriate.
5. Add `us/default` content only when genuine US-wide treatment is justified.
6. Add jurisdiction-specific overrides only where local authority materially differs.

### 5.2 Add Or Expand A Jurisdiction

1. Create or update `rules.json` with citation metadata for the jurisdiction.
2. Add only high-value local overrides first.
3. Leave non-critical keys to fallback until authority and drafting are complete.
4. Run source verification and review/apply workflow before promoting changes.

### 5.3 Enable Context Entries In A New Template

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

### 5.5 Admin UI Workflow: Regenerate Rollout Artifacts

**Location**: [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php) — Sources tab → Rollout Artifacts Management section.

**When to use**:
- After adding new topic/subtopic keys via the "Add Topic/Subtopic" modal.
- After creating new jurisdictions.
- Periodically after system-wide taxonomy or jurisdiction scope changes.

**Operator workflow**:

1. **Navigate to Rollout Artifacts Management**
   - Open admin → Sources tab.
   - Find the "Rollout Artifacts Management" card at the top (blue background).

2. **Choose batch size**
   - Select a profile: **Compact** (75) for detailed review, **Standard** (150) for balanced processing, **Large** (250) for fast throughput.
   - OR enter a custom size (25–5000) in the custom field. This overrides any selected profile.

3. **Regenerate Rollout Artifacts**
   - Click **"Regenerate Rollout"** button.
   - Wait for completion (typically seconds to ~30 seconds depending on scope).
   - Result shows: batch size, topic count, jurisdiction count, estimated queue rows and batches.
   - Green success banner confirms regeneration completed.

4. **Build Source Research Batches (optional, US-focused)**
   - After regeneration, optionally click **"Build Source Batches"**.
   - This creates `us_source_research_queue.csv` and batch slice files for iterative US source research.
   - Result shows: batch size, US row count, number of batches generated.

**Output artifacts** (regenerated in `docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/`):

- `jurisdiction_research_scope.csv` — jurisdictions and research status.
- `ai_research_queue.csv` — all topic × jurisdiction work items with composition guidance.
- `ai_research_batch_manifest.csv` — batch grouping and metadata.
- `us_source_research_queue.csv` — US-only source research rows (after "Build Source Batches").
- `us_source_research_batch_001.csv`, `batch_002.csv`, etc. — US source research batch slices.

**Audit trail**: Every regeneration is logged in the audit log with operator name, timestamp, batch size, and scope metrics.

**What happens under the hood**:
- Reads `manifest.json` for topic taxonomy.
- Reads `context_entry_catalog.json` for composition guidance.
- Reads `registry.json` for jurisdiction scope.
- Generates `jurisdiction_research_scope.csv` with all in-scope jurisdictions and fallback policies.
- Generates `ai_research_queue.csv` with all topic × jurisdiction work items, enriched with composition parameters.
- Sorts queue by priority (US/default first, then by jurisdiction, then by topic).
- Batches queue rows into `ai_research_batch_manifest.csv` for tracking and planning.

**Troubleshooting**:

- **"ai_research_queue.csv not found"** → Run "Regenerate Rollout" first before "Build Source Batches".
- **Batches look too large/small** → Adjust batch size profile or enter custom size and regenerate.
- **Results don't reflect recent changes** → Confirm that new topics/jurisdictions were actually saved to manifest/registry.

## Chapter 6: Source Maintenance And Review Lifecycle

This chapter formalizes maintenance workflow behavior.

1. Verification produces review records; it does not directly mutate canonical content.
2. Human decisions (accept/reject) gate write-back.
3. Apply step writes approved content into insert files.
4. Source verification timestamps and review artifacts are audit-relevant state.

Primary implementation:

- [docs_factory/utilities/legal_maint.php](../../utilities/legal_maint.php)
- [pages/admin_legal_packages.php](../../../pages/admin_legal_packages.php)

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
6. Confirm UI diagnostics match resolver output.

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

The gate sits inside `parseExtractionJsonResponse()`, which is the single choke point every AI path funnels through. Rejected extractions are never written and never cached; resolution falls back to the base entry, which remains complete and reviewed.

The rationale is asymmetry of harm. A missing section is visible and recoverable. A truncated section that reads as complete silently misstates legal authority to the directors relying on it.

Note that truncated overrides are frequently *longer* than their base entry, because extraction adds governing-document integration before being cut off. Length comparison alone is therefore insufficient; the ends-mid-sentence rule is what reliably detects them.

### 10.2 Partial Responses Are Never Salvaged

Earlier behavior attempted to recover content from truncated JSON. That path was removed. Truncated JSON implies truncated content by definition, so salvage can only ever produce a fragment while labelling it a success, and the result was then cached and persisted.

The downstream failure was severe. When truncation landed inside a `[expression`, the dangling brace caused the document expression scanner to treat the remainder of the document as one unterminated expression. This surfaced as an unclosed-expression error plus large numbers of phantom errors in unrelated files, including markdown image options and headings swallowed into the match.

`TemplateExpressionHandler::emitContextTopicContent()` retains a brace-balance guard as a final defense, because it is the single funnel through which every `contextTopic()` tier emits content.

### 10.3 Output Budget And Retry Policy

`max_tokens` is a cap, not a reservation. Billing is on tokens actually produced, so unused headroom is free while truncation destroys content. Budgets should therefore err high.

Two rules follow:

1. A retry after a truncation must request *more* output room than the attempt that truncated. Reducing the budget guarantees a second truncation.
2. A retry after a timeout should compact the *input* context, never the output budget. These are independent dimensions and must not be conflated.

Dense statutory prose runs near 1.6 bytes per token once section symbols, citations, and JSON escaping are counted, which is far below general-purpose estimates. Budgets are derived from `mb_strlen` of the base entry and clamped to a safe range.

### 10.4 Adaptive Calibration

Budgets and deadlines are learned from measured outcomes rather than fixed constants, so they track provider latency and model verbosity as those drift.

- Store: `gendocs/legal_packages/cache/extraction_calibration.json`, shared across associations because latency and verbosity are properties of the provider and model, not of any association.
- Bucketing: keyed by `provider|model`, so changing `AI_EXTRACTION_MODEL` or `AI_LEGAL_MODEL` starts a clean bucket instead of reusing stale ratios.
- Budget: p90 of observed tokens-per-base-character, with a safety factor.
- Deadline: p95 of observed duration, widening per attempt.
- Window: rolling 60 samples, with the top 5 percent trimmed before the percentile is taken.

Three properties are deliberate and must be preserved if this logic is changed:

1. **Percentiles, not averages.** Budgeting to an average truncates roughly half of all calls. The requirement is headroom, not central tendency.
2. **Trimming, not band filtering.** A trimmed percentile rejects a single aberrant run while still following a sustained shift. Median-absolute-deviation band filtering was tried and rejected because it treated legitimate regime changes as outliers and locked calibration to its initial samples.
3. **Truncated runs do not calibrate.** A truncated response reports the cap, not the need, so feeding it back would ratchet budgets upward without bound. The consequence is that the cold-start estimate must usually succeed; if every first attempt truncates, calibration can never bootstrap.

Writes hold an exclusive lock across the read-modify-write and publish by atomic rename, so concurrent extractions neither lose samples nor expose a partially written file to readers.

### 10.5 Failure Diagnostics

Extraction failures are self-describing. The error string carries `stop_reason`, output tokens against the requested cap, and raw response length, which distinguishes the two failure classes immediately:

| `stop_reason` | Meaning | Response |
|---------------|---------|----------|
| `max_tokens` | Output truncated | Budget is too small |
| `end_turn` | Complete but unparseable | Formatting or escaping defect |

The full raw response is written to `Govdoc_Modified/[topic].failure.txt` and cleared automatically on the next successful extraction of that topic. A head-and-tail excerpt is surfaced in the Test Topic/Subtopic dialog, and elapsed seconds are reported live during the run and on both success and failure.

Diagnose from these signals rather than inferring cause from symptoms. Elapsed time alone is misleading: a run that completes well inside the deadline has not timed out, whatever its duration.

### 10.6 Health Verification

```bash
php docs_factory/utilities/govdoc_override_health.php [--jurisdiction=us/ca] [assn_ID ...]
```

The utility applies the same completeness rules as the extraction gate to every stored override, reports each failure with its reason, and exits non-zero when any override looks incomplete, so it can gate a publish step.

Run it after any batch of extractions, before publishing for an association, and when investigating missing or truncated legal content. Remediate by re-extracting the reported topics through Create Documents, Test Topic/Subtopic, with force refresh enabled.

## Release Gate Checklist (Do Not Ship If Any Item Fails)

Use this checklist for PR review and release readiness. If any item fails, stop and fix before merge.

1. Taxonomy Integrity
	- Any new topic/subtopic key is added in [docs_factory/gendocs/legal_packages/manifest.json](../../gendocs/legal_packages/manifest.json).
	- No ad hoc keys are introduced only in content files.

2. Resolver and Fallback Integrity
	- Resolution order remains unchanged: jurisdiction -> `us/default` -> `global/default`.
	- Changes preserve author-layer precedence over system layer.
	- Missing local coverage still resolves safely through fallback.

3. Layer Safety
	- Intended write target is explicit (author layer vs system base).
	- No unintended writes to system base during author-mode workflows.

4. Insert Contract Integrity
	- Canonical insert behavior remains explicit and testable.
	- No hidden remapping that obscures which insert contract was requested or resolved.

5. Workflow Safety
	- Verification produces review records before write-back.
	- Apply step is still gated by explicit human accept/reject decisions.

6. Sources and Rules Metadata
	- Updated jurisdictions include valid `rules.json` metadata (version, effective date, sources).
	- Source citations/URLs are present where required by workflow.

7. Cache and State Coherency
	- Cache invalidation paths were considered for changed resolution/content behavior.
	- No stale-state behavior remains in UI summaries, review lists, or status banners.

8. Diagnostics and UX Consistency
	- Operator-facing status text matches actual resolver/review behavior.
	- Error and warning messages are actionable and non-contradictory.

9. Documentation Synchronization
	- Architecture or workflow contract changes are reflected in this Technical Guide.
	- Supporting docs do not contradict the canonical guidance here.

10. Validation Evidence
	- Maintainer provides concrete verification evidence in PR notes (commands run, key paths tested, representative before/after behavior).

11. Governing-Document Override Integrity
	- `php docs_factory/utilities/govdoc_override_health.php` exits 0.
	- No extraction path can persist content that fails the completeness contract in section 10.1.
	- No retry path reduces the output token budget below the attempt that preceded it.
	- Truncated runs are still excluded from calibration sampling.

## Companion References

- [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)
- [docs/project-summary.md](../../../docs/project-summary.md)
- [Topic/Subtopic Taxonomy Guide](Topic_Subtopic_Taxonomy_Guide.md)
- [Verify Source Process Guide](Verify_Source_Process_Guide.md)
- [Composition Tier Implementation Guide](Composition_Tier_Implementation_Guide.md)
- [Utility Inventory](Utility_Inventory.md)
- [legal_packages_architecture.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_architecture.drawio)
- [legal_packages_ai_review_workflow.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_ai_review_workflow.drawio)
