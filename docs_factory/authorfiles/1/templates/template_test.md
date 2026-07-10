# HOA Directors Survival Kit — Author's Guide

Although Cypress Point Lakes is a nonprofit mutual benefit *corporation*, it is important to understand that the Legislature intended associations like ours to operate much like a *mini-government*. California courts have described community associations as *quasi-governmental* entities — small, democratic bodies that perform many of the functions of a municipal government, complete with expectations of transparency and respect for members' free-speech rights.

This makes us very different from most *businesses*. The Legislature reinforced that difference through both the Corporations Code and the Davis-Stirling Common Interest Development Act (California Civil Code §4000 and following), which together govern how associations like ours must operate.

Here's a practical example. Many businesses tightly control information to protect the company's *image* with shareholders and the public. For a homeowners association, that kind of secrecy can cross a legal line. A board that imposes such restrictions may improperly limit members' rights to speak freely on community issues and may run afoul of the openness and transparency requirements built into the Davis-Stirling Act.

The same goes for how the board makes decisions. If directors decide matters by email, or otherwise deliberate on association business outside a properly noticed meeting, that can violate the Open Meeting Act — a requirement that ordinary businesses simply don't face. When in doubt, bring the discussion into a noticed meeting where members can observe; it protects both the board and the community.
# Directors' Survival Kit App User Guide

## Purpose

This guide is the main user-facing manual for the Directors' Survival Kit application.

It is written for people doing real work in the app: profile setup, document creation, template authoring, legal insert operations, editing, and publishing.

This guide is intended to be complete enough that a motivated volunteer leader, author, or attorney can use the application confidently without reading source code.

## Audience

This guide serves users who operate the app directly, including:

1. standard users creating and publishing HOA documents
2. authors creating and testing reusable templates
3. legal editors and attorneys reviewing legal insert behavior in author workflows

## Scope And Depth

This guide is intentionally not constrained to a short format. It should be as long as needed to be effective, readable, and practically useful. When a workflow is complex or high-risk, this guide should explain it in full.

## Chapter 1: App Purpose, Roles, And Workflow Model

The Directors' Survival Kit is a profile-driven document system built for two parallel outcomes:

1. helping HOA leaders produce governance documents that are practical and consistent
2. helping authors and legal editors maintain reusable template content, including jurisdiction-sensitive Context Entry material

Most users experience the app as a sequence of activities across tabs and pages. Under the surface, those activities share profile data, template content, expression evaluation, and publishing output paths.

At a practical level, the app supports two operational tracks:

1. Normal mode track: create profile, choose documents, edit, publish
2. Author mode track: create templates, test content, maintain Context Entries, and package publishing-ready template assets

The same person may move between both tracks depending on assignment. A board member may operate in Normal mode for document production, while the same person or an attorney may use Author mode for template and Context Entry maintenance.

### Activities At A Glance

1. Create Profile
This captures association context used throughout templates and expression-based content.

2. Create Document Or Template
Users select a publication/template or create new template content depending on mode.

3. Edit
Users edit markdown content and expression-driven content. In author workflows, this includes Context Entry-aware authoring.

4. Publish
Users produce deliverables in target formats.

5. Context Entry Operations
Authors/operators maintain source citations, run verification checks, review suggested updates, and apply accepted Context Entry changes.

### Why Context Entries Belong In This User Guide

Context Entry work is not an isolated side system. It is part of real template-authoring and document-quality workflows. Authors and attorneys often need to combine three tasks in one session:

1. edit template structure
2. adjust variables/functions and expression behavior
3. maintain Context Entry content and source validity

Because these tasks overlap in audience and execution, Jurisdiction Context Engine workflows are integrated as chapters in this overall guide rather than maintained as a disconnected user manual.

## Chapter 2: Modes And Permissions

The app behavior changes based on mode and permission flags. Understanding this early avoids confusion when options appear or disappear between sessions or users.

### Normal Mode

Normal mode is intended for day-to-day document creation, editing, and publishing. It emphasizes operational simplicity and avoids exposing maintenance controls that are only relevant to template and legal subsystem governance.

### Author Mode

Author mode enables advanced workflows such as template development, Context Entry operations, and other maintenance-oriented tooling.

Author mode is not just a visual preference. It changes available actions and expectations. For example, users may have access to legal insert maintenance interfaces and advanced content workflows that are hidden in Normal mode.

### Permission Layers

Even inside Author mode, specific actions remain permission-gated.

In practical terms:

1. Some users may maintain legal content but not system-level baseline content.
2. Some users may review and approve changes at author layer only.
3. Some users may have elevated rights for system-layer maintenance tasks.

When an action is unavailable, check mode and permission context before diagnosing the workflow as broken.

## Chapter 3: Create Profile

The profile is the foundation of document quality in this app. It is not a one-time formality. Profile values directly influence template outputs, expression-driven insertions, and publication quality.

### Why Profile Quality Matters

Profile data drives wording, conditions, variable substitutions, and jurisdiction-aware behavior in templates. A small profile error can cascade into many incorrect passages across generated documents.

For this reason, treat profile entry as controlled authoring work, not data entry cleanup for later.

### Recommended Profile Workflow

1. Complete required fields first, then complete high-impact optional fields.
2. Review profile values with a second pass before generating documents.
3. Regenerate or preview representative documents after significant profile updates.
4. Re-check any template output sections that rely on conditional expressions.

### Common Profile Mistakes

1. Entering placeholder values and forgetting to replace them before publication.
2. Treating profile values as static even when board structure or association facts change.
3. Assuming all output changes are template errors when profile values are actually the source.

### Profile Maintenance Discipline

Use a simple maintenance cadence:

1. validate profile before major publishing cycles
2. update profile after governance changes (board size, policy structures, association details)
3. re-test affected documents and templates after updates

This keeps template output dependable and reduces last-minute publish failures.

## Context Entries Chapter Material

Context Entries should be integrated as a chapter in this overall user guide, not maintained as an isolated standalone user manual.

Current chapter draft content is maintained at:

- [Context Entries User Guide Chapter Draft](./AI_Jurisdiction_Context_Engine/Context_Entries_User_Guide.md)

That chapter should be merged into this guide once the app-wide chapter sequence is finalized.

## Template Function QA: ifThenElse

Use this quick checklist when validating `ifThenElse(cond1, value1, cond2, value2, ..., elseValue)` in templates.

### Core Behavior Checks

1. First true condition wins.
Example: `A`
Expected: `A`

2. Second condition used when first is false.
Example: `B`
Expected: `B`

3. Else value used when no condition matches.
Example: `Z`
Expected: `Z`

4. No else value returns empty string when no condition matches.
Example: ``
Expected: empty output

5. Optional single-pair form works.
Example: `Has homes`
Expected: `Has homes` if true, empty if false

### HOA-Focused Examples

1. State branching:
`Davis-Stirling`

2. Size tiering:
`Medium`

3. Nested conditional:
`Large pool community`
### Chapter 6: Publish And Output Management

The Publish area is where you choose an output format, set document properties, configure optional features like a cover page, and produce your final file. The steps below walk through each part.

---

#### 6a. Choosing an Output Format

When you click Publish, you will see options to generate your document as a PDF, Word file, or HTML preview. Choose the format that matches your intended use:

- PDF — for sharing a final read-only document, printing, or binder inserts.
- Word (.docx) — for sharing a document that others may still need to edit or annotate.
- HTML — for a browser-viewable proof or online sharing.

The system processes your current document and profile together to produce the output. You do not need to set up anything special for most documents; the defaults work for standard use.

---

#### 6b. Adding a Cover Page (Normal Mode)

Your published document can include a cover page that fills the first page with a design image. This is optional, and you control it in Publication Properties.

**How to add or change a cover:**

1. In the Publish area, open Publication Properties.
2. Find the Cover section and make sure **Include cover** is checked. If it is unchecked, no cover will appear in your output even if one is saved.
3. Click **Select Cover**.
4. A panel opens showing available cover images. Click the thumbnail of the cover you want.
5. After clicking, look at the green status line just below the cover controls. It should now show the name of the file you chose, for example:
   - *Saved cover: cover-example-2.png*
6. If the status line does not update, try clicking the cover thumbnail again.
7. Click **Save Publication Properties** to save your choice.
8. Publish your document. The selected cover will appear as page 1.

> **Important:** Saving Publication Properties is required. If you select a cover and close the window without saving, your selection will not be remembered.

**If the wrong cover still appears in your output:**

1. Open Publication Properties.
2. Click Select Cover and click the correct thumbnail again.
3. Confirm the status line updates.
4. Save Publication Properties.
5. Publish again.

---

#### 6c. Adding a Cover Page (Author Mode)

Authors have the same cover selection ability as normal users, plus the ability to edit cover content and save updated versions for use in templates. The overall process is the same.

**How to add or change a cover in Author Mode:**

1. Make sure you are in Author Mode.
2. Open Publish and then Publication Properties.
3. In the Cover section, check **Include cover**.
4. Click **Select Cover**.
5. The panel shows two sections: covers already saved for this template (at the top), and shared cover designs you can draw from (below).
6. Click the thumbnail of the cover you want.
7. If you need to edit the cover design before using it, use the cover editing controls, make your changes, and then save the cover using the **Save Cover** button.
8. Confirm the green status line shows your intended cover file.
9. Click **Save Publication Properties**.
10. Publish and check that page 1 of the output is your intended cover.

> **Author tip:** After selecting or editing a cover, always confirm the status line before saving. This prevents accidentally publishing with an older cover design that was previously saved for the same template.

---

#### 6d. Cover Fallback: What Happens If No Cover Is Found

The system looks for a cover file in a specific order. If it cannot find a usable file at one level, it automatically tries the next. Understanding this order helps you know where to look if the wrong cover appears.

**In Normal Mode**, the system checks in this order:

1. The cover you selected and saved in Publication Properties for this specific document.
2. Cover files stored in the document's own cover folder:
   `docs_factory/userfiles/940437614505CPLAKE/documents/[Document_Name]/cover/`
3. Cover templates you have saved to your user library:
   `docs_factory/userfiles/940437614505CPLAKE/cover_templates/`
4. Shared global cover templates (last resort):
   `docs_factory/publications/cover_templates/`

**In Author Mode**, the system checks in this order:

1. The cover you selected and saved in Publication Properties for this specific template or document.
2. Cover files in the template's own cover folder (preferred location):
   `docs_factory/authorfiles/[author_ID]/templates/[Template_Name]/cover/`
3. Cover templates you have saved to your author template library:
   `docs_factory/authorfiles/[author_ID]/cover_templates/`
4. Shared global cover templates (last resort):
   `docs_factory/publications/cover_templates/`

**What this means in practice:**

- Keep the covers you want for a given document or template in the document/template's own `cover/` folder. That ensures the right cover is found first.
- If you have covers with similar names in multiple locations, the one found earliest in the order above wins, which can cause confusion.
- If no usable cover file is found at any level, no cover page is added, even if Include cover is checked.

**For full step-by-step detail and additional troubleshooting, see the standalone cover guides:**

- [Normal User Cover Guide](./Cover_System/Cover_User_Guide_Normal_Mode.md)
- [Author Mode Cover Guide](./Cover_System/Cover_User_Guide_Author_Mode.md)

---
## Drafting Roadmap For Remaining Chapters

### Chapter 4: Create Document Or Create Template

Describe document/template selection, startup decisions, and when to branch into authoring workflows.

### Chapter 6: Publish And Output Management

See above for the full content of this chapter, including cover page setup for normal and author modes with fallback level explanations.

### Chapter 7: Edit Document Or Template

Describe editing behavior, expression-driven content expectations, and collaboration-safe editing patterns.

### Chapter 6: Publish And Output Management

Describe format choices, validation expectations, and output troubleshooting patterns.

### Chapters 7-9: Legal Insert Operations

Integrate and refine the legal insert chapter draft material into three chapters:

1. fundamentals and insert semantics
2. source maintenance and verification
3. review/apply lifecycle and decision quality

### Chapter 10: Troubleshooting And Recovery

Consolidate user-facing issue diagnosis, safe reset steps, and escalation guidance.

### Chapter 11: Glossary

Create shared definitions for terms such as Context Entry, fallback, author layer, system layer, pending, accepted, and applied.

## Relationship To Technical Documentation

User-facing workflows stay in this guide.

Implementation architecture, resolver behavior, endpoint contracts, cache/audit internals, and maintenance guidance for coders remain in:

- [Jurisdiction Context Engine Technical Guide](./AI_Jurisdiction_Context_Engine/Technical_Guide.md)

# AI Phase 0 Operator Runbook

This runbook explains how to verify AI Phase 0 setup from the Legal Packages admin page.

## Purpose

Phase 0 confirms that:
- AI configuration is present
- provider/model metadata are visible in UI
- connection tests can be run by authorized users

No legal text updates or source rewrites occur in Phase 0.

## Preconditions

1. You are signed in.
2. Your account has access to Legal Packages admin.
3. Environment variables are set on the server (especially `ANTHROPIC_API_KEY`).

## Where To Check

1. Open Legal Packages Administration page.
2. Go to the **Sources** tab.
3. Find the **AI Phase 0 Status** panel.

## Expected Workflow

1. Click **Refresh Status**.
2. Verify panel displays:
   - provider
   - model
   - prompt version
   - soft budget threshold
   - configured/missing API key badge
3. Click **Test Connection**.
4. Confirm one of these outcomes:
   - **Connection OK** (success)
   - Friendly failure message (configuration/network/access issue)

## Friendly Message Behavior

User-facing messages intentionally avoid technical backend wording.
- Access limitations are shown as simple access messages.
- Connection failures are shown as generic connection guidance.
- Internal permission labels are not shown to lay users.

## Audit Trail

A connection test writes an audit event:
- `aiPhase0ConnectionTest`

Audit fields include:
- provider
- model
- prompt version
- result status
- HTTP status
- request ID (if available)

## Troubleshooting

If status shows **Missing API key**:
- Add `ANTHROPIC_API_KEY` in runtime environment.
- Restart/reload the PHP runtime host as needed.

If connection test fails repeatedly:
- Confirm outbound network access to `api.anthropic.com`.
- Verify `ANTHROPIC_API_BASE` and timeout values.
- Recheck API key validity and account limits.

If user cannot run connection test:
- Confirm account access settings in admin permissions.
- Use an authorized admin account to perform infrastructure tests.

## Next Phase

After Phase 0 passes, proceed to Phase 1 skeleton:
- run placeholder source checks
- retrieve check results
- dismiss check records

Actions exposed by backend endpoint:
- `runSourceValidityCheck`
- `getCheckResults`
- `dismissCheckResult`

# Cover Guide for Authors

This guide is for template authors working in Author Mode.

## What You Can Do in Author Mode
In Publication Properties, you can:
- Turn cover output on or off.
- Select which cover template to use.
- Edit the cover design and save updated cover assets.

## Author Workflow (Recommended)
1. Enter Author Mode.
2. Open Publish and then Publication Properties.
3. In Cover, check Include cover.
4. Click Select Cover.
5. Click the thumbnail for the cover you want.
6. If needed, edit/compose and save the cover.
7. Confirm the saved status line reflects your new cover file.
8. Save Publication Properties.
9. Publish and verify page 1.

## Important On-Screen Confirmation
After selecting a cover, confirm the saved status line in the Cover section updates to the newly selected file. If it still shows the old file, the old cover can still be published.

## How Cover Fallback Works in Author Mode
The system tries cover files in this order:
1. The cover currently selected in Publication Properties for this template/document.
2. Template-local cover folder (preferred):
   - docs_factory/authorfiles/[user_ID]/templates/[Template_Name]/cover/
3. Author cover template library:
   - docs_factory/authorfiles/[user_ID]/cover_templates/
4. Shared global cover templates (last fallback):
   - docs_factory/publications/cover_templates/

## Where Final Cover Files Should Live
For predictable results, keep final cover assets in the template-local cover folder:
- docs_factory/authorfiles/[user_ID]/templates/[Template_Name]/cover/

This reduces confusion when multiple versions of similarly named covers exist.

## If the Wrong Cover Is Published
1. Reopen Publication Properties.
2. Click Select Cover and choose the intended cover again.
3. Confirm the saved status line updates.
4. Save Publication Properties.
5. Publish again.
6. If needed, remove old cover variants from unused fallback folders to avoid accidental reuse.

# Context Entries User Guide Chapter Draft

## Placement Note

This document is chapter-draft content intended for inclusion in the overall app user guide:

- [Directors' Survival Kit App User Guide](../App_User_Guide.md)

It remains here temporarily so Context Entries material can be iterated without blocking app-wide guide assembly.

## Purpose

This chapter is for people who operate Jurisdiction Context Engine workflows in the app. That includes authors, legal editors, and system operators who maintain sources, run verification, review suggested changes, and apply approved Context Entry updates.

The goal is not to teach code. The goal is to help you make good decisions, understand what the system is doing, and move confidently from source review to approved Context Entry content.

## What The System Does

The Jurisdiction Context Engine stores reusable legal content in a structured library. Templates can then pull that content into published documents through a controlled fallback chain.

In plain terms, the system helps you do four things well:

1. Store legal guidance in one authoritative place.
2. Reuse that guidance across many documents and jurisdictions.
3. Verify source authority before accepting changes.
4. Keep an audit trail of what was reviewed, accepted, rejected, or applied.

## Core Concepts

### Context Entry

A Context Entry is the canonical legal content unit used by the Jurisdiction Context Engine.

Each Context Entry should be publication-ready and practical for volunteer directors. Keep language concise when possible, but include additional detail when clarity or compliance context requires it.

### Jurisdiction Layers

The system resolves legal content through a hierarchy.

1. Specific jurisdiction
2. `us/default`
3. `global/default`

That means a state- or province-specific Context Entry can override broader fallback guidance, while still allowing the system to produce useful output when a local Context Entry has not yet been written.

### Source Verification

Every jurisdiction package can hold multiple sources. Those sources should reflect the authority or best-practice basis for the Context Entry content in that jurisdiction.

The Sources tab lets you:

1. add and edit source entries
2. mark a source as manually verified
3. run source-by-source or jurisdiction-wide verification
4. review suggested Context Entry updates generated from verification findings

Important status behavior:

1. If verification produces one or more suggested updates, the source verification timestamp can be auto-stamped for that run.
2. If verification produces zero suggested updates, the source is not auto-marked verified.
3. In a zero-suggestion run, use `Mark as Verified` only after manual source review confirms the citation URL and authority text are valid for your workflow.
4. In the source card UI, session provenance badges clarify how a source reached verified state in the current session:
	- `Verified by AI` = verification run produced suggestions and auto-stamped verification.
	- `Verified manually` = operator clicked `Mark as Verified`.
5. Source cards also show an explicit verification-state badge:
	- `Not verified yet` (neutral blue)
	- `Timestamp only (no check result yet)` (neutral blue)
	- `Verified current` (green)
	- `Stale` (yellow)
	- `Overdue` (red)

### Suggested Changes

Verification does not automatically rewrite your legal content. Instead, it creates review records.

Each record may show:

1. no meaningful change recommended
2. a change recommended
3. an accepted or rejected decision
4. whether an accepted recommendation has been applied back to the insert files

## Recommended Workflow

### Routine Maintenance Workflow

Use this workflow when you are reviewing a jurisdiction package as part of normal upkeep.

1. Open the jurisdiction in Sources.
2. Confirm the source list is complete and current.
3. Run `Verify All Sources` when you want a full jurisdiction pass.
4. Use `Verify Source` when only one citation needs review.
5. Open the review results.
6. Review each recommended change carefully.
7. Accept, reject, or defer each recommendation.
8. Apply accepted changes back to Context Entry files.
9. Confirm timestamps, source review status, and audit entries.

### Fast Triage Workflow

Use this workflow when the AI check produced many suggestions and you want to sort them quickly.

1. Run verification.
2. Scan for records marked `Change recommended`.
3. Use confidence and max-change-size thresholds to auto-accept only the safest records.
4. Manually review anything that is legally sensitive, unusually large, or poorly sourced.
5. Apply accepted changes only after the accepted set looks coherent.

## Interpreting Common Status Signals

### Change Recommended

This means the system believes the insert should be updated. It does not mean the insert has already changed.

### Change Accepted

This means a human reviewer accepted the recommendation. The Context Entry file may still need to be updated through the apply step if it has not already been written back to disk.

### Verified

In the Sources workflow, verified means the source has been reviewed and its verification timestamp has been updated. It does not automatically mean every related Context Entry file changed.

Also note:

1. A run with zero suggested updates does not by itself set verified status.
2. Zero suggested updates can mean no matching insert files exist yet, or that the source URL is not directly extractable (for example, a gateway/index page).
3. A source with no verification date is shown as `Not verified yet` in neutral blue (not overdue red).
4. A source with a fresh verification timestamp but no persisted check result evidence is shown as `Timestamp only (no check result yet)`, not `Verified current`.

### Pending

Pending means the recommendation still needs a decision. It remains part of the active review queue.

## Chapter Draft Outline

The remaining sections of this chapter should be drafted next in this order:

1. Working In The Sources Tab
2. Reviewing Suggested Changes
3. Applying Accepted Changes Safely
4. Context Entry Authoring Guidelines
5. Understanding Fallback Content
6. Troubleshooting Common Operator Problems
7. Glossary Of Terms Used In The UI

## Companion References

- [AI Phase 0 Operator Runbook](../AI_Phase0_Operator_Runbook.md)
- [Jurisdiction Author/System Layers Diagram](../Jurisdiction_Author_System_Layers_Diagram.md)
- [Rollout Workflow](../AI_Jurisdiction_Context_Engine_Rollout/Rollout_Workflow.md)

# Jurisdiction Context Engine Technical Guide

## Purpose

This guide is for maintainers, coders, and system architects. It explains how the Jurisdiction Context Engine is structured, how it resolves content, how the maintenance workflow persists state, and what architectural rules matter when you change the code.

The aim is not merely to describe what exists. The aim is to preserve design intent so future changes remain coherent.

## Technical Writing Note

This guide intentionally uses a more technical treatment than the app user guide. It should prioritize implementation accuracy, architecture clarity, maintenance safety, and explicit system boundaries over conversational brevity.

## Scope And Depth

This guide has no hard length limit. It should be as detailed as required for effective maintenance, safe refactoring, and reliable onboarding of future coders.

## Table Of Contents

1. System Boundaries, Directory Layout, and Naming Model
2. Resolver Chain and Layer Resolution Behavior
3. Canonical Taxonomy and Coverage Model
4. Template Integration Contract
5. Safe Change Playbooks
6. Source Maintenance and Review Lifecycle
7. Data Persistence and State
8. Cache and Troubleshooting
9. Change Management and Anti-Patterns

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

1. specific jurisdiction content
2. `us/default`
3. `global/default`

This order preserves local legal specificity while still allowing resilient output generation for incomplete jurisdiction packages.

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
4. Check cache invalidation/state freshness.
5. Confirm UI diagnostics match resolver output.

Treat cache mismatch and stale state as first-class failure modes.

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

## Companion References

- [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)
- [docs/project-summary.md](../../../docs/project-summary.md)
- [Utility Inventory](../AI_Jurisdiction_Context_Engine_Rollout/Utility_Inventory.md)
- [legal_packages_architecture.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_architecture.drawio)
- [legal_packages_ai_review_workflow.drawio](../../Jurisdiction%20Context%20System%20Diagrams/legal_packages_ai_review_workflow.drawio)

# Jurisdiction and Author/System Layers - Quick Diagram

This one-page map is meant for new contributors. It separates two often-confused stacks:

- legal authority layers (what controls decisions), and
- author/system layers (where work is authored, tested, and published).

## Layer Diagram

```mermaid
flowchart TD
    subgraph A[Authority Stack - Highest to Lowest]
        A1[Federal law]
        A2[State statutes]
        A3[County and city ordinances]
        A4[Recorded HOA governing docs\nCC&Rs and Bylaws]
        A5[Board-adopted rules and standards]
        A6[Handbooks, policies, procedures]
        A1 --> A2 --> A3 --> A4 --> A5 --> A6
    end

    subgraph B[Author and System Stack - Draft to Delivery]
        B1[authorfiles\nAuthor working templates]
        B2[Test Publish\nAuthor mode validation and conversion]
        B3[publications/authors\nPublished template catalog source]
        B4[userfiles\nUser-instantiated copies and edits]
        B5[Final output\nDOCX, PDF, HTML exports]
        B1 --> B2 --> B3 --> B4 --> B5
    end

    B2 -.uses.-> C1[profiler_form.php\nmain entry point]
    B2 -.uses.-> C2[publish.php\npublish UI and properties]
    B2 -.calls.-> C3[convert_md.php\nR and Pandoc conversion]
```

## Object Notes

| Object | What it controls | Practical note |
| --- | --- | --- |
| Federal law | Highest-level legal constraints | Rarely HOA-specific, but always preempts lower layers. |
| State statutes | Core HOA operating law | Most day-to-day legal obligations come from here. |
| County/city ordinances | Local requirements | Can affect enforcement, safety, permits, and operations. |
| CC&Rs and Bylaws | Recorded contract and governance rules | Must align with higher law; board cannot ignore these. |
| Board rules/standards | Operational behavior and architecture standards | Must be reasonable, published, and consistently enforced. |
| Handbooks/policies | Implementation guidance | Useful and important, but subordinate to all higher layers. |
| authorfiles | Author drafting workspace | Where templates and support files are actively developed. |
| Test Publish | Validation and conversion test stage | Catches expression, YAML, and formatting issues before release. |
| publications/authors | Published template source | What users pull from when creating documents. |
| userfiles | User-owned document instances | User edits happen here; do not assume these are template sources. |
| convert_md.php | Conversion engine path | Handles RMarkdown/Pandoc execution and filter wiring. |

## Rule of Thumb

When in doubt:

1. Resolve legal conflicts using the Authority Stack (top-down).
2. Resolve file/source confusion using the Author/System Stack (left-to-right).

