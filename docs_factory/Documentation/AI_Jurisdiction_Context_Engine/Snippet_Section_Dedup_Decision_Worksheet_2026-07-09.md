# Snippet/Section Dedup Decision Worksheet (2026-07-09)

Purpose: human-approved decisions before any destructive deduplication.

Instructions:
1. For each row, set `Decision` to one of:
   - `keep_full_delete_brief`
   - `keep_brief_delete_full`
   - `hold_manual_review`
2. Optional: add notes/rationale in `Decision Notes`.
3. After you finish, tell Copilot "apply approved dedupe decisions".

No files will be deleted until after your explicit approval.

## Decision Table

| # | Jurisdiction | Topic key stem | Brief file | Full file | Decision | Decision Notes |
|---|---|---|---|---|---|---|
| 1 | global/default | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/global/default/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/global/default/disclosure/annual_disclosure_full.md | keep_full_delete_brief | |
| 2 | global/default | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/global/default/enforcement/idrs_full.md | pending | |
| 3 | us/default | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/us/default/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/default/disclosure/annual_disclosure_full.md | pending | |
| 4 | us/default | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/default/enforcement/idrs_full.md | pending | |
| 5 | us/ca | disclosure/annual_disclosure | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/disclosure/annual_disclosure_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/disclosure/annual_disclosure_full.md | pending | |
| 6 | us/ca | enforcement/adrs | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/adrs_full.md | pending | |
| 7 | us/ca | enforcement/idrs | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_brief.md | docs_factory/gendocs/legal_packages/jurisdictions/us/ca/enforcement/idrs_full.md | pending | |

## Execution Gate

- Gate 1: You complete decisions in this worksheet.
- Gate 2: You explicitly approve execution.
- Gate 3: Copilot applies only non-pending/non-hold rows and returns an after-action report.

## After-Action Report Checklist (Copilot)

- List of files deleted.
- List of files retained.
- Rows skipped (pending/hold).
- Post-delete duplicate scan output.
- Syntax checks on touched PHP files (if any).
