L# Jurisdiction Transformer Migration Plan

## Purpose
Migrate the legal insert system away from the brief/full split toward one unified insert concept, with the user-facing shorthand **Transformer** and the fuller phrase **Jurisdiction Transformer** where space allows.

This plan assumes the current system has only a small number of full inserts and that they do not meaningfully differ from briefs in a way that justifies a permanent separate user model.

## Naming Policy
- **Primary user-facing term:** Jurisdiction Transformer
- **Short UI abbreviation:** Transformer
- **Internal technical concept:** insert
- **Legacy terms to retire from UI:** brief insert, full insert
- **Legacy terms to retain temporarily in code paths:** brief/full only as compatibility shims during migration

## Migration Goals
1. Remove the user-facing need to choose between brief and full inserts.
2. Preserve content quality and legal usefulness.
3. Keep existing templates working during a transition window.
4. Make the new terminology understandable to authorized admins through tooltips and explanatory text.
5. Keep the implementation safe, reversible, and parity-checked.

## Phase 1: Inventory and Freeze
1. Inventory all brief/full files and call sites.
2. Identify every template, resolver, UI label, AI prompt, and doc reference that depends on brief/full terminology.
3. Freeze the naming model for the migration window so the codebase does not drift.
4. Add compatibility comments and deprecation notes where needed.

## Phase 2: Unified API
1. Introduce a canonical insert variant for templates.
2. Preserve brief/full as compatibility aliases only.
3. Update resolvers to prefer the unified insert path.
4. Keep fallback behavior intact so old content continues to render.

## Phase 3: Content Migration
1. Convert the small number of remaining full inserts into the unified insert model.
2. Where a longer passage is needed, move that content into include()-based support files instead of a separate full-insert branch.
3. Keep legacy files in place for one compatibility release if necessary.
4. Add parity checks to ensure no content loss.

## Phase 4: UI and Tooling
1. Remove the brief/full choice from admin workflows.
2. Replace it with Transformer terminology in table columns, menus, and tooltips.
3. Keep explanatory text visible to admins so the term is not cryptic.
4. Keep normal-user experiences unchanged except where generated output naturally benefits.

## Phase 5: Documentation and Onboarding
1. Update rollout docs, user guides, and tooltips.
2. Explain that a Transformer turns general legal text into jurisdiction-specific guidance.
3. Clarify that the feature is admin-oriented and meant to produce practical, customized HOA content.
4. Retire brief/full terminology from user-facing docs except for compatibility references.

## Acceptance Criteria
- No admin UI depends on choosing brief versus full.
- Remaining content is represented as one insert concept.
- Legacy templates continue to work during transition.
- Tooltips explain Transformer clearly to authorized admins.
- Parity checks confirm no meaningful content regression.

## Rollback Strategy
- Keep resolver compatibility until parity checks pass.
- Keep the old file names temporarily where needed.
- Maintain a clear mapping from old brief/full references to the unified insert model.
- Do not delete legacy files until the new model is stable.

## Next Implementation Step
Inventory the current code paths and file naming conventions, then begin refactoring the resolver and admin UI in small, testable slices.

## Current Full-Insert Inventory
The present repository contains 10 `*_full.md` files that are the first candidates for conversion or aliasing under the unified model:

1. [docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_full.md](../../../gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_full.md)
2. [docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/adrs_full.md](../../../gendocs/legal_packages/jurisdictions/global/default/enforcement/adrs_full.md)
3. [docs_factory/gendocs/legal_packages/jurisdictions/global/default/disclosures/annual_disclosure_full.md](../../../gendocs/legal_packages/jurisdictions/global/default/disclosures/annual_disclosure_full.md)
4. [docs_factory/gendocs/legal_packages/jurisdictions/us/default/disclosures/annual_disclosure_full.md](../../../gendocs/legal_packages/jurisdictions/us/default/disclosures/annual_disclosure_full.md)
5. [docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_full.md](../../../gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_full.md)
6. [docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/adrs_full.md](../../../gendocs/legal_packages/jurisdictions/us/default/enforcement/adrs_full.md)
7. [docs_factory/gendocs/legal_packages/jurisdictions/us/ca/corp_structure/quasi_government_full.md](../../../gendocs/legal_packages/jurisdictions/us/ca/corp_structure/quasi_government_full.md)
8. [docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_full.md](../../../gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_full.md)
9. [docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_full.md](../../../gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_full.md)
10. [docs_factory/gendocs/legal_packages/jurisdictions/us/ca/disclosures/annual_disclosure_full.md](../../../gendocs/legal_packages/jurisdictions/us/ca/disclosures/annual_disclosure_full.md)

These files should be reviewed in the first content migration pass to determine whether each becomes a true insert, a compatibility alias, or a longer include-based section.
