# Rollback Notes - 2026-08-01

## Recovery Source
Recovered from temp diff snapshots created during a prior interrupted session:

- /tmp/rollback_notes_app_user_guide.diff
- /tmp/rollback_notes_docs_readme.diff
- /tmp/rollback_notes_profiler.diff
- /tmp/rollback_notes_publish.diff

Current git working tree at recovery time:
- Only `.DS_Store` modified (`git status --short`)
- No tracked source file edits were present in working tree

## Intended (Unapplied) Changes Captured In Snapshots

### 1) docs_factory/Documentation/author_guide/App_User_Guide.md
- Fix relative links to Context Entries chapter + Technical Guide so they point to administrator guide location.
- Update nested conditional example from `has_pool` to `pools > 0` for consistency with available profile fields.

Snapshot file:
- /tmp/rollback_notes_app_user_guide.diff

### 2) docs_factory/Documentation/README.md
- Reframe documentation structure around publication buckets:
  - `author_guide/`
  - `administrator_guide/`
  - `internal/`
- Clarify that `AI_Jurisdiction_Context_Engine_Rollout/` is active operational data used by app code and should not be moved.
- Add a detailed "Publishing These Guides Through The App" section:
  - sync utility usage (`sync_guides_to_templates.php` + `--dry-run`)
  - mirror model and include behavior
  - stale/missing detection expectations
  - rationale for copy-vs-link model
  - brace neutralization behavior and fenced-code guidance

Snapshot file:
- /tmp/rollback_notes_docs_readme.diff

### 3) pages/profiler_form.php
- Add early bootstrap fallbacks for shared global helpers to reduce load-order race issues:
  - `window.isCurrentlyInAuthorMode`
  - `window.isAuthorMode`
  - `window.currentActiveActivity`
- Expose Logger globally (`window.Logger = window.Logger || Logger`).
- Harden assn ID extraction guard for `formsdata.setup.assn_ID.value`.
- Add standalone minimal bootstrap script block (defensive fallback if later script block errors).
- Keep global activity state synchronized in `updateButtonStates`.
- Add defensive checks around `window.app.$refs["theSection"]` in:
  - `sectionsVerify(...)`
  - `createReport(...)`

Snapshot file:
- /tmp/rollback_notes_profiler.diff

### 4) pages/publish.php
- Add guide sync staleness detection + one-click sync banner for publication:
  - `HOA_Directors_Survival_Kit`
- Add endpoint integration:
  - `GUIDE_SYNC_ENDPOINT = '/docs_factory/utilities/sync_guide_status.php'`
  - actions: `status`, `sync`
- Add per-template banner rendering and background check after publication row render.

Snapshot file:
- /tmp/rollback_notes_publish.diff

## Recovery Decision Point
No snapshot changes were applied to tracked files at recovery time. These notes preserve the exact intended patch set. Next step is either:

1. Re-apply selected snapshot diffs into working tree and validate syntax/runtime behavior.
2. Treat snapshots as design notes only and implement a revised patch deliberately.

## Suggested Re-apply Order
1. docs_factory/Documentation/README.md
2. docs_factory/Documentation/author_guide/App_User_Guide.md
3. pages/profiler_form.php
4. pages/publish.php

Then run validation checks appropriate to each file class (markdown links/content checks, PHP syntax checks, and UI behavior verification for publish/profile flows).
