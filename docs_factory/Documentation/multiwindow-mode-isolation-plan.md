# Plan: Independent Normal and Author Windows

Status: Implemented. The design and release criteria below describe the coordinated
client/server change. Mode switches use a validated full-page navigation, rather
than an in-place rebuild, to prevent stale PHP-rendered paths and callbacks.
Unsaved editor prompts remain; unsaved profile changes require an explicit
discard confirmation before the reload.

## Goal

Allow the same signed-in user to operate normal mode in one window and author
mode in another, without either window changing the other's navigation, file
locations, profile selection, publication selection, or save/publish behavior.
Tabs receive the same isolation as windows. Login, permissions, and logout remain
shared intentionally.

## Confirmed causes and existing foundations

- [The main application](../../pages/profiler_form.php) reads mode from
  origin-wide localStorage. Activity routing reads that value at click time,
  while another window can retain its previous labels and theme.
- [Mode synchronization](../utilities/sync_author_mode.php) writes the shared PHP
  session. [Configuration helpers](../config.php) use that session value for
  themes, document/template directories, and include search paths.
- [File operations](../utilities/file_functions.php) already accept explicit
  mode flags, but persist them into the shared session.
- [Publishing](../utilities/convert_md.php) can fall back to the session's author
  mode even when a request explicitly specifies normal mode.
- [The publication interface](../../pages/publish.php) already has an
  explicit-mode FormData helper and some mode-specific selection storage.
  Reuse and consolidate those mechanisms instead of adding competing ones.
- Shared localStorage also holds working state such as the current document and
  test profile. Isolating only the mode flag would not fully isolate workflows.
- [The site landing page](../../index.php) is not the activity-chevron owner.
  Only update its application links if required to convey initial mode.

## Recommended architecture

### 1. Window-local working mode

Maintain one authoritative JavaScript mode value for the current page, persisted
in sessionStorage for that tab/window. All labels, chevrons, helpers, editor
operations, and publishing controls consume that value.

Use an explicit application-entry URL parameter for initial server rendering and
refresh consistency. Keep it synchronized with the window's selected mode.
Define precedence once: explicit entry mode, then this window's saved mode, then
normal mode. Reconcile saved mode before initializing mode-dependent activities.
An explicit author request must pass applicable server checks before activation.

A fresh application entry defaults to normal mode unless explicitly opened in
author mode. A duplicated tab may inherit its starting state, but subsequent
changes must be independent. Do not retain localStorage as a live mode authority.

### 2. Request-local server context

Resolve and validate mode once per request, before deriving paths or rendering
mode-dependent content. Both normal and author requests carry explicit context.
The resolved value is immutable for that request and is never written back as
the session's active mode.

Keep authenticated identity and author identity separate from working mode.
Switching one window to normal must not clear identity needed by an author
window. Mode selection does not grant privileges: preserve existing distinctions
between template editing, publishing approval, administration, and catalog access.
Derive authorized identities server-side, not from client-supplied IDs alone.

Extend the existing explicit-mode transport helper for application requests.
Cover FormData, JSON, GET requests, form submissions, downloads, previews, and
image URLs where their handlers depend on mode. Do not monkey-patch global fetch
or add mode indiscriminately to static resources or external URLs.

Reject invalid or conflicting mode declarations with an actionable error.
Missing context must not fall back to another window's mutable session mode.
Allow normal as the documented default for initial application entry; require
explicit context for mode-sensitive operations after migration.

### 3. Window-local working state

Move mutable workflow selections out of shared localStorage, using existing
sessionStorage patterns where available. Namespace state by authenticated account,
relevant association, and mode. Include current document/path, selected profile,
test profile, publication selection, and caches that influence subsequent actions.

Audit session-held workflow state too. Move request inputs out of shared session
fields where they can change another window's work. Leave genuine account
preferences and authentication shared. Do not attempt to support different
signed-in accounts within one browser session.

## Implementation sequence

### Phase 1: Inventory and regression baseline

Map every reader/writer of mode and mode-dependent working state. Include the
main entry point, configuration, editor, generation, publishing, catalogs, file
operations, cover endpoints, expression evaluation, package workflows, and logout.
Record each request's transport, permission checks, and path dependencies.

Before code changes, confirm the shared-scope architecture: profiler_form.php
loads config.php, generate.php, edit.php, publish.php, and publications.php.
Search those files and file_functions.php for prior implementations. Reuse
existing public helpers; avoid duplicate globals and load-order overrides.

Add focused regressions reproducing cross-window routing and backend mode
contamination. Capture baseline single-window normal and author workflows.

### Phase 2: Server context and identity separation

Implement a shared request-mode resolver integrated with configuration/bootstrap
early enough for all path and theme helpers. Migrate helpers and endpoint-local
session checks to the resolved context.

Remove request-driven session mode mutation in file operations. Eliminate
session fallback that overrides explicit normal mode during conversion. Update
cover, catalog, package, include, image, and privilege endpoints as identified
by the inventory. Preserve existing path validation and write guards.

Replace active-mode synchronization with request-local validation/bootstrap as
needed. Avoid retaining an endpoint that silently reports success without doing
its former work. Old callers must receive a clear reload/update instruction.

### Phase 3: Client mode and workflow state

Consolidate existing mode helpers around window-local state, migrate request
callers, and remove shared localStorage reads. Replace PHP-rendered mode
snapshots used after a mode switch with the current validated window context.

Retain unsaved-document prompts and confirmation dialogs. Commit a mode switch
only after validation succeeds; on failure retain the previous mode and display
the error. Cancel or invalidate stale loads, autosaves, and delayed callbacks so
responses from an earlier mode cannot overwrite the new workspace.

Migrate working-state keys without importing an unverified document/profile
selection into a different mode. Clear obsolete shared working keys safely.
Logout remains global and invalidates working state in every window.

### Phase 4: Coordinated rollout and documentation

Deploy server and client changes together. Use the existing asset-versioning
mechanism, or a small context-version check if needed, to make stale open pages
reload safely before performing mode-sensitive writes. Do not leave a mixed
deployment where some requests still rewrite the shared session mode.

Update the user guide and developer architecture notes. No database or document
storage migration is expected; preserve existing file locations and SVG formats.
If the inventory reveals a required schema change, review it before proceeding.

## Verification and release criteria

Use two pages in the SAME browser context, sharing cookies and localStorage.
Separate browser contexts would hide the original defect.

| Scenario | Required result |
|---|---|
| Normal A, author B; alternate all activity buttons | Each opens the activity matching its own visible label. |
| Switch B repeatedly while A works | A's mode, labels, working selections, and paths do not change. |
| Interleave file reads, saves, renames, and uploads | Every request uses its own authorized document/template root. |
| Explicit normal request after an author request | Normal root is used; no author-session fallback. |
| Save covers and edit Publication Properties in both modes | Correct library/publication destination and unchanged photo fidelity. |
| Generate/publish and evaluate expressions in both windows | Correct profile, include paths, assets, and output destination. |
| Delayed response arrives after a local mode switch | It cannot overwrite the new workspace or initiate a stale write. |
| Refresh, duplicate, reopen, or directly enter a page | Documented initial-mode rules hold without changing other windows. |
| Cancel a switch or fail validation | Previous mode and unsaved work remain intact; failures are visible. |
| Invalid, conflicting, missing, or unauthorized operation context | Explicit error; no silent cross-mode fallback or unauthorized write. |
| Logout or sign in as another account | Old working state cannot be restored under the new identity. |
| Two windows operate in the same mode | Document/profile selections remain independent. |

Add Node tests for mode helpers, request construction, state keys, and stale
response guards; PHP tests for context resolution, identity checks, and actual
path selection. Include requests that deliberately seed the legacy session with
the opposite mode, plus overlapping requests to expose shared-state dependence.
Run focused existing file, publication, expression, and cover regressions and
MAMP PHP syntax checks for changed PHP files.

Release only after every inventoried mode-sensitive request is migrated and
same-context browser tests pass. Do not ship a navigation-only intermediate fix.

## Scope boundaries

This is a coordinated workflow-isolation change, not a rewrite of the editor,
cover system, authentication system, or expression engine. It does not prevent
two windows from deliberately editing the same file; cross-window file conflict
detection is separate work. Other windows may still observe actual filesystem or
catalog changes, but must never adopt another window's active workspace.
