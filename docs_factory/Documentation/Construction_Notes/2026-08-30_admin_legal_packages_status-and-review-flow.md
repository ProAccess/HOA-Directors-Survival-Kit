# Admin Legal Packages: Status and Review Flow Updates (2026-08-30)

## Scope
This note summarizes UX and status-logic refinements made to Sources/Review behavior in the Legal Packages admin interface.

Primary files:
- `pages/admin_legal_packages.php`
- `docs_factory/utilities/legal_maint.php`
- `docs_factory/config.php`

## Key Outcomes
- Source verification and review actions are clearer and less misleading.
- Review/approval controls are confined to Topics-tab workflows.
- "Current" status no longer depends on Stamp Author Reviewed.
- Review table now refreshes when its tab is opened, reducing stale-state confusion.

## UI/UX Changes
- Clarified Sources-tab wording to distinguish relevance checks from language drafting.
- Updated source-level action copy:
  - "Verify source relevance"
  - "Mark reviewed (manual)" / "Marked reviewed"
- Updated provenance wording:
  - "Relevance checked by AI"
  - "Reviewed manually"
- Moved Working jurisdiction selector above Language Synthesis panel in Topics.
- Added Review-table status info hint clarifying that stamps are optional.
- Added Review-table "Last refreshed" indicator with in-progress/success/failure text.

## Behavioral Changes
- In Sources row-hosted results panels, removed review/accept/apply controls; these remain in Topics review hosts.
- Added explicit `type="button"` to source action controls to prevent unintended form-submit navigation.
- Preserved page scroll position when manually marking a source reviewed.
- Same-day verification handling:
  - Disable redundant verify/manual-mark actions when already verified today.
  - Re-enable by editing source metadata (which clears verification stamps).

## Status Logic Changes
- Added configurable source review schedule policy in config:
  - anchor month/day
  - window start month/day
  - post-anchor grace days
  - auto-set-next-review flag
- Verification now auto-sets `next_review_due` according to configured policy.
- `getReviewStatus` now derives effective `last_verified` from source timestamps when top-level `last_verified` is missing.
- When `next_review_due` is missing, status logic infers it from effective verification date and schedule policy.

## Why This Matters
Previously, users could conclude that "Stamp Author Reviewed" was required to get "Current" in Review status. After these changes, source verification itself can drive status updates; stamps remain administrative/audit conveniences.

## Follow-Up Watch Items
- Confirm status remains correct when switching Review layer between system and author.
- Consider adding a small "data source" note per row (explicit due date vs inferred due date).
- Keep Sources-tab and Topics-tab responsibility boundaries strict to avoid workflow ambiguity.
