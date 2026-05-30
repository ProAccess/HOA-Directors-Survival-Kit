# AI Legal Research, Language Synthesis, and Maintenance Technical Guide

## Purpose

This guide is for maintainers, coders, and system architects. It explains how the legal inserts subsystem is structured, how it resolves content, how the maintenance workflow persists state, and what architectural rules matter when you change the code.

The aim is not merely to describe what exists. The aim is to preserve design intent so future changes remain coherent.

## Technical Writing Note

This guide intentionally uses a more technical treatment than the app user guide. It should prioritize implementation accuracy, architecture clarity, maintenance safety, and explicit system boundaries over conversational brevity.

## Scope And Depth

This guide has no hard length limit. It should be as detailed as required for effective maintenance, safe refactoring, and reliable onboarding of future coders.

## Table Of Contents

1. System Boundaries, Directory Layout, and Naming Model
2. Resolver Chain and Layer Resolution Behavior
3. Template Expression Integration and Function Surface
4. Source Maintenance Workflow and Check-Run Lifecycle
5. Review Decisions, Apply Pipeline, and State Transitions
6. Cache Design and Invalidation Rules
7. Audit Logging, Yearly Archival, and Retrieval Behavior
8. Permission Model and Safety Boundaries
9. Operational Diagnostics and Troubleshooting Patterns
10. Extension Points and Change Management Guidance

## System Role In The Application

The legal inserts subsystem gives templates access to jurisdiction-aware legal content through a controlled resolver chain. It also provides an operational maintenance surface for source review, AI-assisted change recommendation, human decision-making, cache control, and audit logging.

At a high level, the subsystem spans four concerns:

1. content storage and naming
2. runtime resolution and template access
3. maintenance workflows and operator tooling
4. persistence of review, cache, and audit state

## Architectural Principles

### Canonical Content Units

The subsystem uses two canonical content units: brief insert and full insert.

These are not cosmetic labels. They are the core authoring variants for legal content. A brief insert supports concise insertion into a larger narrative. A full insert supports fuller explanation, procedure, or authority.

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

The legal inserts subsystem includes three tightly coupled planes:

1. Content plane
Jurisdiction-scoped legal content files and metadata.

2. Runtime resolution plane
Resolver and template-function integration that selects and injects legal content by jurisdiction and variant.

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

### 1.4 Canonical Variant Naming

The subsystem uses two canonical content variants:

1. brief insert
2. full insert

This semantic pair should remain stable across UI labels, tooltips, metrics, and documentation. Any newly added maintenance feature should reuse these terms instead of introducing alternate labels for the same concept.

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
4. adding new terms for existing concepts (for example, relabeling variants inconsistently)

For maintainability, keep naming, layering, and state transitions explicit and consistent.

## Chapter 2: Resolver Chain And Layer Resolution Behavior

This chapter explains how runtime retrieval should behave when templates request legal insert content. It focuses on resolution order, layer precedence, and safe expectations when jurisdiction-local content is missing.

### 2.1 Resolver Inputs

At runtime, resolver behavior is driven by:

1. a jurisdiction key derived from profile context
2. a topic identifier in canonical taxonomy format
3. a variant request (`brief` or `full`)
4. active layer context (system baseline with optional author-layer overrides)

These inputs must be treated as a coherent set. Partial assumptions, such as resolving by topic without variant awareness, create subtle output drift.

### 2.2 Resolution Order

The expected order for legal insert resolution is:

1. specific jurisdiction content
2. `us/default`
3. `global/default`

This order preserves local legal specificity while still allowing resilient output generation for incomplete jurisdiction packages.

### 2.3 Layer Behavior

Layer behavior is intentionally asymmetric:

1. system layer defines shared baseline content
2. author layer can override for author-specific maintenance and testing workflows

Maintenance operations must preserve this separation. In particular, write paths should never silently collapse author-layer intent into system-layer files.

### 2.4 Variant Semantics During Resolution

`brief` and `full` are not interchangeable labels. They represent distinct authoring outcomes and should resolve independently.

A missing full insert does not imply the brief insert should be reused automatically unless a specific policy explicitly allows that fallback. Likewise, coverage and diagnostics should report variant availability separately.

### 2.5 Failure And Fallback Diagnostics

When output appears incorrect, resolver diagnosis should proceed in this order:

1. confirm requested jurisdiction key
2. confirm requested topic and variant
3. confirm layer context
4. inspect fallback traversal outcome
5. confirm that UI wording matches actual resolved variant

Most apparent resolver defects are traceability defects. Maintaining clear status surfaces and consistent terminology is therefore part of runtime reliability.

### 2.6 Maintenance Implications

Any change to resolver behavior should be evaluated against three invariants:

1. locality invariant: specific jurisdiction content wins when present
2. layer invariant: author and system writes remain distinct
3. variant invariant: brief insert and full insert remain explicit throughout retrieval and diagnostics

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

## Technical Guide Outline

The next sections should be drafted in this order after Chapter 2:

1. Template Expression Integration
2. Source Maintenance Workflow
3. Check Run Record Model
4. Accept/Reject/Apply Lifecycle
5. Cache Model And Invalidation Rules
6. Audit Log Model And Yearly Archive Retention
7. Permission Model And Safety Boundaries
8. Extension Points And Common Maintenance Tasks

## Companion References

- [docs_factory/gendocs/legal_packages/README.md](../../gendocs/legal_packages/README.md)
- [docs/project-summary.md](../../../docs/project-summary.md)
- [Utility Inventory](../AI_Legal_Inserts_Rollout/Utility_Inventory.md)
- [legal_packages_architecture.drawio](../Legal_Packages_Diagrams/legal_packages_architecture.drawio)
- [legal_packages_ai_review_workflow.drawio](../Legal_Packages_Diagrams/legal_packages_ai_review_workflow.drawio)
