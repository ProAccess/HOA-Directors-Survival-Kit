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

## Table Of Contents

### Part I: Orientation

1. App Purpose, Roles, and Workflow Model
2. Modes And Permissions (Normal mode and Author mode)

### Part II: Core Activities

3. Create Profile
4. Create Document Or Create Template
5. Edit Document Or Template
6. Publish And Output Management

### Part III: Legal Insert Operations

7. Legal Insert Fundamentals
8. Sources Workflow And Verification
9. Review, Accept, Reject, and Apply Suggested Changes

### Part IV: Reliability And Support

10. Troubleshooting And Recovery
11. Glossary

## Chapter 1: App Purpose, Roles, And Workflow Model

The Directors' Survival Kit is a profile-driven document system built for two parallel outcomes:

1. helping HOA leaders produce governance documents that are practical and consistent
2. helping authors and legal editors maintain reusable template content, including jurisdiction-sensitive legal insert material

Most users experience the app as a sequence of activities across tabs and pages. Under the surface, those activities share profile data, template content, expression evaluation, and publishing output paths.

At a practical level, the app supports two operational tracks:

1. Normal mode track: create profile, choose documents, edit, publish
2. Author mode track: create templates, test content, maintain legal inserts, and package publishing-ready template assets

The same person may move between both tracks depending on assignment. A board member may operate in Normal mode for document production, while the same person or an attorney may use Author mode for template and legal insert maintenance.

### Activities At A Glance

1. Create Profile
This captures association context used throughout templates and expression-based content.

2. Create Document Or Template
Users select a publication/template or create new template content depending on mode.

3. Edit
Users edit markdown content and expression-driven content. In author workflows, this includes legal insert-aware authoring.

4. Publish
Users produce deliverables in target formats.

5. Legal Insert Operations
Authors/operators maintain source citations, run verification checks, review suggested updates, and apply accepted insert changes.

### Why Legal Inserts Belong In This User Guide

Legal insert work is not an isolated side system. It is part of real template-authoring and document-quality workflows. Authors and attorneys often need to combine three tasks in one session:

1. edit template structure
2. adjust variables/functions and expression behavior
3. maintain legal insert content and source validity

Because these tasks overlap in audience and execution, legal insert workflows are integrated as chapters in this overall guide rather than maintained as a disconnected user manual.

## Chapter 2: Modes And Permissions

The app behavior changes based on mode and permission flags. Understanding this early avoids confusion when options appear or disappear between sessions or users.

### Normal Mode

Normal mode is intended for day-to-day document creation, editing, and publishing. It emphasizes operational simplicity and avoids exposing maintenance controls that are only relevant to template and legal subsystem governance.

### Author Mode

Author mode enables advanced workflows such as template development, legal insert operations, and other maintenance-oriented tooling.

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

## Legal Inserts Chapter Material

Legal inserts should be integrated as a chapter in this overall user guide, not maintained as an isolated standalone user manual.

Current chapter draft content is maintained at:

- [Legal Inserts User Guide Chapter Draft](./AI_Legal_Research_and_Language_Synthesis_and_Maintenance_System/Legal_Inserts_User_Guide.md)

That chapter should be merged into this guide once the app-wide chapter sequence is finalized.

## Template Function QA: ifThenElse

Use this quick checklist when validating `ifThenElse(cond1, value1, cond2, value2, ..., elseValue)` in templates.

### Core Behavior Checks

1. First true condition wins.
Example: `{ifThenElse(1 == 1, "A", 2 == 2, "B", "Z")}`
Expected: `A`

2. Second condition used when first is false.
Example: `{ifThenElse(1 == 2, "A", 2 == 2, "B", "Z")}`
Expected: `B`

3. Else value used when no condition matches.
Example: `{ifThenElse(1 == 2, "A", 2 == 3, "B", "Z")}`
Expected: `Z`

4. No else value returns empty string when no condition matches.
Example: `{ifThenElse(1 == 2, "A", 2 == 3, "B")}`
Expected: empty output

5. Optional single-pair form works.
Example: `{ifThenElse(num_homes > 0, "Has homes")}`
Expected: `Has homes` if true, empty if false

### HOA-Focused Examples

1. State branching:
`{ifThenElse(state_abbr == "CA", "Davis-Stirling", state_abbr == "FL", "Florida statutes", "state law")}`

2. Size tiering:
`{ifThenElse(num_homes >= 500, "Large", num_homes >= 150, "Medium", "Small")}`

3. Nested conditional:
`{ifThenElse(has_pool, ifThenElse(num_homes > 200, "Large pool community", "Pool community"), "No pool")}`

## Drafting Roadmap For Remaining Chapters

### Chapter 4: Create Document Or Create Template

Describe document/template selection, startup decisions, and when to branch into authoring workflows.

### Chapter 5: Edit Document Or Template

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

Create shared definitions for terms such as brief insert, full insert, fallback, author layer, system layer, pending, accepted, and applied.

## Relationship To Technical Documentation

User-facing workflows stay in this guide.

Implementation architecture, resolver behavior, endpoint contracts, cache/audit internals, and maintenance guidance for coders remain in:

- [AI Legal Research, Language Synthesis, and Maintenance Technical Guide](./AI_Legal_Research_and_Language_Synthesis_and_Maintenance_System/Technical_Guide.md)
