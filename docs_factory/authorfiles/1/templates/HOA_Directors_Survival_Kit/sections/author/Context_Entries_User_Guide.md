<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/author_guide/Context_Entries_User_Guide.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

# Context Entries User Guide Chapter Draft

> New to this system? Read [Start Here: How Jurisdiction Customization Works](../administrator_guide/Jurisdiction_Context_Orientation.md) first for plain-language orientation and a glossary of terms used below.

## Placement Note

This document is chapter-draft content intended for inclusion in the overall app user guide:

* [Directors' Survival Kit App User Guide](./App_User_Guide.md)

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
  + `Verified by AI` = verification run produced suggestions and auto-stamped verification.
  + `Verified manually` = operator clicked `Mark as Verified`.
5. Source cards also show an explicit verification-state badge:
  + `Not verified yet` (neutral blue)
  + `Timestamp only (no check result yet)` (neutral blue)
  + `Verified current` (green)
  + `Stale` (yellow)
  + `Overdue` (red)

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

* [AI Phase 0 Operator Runbook](./AI_Phase0_Operator_Runbook.md)
* [Jurisdiction Author/System Layers Diagram](./appendices/Jurisdiction_Author_System_Layers.md)
* [Verify Source Process Guide](../administrator_guide/Verify_Source_Process_Guide.md)
* [Rollout Workflow](../administrator_guide/Rollout_Workflow.md)
