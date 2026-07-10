# Snippet/Section Deprecation Inventory (2026-07-09)

Purpose: freeze a verified baseline before destructive cleanup.

## Duplicate same-key variant pairs (system legal packages)

Canonical candidate rule for review: keep one Context Entry per topic key per jurisdiction.

| Jurisdiction key | Topic stem | brief file | full file |
|---|---|---|---|
| global/default | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/global/default/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/global/default/disclosure/annual_disclosure_full.md |
| global/default | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_full.md |
| us/default | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/us/default/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/default/disclosure/annual_disclosure_full.md |
| us/default | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_full.md |
| us/ca | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/disclosure/annual_disclosure_full.md |
| us/ca | enforcement/adrs | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_full.md |
| us/ca | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_full.md |

Total duplicate pairs found: 7.

## Remaining code references (implementation inventory)

### Compatibility or internal model references
- docs_factory/utilities/legal_maint.php
  - API header comments still say snippet/section.
  - `getCoverageMatrix` still exposes `cells[jKey] = { snippet, section }` for legacy matrix code path.
  - `buildDependencyIndex` still tracks `snippet_refs` and `section_refs` counters (internal metrics).
- pages/admin_legal_packages.php
  - Some counters still sum `snippet_refs + section_refs` (displayed as Context Entries).

### Canonical runtime references (do not remove without migration)
- docs_factory/src/TemplateExpressionHandler.php
  - `insertBrief` and `insertFull` wrappers are active compatibility API around legal resolver.
- pages/profiler_form.php
  - JS fallback wrappers for `insertBrief` / `insertFull` are present.

## Recommended cleanup sequence
1. UI wording/comments cleanup first (no data loss).
2. Duplicate file decision per pair (keep one; avoid key proliferation unless semantically distinct).
3. Data-file dedupe (with before/after report).
4. Backend compatibility simplification only after production template verification.
