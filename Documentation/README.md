# Documentation Index

This folder holds the project's engineering documentation: developer references,
schemas, pilot findings, research data, and the approved PDFs served by the app's
**Documentation** menu. Guidance for users, authors, administrators, and operators
is not kept here. It lives in the printable guides described below, which the app
publishes with its own publishing pipeline.

## Printable guides

The Users Guide, Authors Guide, and Administrators Guide are built from the
[HOA_Directors_Survival_Kit author template](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/).
That folder is their single source of truth; edit chapters there, never in a
published copy.

| Guide | Audience | Master file | Chapter folder |
| --- | --- | --- | --- |
| Users Guide | Everyone | [Users Guide.md](<../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Users Guide.md>) | [sections/user/](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/user/) |
| Authors Guide | Approved authors | [Authors Guide.md](<../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Authors Guide.md>) | [sections/author/](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/) |
| Administrators Guide | Site administrators | [Administrators Guide.md](<../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Administrators Guide.md>) | [sections/admin/](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/) |

Each master file lists its chapters in reading order, and a guide may include
chapters from another guide's folder. See "The Published Guides" below for how
the masters are assembled.

There are two kinds of printable copies:

* **Latest Test Publish output** — PDF, Word, and HTML files written next to each
  master file in the
  [template folder](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/).
  These are generated snapshots and may be newer than the approved copies.
* **Approved copies served to readers** — [Downloads/](Downloads/) holds the PDFs
  opened from the app's **Documentation** menu. Access is enforced by
  `pages/documentation_download.php` (Users Guide: everyone; Authors Guide:
  approved authors; Administrators Guide: administrators), and direct web requests
  to the folder are denied. Publishing a guide does not update this copy: copy the
  reviewed PDF here under its guide name and deploy, as described in the
  [Server Deployment Guide](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Guide.md).

## Contents of this folder

* **README.md** (this file) — Developer reference for application features,
  publishing internals, and the guide-assembly rules below.
* **[Downloads/](Downloads/)** — Approved guide PDFs served by the Documentation
  menu (see above). Keep its `.htaccess` file in place.
* **[AI_Jurisdiction_Context_Engine_Rollout/](AI_Jurisdiction_Context_Engine_Rollout/)**
  — Developer workbench **data** for the Jurisdiction Context Engine: research
  queues, batch manifests, prompt packs, source registers, and verification
  reports. `legal_maint.php` and several CLI utilities in `docs_factory/utilities/`
  read and write this path; update them if it moves.
* **[Template_Expression_QA/](Template_Expression_QA/)** — Regression fixtures for
  template expression evaluation (for example, `ifThenElse`).
* **[Project summary/](<Project summary/>)** — Project overview (Markdown and Word)
  with its architecture diagrams.
* **[Publication_Manifest_Schema.md](Publication_Manifest_Schema.md)** — Publication
  manifest and YAML metadata schema.
* **[AI_Review_Log_Schema.json](AI_Review_Log_Schema.json)** — JSON Schema for AI
  review records.
* **[Publication_Retirement.md](Publication_Retirement.md)** — Retiring catalog
  packages.
* **[SMTP_Operations.md](SMTP_Operations.md)** — Production email relay.
* **[AI_Usage_Audit.md](AI_Usage_Audit.md)** — AI usage and estimated-cost records.
* **[AI_Environment_Variables_Migration_Note.md](AI_Environment_Variables_Migration_Note.md)**
  — Provider-neutral AI environment variable names.
* **[Handbook_Financial_Examples.md](Handbook_Financial_Examples.md)** — Maintaining
  the Directors Handbook's financial example tables.
* **[makeup.md](makeup.md)** — The Markdown Makeup Lua filter.
* **[Inline_Symbols_Word_Pilot.md](Inline_Symbols_Word_Pilot.md)** — Inline ballot
  symbols across Word, PDF, HTML, and editor preview.
* **[AI_Reader_Pilot_2026-10-13.md](AI_Reader_Pilot_2026-10-13.md)** and
  **[State_Portal_Map_Pilot_2026-05-30.md](State_Portal_Map_Pilot_2026-05-30.md)**
  — Dated pilot findings.
* **[attributions.md](attributions.md)** — Maintainers' tabular inventory of
  third-party software. The publication-ready notice is the Users Guide chapter
  [Third_Party_Software_Attributions.md](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/user/Third_Party_Software_Attributions.md).

Internal working notes are archived outside version control in
`Documentation-Private/` on the development machine.

## Local and live catalog publishing

The Site Administration Dashboard names catalog publications by their matching
distributed manifest Label, falling back to the Markdown entry filename without
its extension and with underscores/hyphens shown as spaces. Legacy entries
without a publication key can match by entry filename. Companion items use their
special label and description where available; subtitles with unevaluated
expressions are hidden. The template folder and entry file remain visible.
This display does not rename files or alter document metadata.

Administrators can drag rows or use the arrow buttons to reorder publications
and companion items separately. Dragging near the window's top or bottom scrolls
the page. Each move saves automatically; Shown and
Featured checkboxes also save immediately, independently of one another. A
failed save restores the checkbox and reports the error. New entries follow
the saved order alphabetically. Apply
`0011_catalog_display_order.sql` and `0012_initialize_catalog_display_order.sql`
with `php migrate.php apply` before deploying this feature. The second migration
preserves the existing featured-first order using stored titles.
An open administration dashboard checks for catalog changes every 15 seconds
and on return to the tab. It refreshes when there are no unsaved dashboard edits,
open dialogs, active drag operations, or pending dashboard requests or jobs;
otherwise it shows a warning until it is safe to refresh.

Catalog titles and subtitles can contain template expressions longer than 255
bytes. Migration `0010_expand_publication_title_subtitle.sql` widens both
columns to `TEXT` without truncating existing values; run `php migrate.php apply`
on each database before submitting publications that use longer expressions.
New catalog entries still need a title and description to be enabled.

The official administrator instructions are in the
[Server Deployment Guide](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Guide.md).
One-time setup, recovery, retention and regression checks are in its companion
[Server Deployment Technical Reference](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Technical_Reference.md#live-catalog-publishing).

## Abandoned test fixtures

Daily housekeeping also removes project-root directories matching
`.catalog-freeze-` or `.catalog-submit-` followed by 12 lowercase hexadecimal
characters, or `.package-manifest-` followed by 16. It requires at least 24 hours
since the newest modification anywhere in the directory and skips active test
locks and root symbolic links. Links inside expired fixtures are unlinked, never
followed. Removal failures fail housekeeping explicitly.

The tests still remove their fixtures immediately on completion. This retention
is a safety net for interrupted runs, including on developer machines; it does
not change retention of test-published documents. Production already schedules
housekeeping daily. On a developer machine, run
`php docs_factory/utilities/housekeeping.php` or schedule it locally to obtain
periodic cleanup. Run `php docs_factory/tests/housekeeping_test.php` for coverage.

The local macOS development machine uses
`~/Library/LaunchAgents/org.hoakit.housekeeping.plist` to run daily at noon
and when the agent loads at login. It runs MAMP PHP in the project directory with
`APP_ENV=development`; output and errors go to
`~/Library/Logs/HOAKit/housekeeping.log` and `housekeeping-error.log`.
The user must be logged in. Each run first waits up to 10 minutes for MAMP's
database, which may still be starting when the agent loads at login, and fails if
it never becomes available. Update the agent's paths when moving the checkout or upgrading MAMP PHP.
Local private retirement storage is configured in `.env` and the agent as
`~/Library/Application Support/HOAKit/retirements`, outside the website with
directory permissions `0700`.

On macOS in `APP_ENV=development`, an administrator opening an Author Mode
window is prompted
when the schedule is missing, its PHP/checkout paths are stale, or protected storage
is missing. A failed last run alone is not prompted, because the healthy schedule
retries at noon and at the next login; it is noted in the browser console with the
error log location. **Not now** makes no changes.
Normal Mode never shows this developer housekeeping prompt, even for an administrator.
**Install and verify** recreates protected storage and the daily noon LaunchAgent,
then waits up to two minutes for the first run to exit successfully. Failures are
shown explicitly with the local log location. MAMP must run as the Mac user who
owns the checkout and has a logged-in GUI session; installation never uses sudo.
Missing or obsolete local private-storage paths default to the current user's
Library folder without creating anything until approval. Existing retirement
archives must still be restored from backup. Production has no recovery prompt
and keeps its existing server scheduler and private-storage configuration.
Run `php docs_factory/tests/local_housekeeping_test.php` and
`node docs_factory/tests/local_housekeeping_ui_test.js` for regression checks.

## Publication preview progress

While Publish prepares an HTML or PDF document, its reserved Preview window
mirrors the publication row's live status text, including elapsed time. The
existing processing animation remains visible. Synchronization stops when the
document opens or the pending preview is closed; popup-blocked publishing is
unchanged. Run `node docs_factory/tests/preview_window_test.js` for coverage.

When creating a document, the in-page elapsed time runs from agreement through
the processing phases and preview preparation. A new creation starts a new timer.
Run `node docs_factory/tests/generation_progress_test.js` for coverage.

## Editor search shortcuts

On the active Edit page, Command-F (Mac) or Control-F opens our custom Find box,
including when focus is outside the text area. Command-Option-F or
Command-Shift-F (Mac), or Control-H, opens Replace. Command/Control-G finds the
next match; adding Shift finds the previous match while the editor is focused.
Other activity pages retain browser Find. The bundled editor has no native
CodeMirror search commands, so custom search is enabled. Shortcut handling
cleans up old listeners on editor reinitialization.
Run `node docs_factory/tests/editor_search_shortcuts_test.js` for regression checks.

## Choosing conditional text

Use `!` before a condition to mean "not", for example
`ifThen(!hasText(mg_type, "self"), "Managed association", "")`.
Both Symfony and the JavaScript fallback support unary `!`; no replacement
operator is needed. Inequality operators (`!=` and `!==`) and exclamation marks
in quoted text are unchanged.
The Test/Debug live correction helper removes optional outer template braces
before calling the shared evaluator; only the Symfony caller adds the wrapper.
This avoids falsely rejecting valid expressions because of doubled braces.

Use `ifThen(condition, trueText, falseText)` for one condition. The false text is
optional; omit it to insert nothing when the condition is false.

Use `firstMatch(condition1, text1, condition2, text2, ..., fallback)` to choose
among several alternatives. Conditions are checked from left to right, and the
first true condition determines the returned value. Put specific conditions
before broader ones. If none match, the function returns the final fallback, or
empty text when no fallback is supplied.

```text
{firstMatch(state_abbr == "CA", "California guidance", state_abbr == "FL", "Florida guidance", "General guidance")}
```

The Variables/Expressions insertion picker lists both names and their usage.
`ifThenElse()` remains a backward-compatible alias of `firstMatch()` with
identical arguments and results. Existing templates do not need to be changed.

## Taking characters from text

`left(count, text)` returns the first characters; `right(count, text)` returns
the last. Count comes first and must be a nonnegative whole number. A zero count
returns empty text, and a count longer than the text returns all of it. Spaces
are preserved. Characters are Unicode code points, so an emoji is not split into
UTF-16 surrogate halves; combining marks remain separate code points.

```text
{left(3, "Redwood")}
{right(4, "Redwood")}
{right(2, "00" + (new Date().getFullYear() - 1))}
```

These return `Red`, `wood`, and the previous calendar year's final two digits.
Parenthesize arithmetic before concatenating it with padding text. Subtracting
from the full year before taking its final digits also handles century changes:
the previous year of 2100 displays as `99`. This intentionally differs from
subtracting one from Word's already shortened `00`, which yields a negative
number. Both functions are available in the Variables/Expressions picker.

## Word document import

The editor's Word Converter imports DOCX text and field codes, then prepares
Markdown using the shared converter. Import does not require a field-mapping
CSV in an author's development handbook folder. With no mapping supplied, Word
field names are retained; authors should review them against profile variables
before publishing a customizable template. Explicit CSV mappings remain
supported by the converter class.

For DOCX imports, list markers and nesting are derived from Word's numbering
and paragraph styles. Supported Word IF fields become `ifThen(...)`
expressions, including nested IFs and merge fields in their result text.
Complex fields are reconstructed across Word paragraph boundaries before
conversion, excluding cached display results. Straight and paired curly double
quotes are recognized as field delimiters; curly punctuation inside ordinary
quoted prose is retained. An omitted IF false result becomes an empty string.
Comparisons with the text "true" or "false" remain explicit and receive a
field-type advisory rather than assuming an old Word field is a Boolean profile
variable. Missing field boundaries or genuinely damaged instructions are not
repaired by guessing at missing prose.
Word four-digit current-year fields and arithmetic formulas are also converted:
`{={DATE \@ "yyyy"} - 2}` becomes `{new Date().getFullYear() - 2}`.
The year remains dynamic when the template is customized. Basic arithmetic with
numbers, merge fields, parentheses, and four-digit DATE fields is supported,
including formulas nested in IF fields. Other date formats, Word formula
functions, and unsupported formatting switches remain advisories for review.
Other Word instructions and unsupported switches are preserved and reported
for manual review rather than guessed. When numbering definitions are missing,
the importer warns that affected list markers could not be determined. Always
review the converted Markdown, field names, comparisons, and conditional text
against the original before publishing.

Progress identifies archive loading, reading, extraction, and template conversion.
Library loads have timeouts and conversion errors remain visible instead of
silently disappearing. Import prepares text in the dialog; only **Copy to Editor**
changes the editor document.

Word conversion warnings appear in a separate, reusable browser window so authors
can reference them while editing. Conversion opens the window from the author's
click, requesting the standard alert width and placement at the screen's right
edge. It combines warnings from both conversion stages and keeps its header and
Close footer visible while the warning list scrolls. A new conversion replaces
the previous report. **Open Warnings Window** reopens the retained report after
the author closes it. Browsers may adjust window placement or use a tab instead;
if popups are blocked, warnings remain available in an alert with a retry button.

Field advisories group by the complete original Word instruction, without
truncation. Each group shows its occurrence count, and each occurrence shows the
original Markdown line and nearby text. After **Copy Template to Editor**, click
an occurrence to select it and scroll the editor to it. Locations track edits
above the issue. If the issue is removed or the editor document is replaced, the
report explains that the old location is no longer available rather than jumping
to an unrelated match. Extraction warnings without a recorded location remain
informational.

Other warning alerts retain their scrollable message area and fixed header and
OK footer. Browser regression coverage is in
`docs_factory/tests/alert_dialog_scroll_browser_test.js`.

## Special template catalog text

When Publication Properties marks a publication as Special, its nonempty Label
replaces the displayed title on Create Documents, and its nonempty Brief
description replaces the displayed subtitle. Each blank field independently
falls back to the publication's title or subtitle. These are display-only
overrides: document generation retains the original metadata. Unchecking Special
restores the original catalog text even if the optional text remains saved.
Catalog cards use a fixed-width example-icon column and a flexible description
column so descriptions align consistently regardless of their length.
Create and download actions share compact button sizing, colors, and hover styling.
Run `node docs_factory/tests/special_publication_test.js` for rendering and
persistence coverage.

## Common content folder

Authors keep text and images that several templates use, such as a firm's
disclaimer or logo, in `authorfiles/<author>/templates/common_content/`.
It is the only place authors edit shared files. The editor opens it like any
template folder. Publish hides it from the template list, packaging refuses it,
and the author-mode include search skips it.

Each template uses its own copies in a `common/` folder and refers to them
template-relatively, so validation, assembly, caching, packaging and Create
Documents need no special resolution, and every release stays self-contained.
In author mode the editor's file browser hides each template's `common/` folder,
the file service refuses writes there, and requests to open a copy (for example
from a validation error) open its `common_content/` file instead. Reads are unaffected.
`common/.shared-content.json` records the `common_content/` version each copy last received.
Comparing it with the copy and `common_content/` separates updates from copies
changed outside the app. **Manage shared content…** on each author Publish row adds
files from `common_content/` with the shared files they reference; updates unedited copies; and
resolves changed copies with **Replace Shared File** or **Use Shared File**. Saving
a master updates unedited copies automatically; independently changed or frozen
copies are skipped and reported. Explicit overwrites must match the versions the
author reviewed. Packaging is blocked until every copy is current and
every referenced shared file is present; packages include `common/` and give HTML
examples its non-Markdown files.

Each template's `.shared-review.json` records its shared-content revision and the
revision last successfully test-published for each publication. It is not part
of a package. A changed revision produces a persistent retest recommendation,
without blocking packaging, and tracks publication separately for the local
catalog and live website. Publication refuses a package whose shared copies
no longer match the source. Deploying a shared master also propagates it to
unedited server copies under the author lock; affected templates are not published
automatically. Template rsync preserves the server's review record. Command-line
deployment records the server catalog submission, not the development machine's
live-publication status; that reminder is cleared by app-based live publication.

The Variables / Functions `include`, `includeOnce`, `require` and `requireOnce`
entries open the file browser and insert the chosen statement. Paths are relative to
the template root, where includes are resolved. Choosing a file from `common_content/`
adds the template's managed copy (with its dependencies) and inserts `common/...`;
a `common_content/` file may include only other files from that folder. The image
dialog likewise offers **Shared Files** or **This template**, while a shared file's
image dialog and preview use `common_content/` images only.

The service is `docs_factory/utilities/shared_content.php`, its CSRF-protected
author endpoint is `shared_content_actions.php`, and the editor and Publish
interface is `js/shared-content.js`. Run `php docs_factory/tests/shared_content_test.php`
and `node docs_factory/tests/shared_content_ui_test.js`.

## Catalog example thumbnails

Normal-mode catalog entries show a 100 px-wide thumbnail beside the description,
with automatic proportional height and a faint shadow below and to the right.
Author-mode entries are unchanged. Packaging renders page 1 of
`examples/<entry-file-stem>.pdf` into
`examples/<entry-file-stem>.example-first-page.jpg`, at 200 px wide. Each publication in a
multi-publication template gets its own thumbnail. Repackaging regenerates it;
the catalog only reads the saved asset and never renders PDFs on page load.
Existing catalog packages need repackaging and resubmission to acquire the
PDF-derived thumbnail. Missing PDFs or rendering failures produce packaging advisories
without blocking the otherwise usable publication. Create a PDF example and
repackage to resolve them.

The renderer is poppler's `pdftoppm` (included in Docker's `poppler-utils`;
locally, `brew install poppler`). Override its location with `PDFTOPPM_BIN`.
Run `php docs_factory/tests/publication_thumbnails_test.php` with
`PDFTOPPM_BIN` set when it is not at the test's default Homebrew path.

## Independent normal and author windows

Normal and author workflows can run concurrently in ordinary tabs or windows
sharing one login. Mode and mutable workflow selections are window-local;
authentication, account permissions, logout, and actual filesystem changes remain
shared. General editor file saves are not conflict-protected. Publication
Properties for templates with template-specific settings now check YAML and
definition revisions before committing settings.

`js/workspace-context.js` supplies `HOAWorkspace`, `HOAWorkspaceStorage`,
`hoaFetch`, `hoaAjax`, `hoaOpenRequest`, and `hoaRequestUrl`. The main entry point
loads it before the included activities. Working selections use account- and
mode-namespaced sessionStorage; a small explicit list of editor preferences
continues to use localStorage. Legal Packages editor handoffs use account-scoped
sessionStorage so they stay in the originating tab. The last selected author test
profile also has an account- and author-mode-scoped localStorage preference:
an author tab without its own selection restores that preference and loads the
profile through the existing selector. Switching modes preserves the author
selection; normal mode does not read it, and other open author tabs retain their
own selections. Explicit deselection or starting a new test profile clears the
remembered preference. Existing tab selections migrate automatically.
Do not introduce new direct
localStorage reads for mode, current files, test profiles, or publication state.

Mode-sensitive PHP endpoints resolve an immutable request context through
`docs_factory/utilities/request_context.php`, loaded by configuration (or directly
by endpoints that authorize before loading configuration). Use `hoaIsAuthorMode()`
instead of the obsolete session mode. The shared session retains login and author
identity, never active working mode. Explicit normal mode cannot fall back to
author mode. Cover endpoints prefer the request's association over shared session
restoration; conversion receives the active profile's state explicitly.

Application fetch/AJAX/XHR requests carry `X-HOA-Mode`, `X-HOA-Context: 1`,
`X-HOA-Account`, and the active association when available. For a profile load
or Directors request, `hoaFetch` can send the target `associationId` instead.
Account-wide association lookup sets it to `null` to omit the association
header, so losing access to one profile does not block switching. URLs used by
image elements carry equivalent query parameters via `hoaRequestUrl`. Static
assets and external URLs are not decorated. Invalid or conflicting context,
obsolete callers, and mismatched logins are rejected visibly. These context
markers are not permissions: existing authorization and path/write guards
still apply.

The publication catalog uses submitted display values or generic defaults; it
does not read saved association profiles. Its requests omit the active association
while retaining workspace mode and account checks. Without that omission, the
`assn_ID` cookie (which outlives sign-out) made a signed-out browser name a
member-owned association on every request, so the public catalog was refused with
HTTP 403. When the automatic load of a remembered association is denied, the page
now stops naming it for that tab and explains the reason: signed-out visitors are
asked to sign in ("Sign in to open your profile"), and signed-in users see "Saved
profile not opened". The cookie remains so the profile reopens after sign-in. The
server likewise asks a signed-out visitor to sign in for a legacy profile and
reports "needs verified ownership" only to signed-in accounts. Publish
separately checks the workspace file list and displays the server's access message
when it is denied. For a reported 403, check the failed request's JSON response or
the corresponding application/proxy log entry; a proxy-generated HTML error does
not identify the application's access decision.

**Association access.** In normal mode, every request that names an association
(`X-HOA-Association`, `hoa_assn`, `assn_ID`/`assn_id` in the query, form, or JSON
body) must pass `docs_factory/utilities/association_access.php`, called from
`initializeHoaRequestContext()`. Association IDs are computed from public facts,
so they are labels, not secrets. Access is granted to members listed in the
`association_members` table (migration 0013) and to site administrators. A guest
may also use an association no account has claimed yet, but only from the browser
holding its random HttpOnly `hoa_guest_key` cookie; `.access.json` in the
association folder stores only SHA-256 hashes of guest keys. Saving a new profile
establishes the association for the guest or signed-in user. A guest who signs in
on the original browser becomes its owner when they load or save the profile;
other requests do not change ownership. Requests with stale workspace context or
a mismatched account are rejected before the association check. Older profiles
without an owner or guest key require [verified recovery](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Server_Deployment_Guide.md#when-an-older-profile-needs-verified-ownership).
Denials return HTTP 403 JSON with `accessDenied: true`; lock contention returns
HTTP 503 and is retryable. The check fails closed: if the table is missing, requests
naming an association are refused until `php migrate.php apply` is run. This
request check is not a storage permission. The expression processor checks the
effective association ID before accessing normal-mode governing data or creating
a generation report. Test Publish reads the selected author's test profile and
governing inputs, not the normal profile with the same ID. Normal-mode generation
traces cannot be written through Author Mode.

Profile saves, ownership changes, and guest cleanup use the same per-association
MySQL advisory lock. They recheck membership and guest credentials or activity
under that lock before writing or deleting. Membership applies to the exact
saved spelling of the association's folder.

Account deletion takes the affected association locks in case-insensitive ID
order, then locks the user row in the same transaction that checks for a
remaining owner and deletes the account and its memberships. Adding a member
locks the same user row and requires it to exist. If a membership was added
outside the initial set of locks, deletion stops and can be retried.

**Directors and invitations.** Signed-in users manage directors through
`docs_factory/utilities/association_directors.php` (JSON POST: `mine`, `overview`,
`invite`, `revoke`, `remove`, `make_owner`), surfaced in the profile page's Load
Profile and Directors dialogs. Any director may invite another by e-mail; the
single-use link expires after 14 days and only its SHA-256 hash is kept in the
association's `.invites.json`. Invitation changes hold the association lock
from lookup through replacement of that file. Email is sent outside the lock;
failed delivery withdraws only the token created for that attempt.
`pages/accept_invite.php` adds the signed-in user as a director when their
account e-mail matches the invitation. Owners may remove
directors and make others owners; any director may leave; the last owner cannot be
removed. Sign-in, Cancel, and the Request Account link use the validated return
path. Sign-in rejects non-local destinations and ASCII control characters
before accepting a URL; valid same-host URLs are reduced to a path and query.

**Association files on the web.** The root `.htaccess` routes every
`/docs_factory/userfiles/` URL through `docs_factory/utilities/serve_userfile.php`,
which applies the same association check before serving a file (404 for dot-files,
directories, scripts and unestablished folders; 403 when access is denied). Servers
without `mod_rewrite` refuse those URLs outright. Daily housekeeping deletes an
unclaimed guest association (guest key, no members) once nothing in its folder has
changed for `cleanup_config['guest_profile_days']` (90 in production, 0 = keep
elsewhere); guest use refreshes `.access.json` daily so opened profiles survive.
Image-picker and upload path requests normalize the trailing base-URL slash so
their endpoint URLs receive the same window-context headers as other requests.
Cover rendering checks the owner of resolved `userfiles` sources before reading
or copying them, in either mode. SVG rendering embeds resolved images and rejects
links it cannot resolve; it does not fetch unknown images over the network.

The editor's image toolbar also edits existing images: place the cursor inside
an inline Markdown image, or immediately before or after it. The settings dialog
loads its caption and layout values; **Update Image** replaces only that image.
Options not exposed by the dialog are preserved, and attributes stay attached
on the same line. Cancel leaves the document unchanged. If the image changes
while the dialog is open, the update is rejected with an explanation.
Elsewhere, the button opens the usual new-image picker. This shortcut handles
single-line inline images, not reference-style images or images in code blocks.
Image filenames may contain spaces; an optional quoted title is kept separate
from the filename so the preview requests the complete image path.
Image-option blocks accept bare `close_frame` and `pdf_anchor_strict` flags
without treating those blocks as template expressions. Author Publish failures
retain the detailed validation panel and carry include/expression metadata through
the error handlers. The row status includes up to three specific errors, with
the expression and source location when supplied by validation.

Author validation is retained in the current browser tab across navigation and
refresh. Publish checks saved files and recorded includes for changes before
restoring their badges; editing an include also invalidates dependent entries.
Older validation records without include information require one fresh test.

PDF output uses coordinated image layout by default for top-level, text-wrapped
images that begin a paragraph containing no other wrapped image. During
conversion, the image and caption are measured and space is reserved before any
immediately preceding headings. A standalone captioned float parsed as an
implicit figure by Pandoc 3 is treated the same way, including its image
identifier. Other figures retain their existing handling. A wrapped image that
is too tall for the page is scaled down and placed without
text wrapping. Frames with adjacent text are aligned with its first line, and
the text returns to full width after the image and caption. Wrapping is closed before a following heading, list, styled
paragraph, other block, or managed image; when the text is short, this can leave
blank space below it.
One coordinated image at the start of a drop-cap paragraph can share the
paragraph's text; its wrap ends with that paragraph.
Pages use ragged bottoms rather than stretching paragraph spacing. Other image
contexts retain their existing behavior, as do HTML and Word output. Heading
space is estimated, so check the PDF when headings are unusually long or styles
and page dimensions are unusual.

For managed images, coordinated layout replaces `close_frame`,
`adjust_frame_ht`, and `pdf_anchor_strict`; `keep_with_next` on immediately
preceding headings is replaced by the image reservation. These options remain
in the source. To use the previous PDF layout for a document, add
`pdf_image_layout: legacy` to its YAML front matter. The default may also be
specified explicitly as `pdf_image_layout: coordinated`. `md_cap_ht_adj`
applies to Markdown caption layout, not the PDF reservation.

The author include precheck loads the selected entry's publication metadata and
resolved `pub_setting_*` values before evaluating included files. Wrapped
validation results are normalized once for display; a second error handler must
not clear the row panel. Metadata-load failures also remain visible.

Symfony template compatibility is owned by `TemplateExpressionHandler`, not by
an additional regex conversion pass in the AJAX endpoint. Symfony still parses
expressions and evaluates registered functions; `TemplateBinaryNode` preserves
numeric calculations and text concatenation using parsed operands, declared
numeric field types, and actual function results. Numeric `ifThen()` results must
not be assumed to be strings. Empty optional inputs can participate in
calculations without making blank required fields pass validation. Invalid
numeric inputs, unknown variables, syntax errors, and division by zero remain
errors; JavaScript fallback is still reserved for service unavailability.
The same handler supports quoted nested expressions, legacy field `.value` and
`.options` references, and `new Date().getFullYear()`. Fenced code remains
protected. `conditionalPlural()` accepts a field name, count, or value wrapper,
matching the input forms already supported by JavaScript. Raw checkbox-object
output retains the legacy JavaScript text representation rather than emitting
JSON braces that could be mistaken for new template expressions.
Run `node docs_factory/tests/publish_validation_details_test.js` and
`php docs_factory/tests/image_boolean_expression_test.php` for these regressions.
Run `php docs_factory/tests/template_symfony_compatibility_test.php`,
`php docs_factory/tests/profile_preview_proof_compatibility_test.php`, and
`node docs_factory/tests/expression_engine_comparison_test.js` for expression
compatibility and required-field checks. Set `PHP_BIN` for Node tests that invoke
PHP when the default local MAMP binary is unavailable.
Run `node docs_factory/tests/markdown_image_edit_test.js` for syntax, cursor
boundaries, attribute preservation, and replacement guards.

The author Publish list follows the Create Documents catalog order, including
the administrator's Template Catalog ordering and ordinary/Special grouping.
Folders containing multiple publications use their earliest catalog position;
their publication variants also follow catalog order. Uncataloged author folders
remain available afterward alphabetically, and uncataloged variants retain their
manifest order after cataloged variants. Normal-mode Publish ordering is unchanged.
Run `node docs_factory/tests/publish_catalog_order_test.js` to check these rules.

Normal-mode Create Document prepares an HTML proof with a floating table of contents
before opening the editor and displaying its preview. Create Document reserves a
small preview window on the user's click and expands it after preparation and
editor handoff, leaving creation prompts more visible. The assembly status remains
visible between expression evaluation and preview preparation. If the destination
already exists, the small window closes before the overwrite confirmation and is
reserved again when the user chooses Replace Existing. Browsers may impose a
minimum size or restrict resizing and positioning. If the reservation is blocked
or closed, use the offered Open Preview button. Normal-mode Edit previews and
Publish HTML/PDF previews in both modes also open in separate browser windows.
Publish and Test Publish request a portrait window with a US Letter aspect ratio
(8.5:11), scaled to fit the available screen. Creation and editing previews keep
their existing size.
The app requests the upper-right of the available screen; browser and operating
system window-management settings may override that placement. Desktop Safari may
report the window size rather than the display size, so the app requests a far-right
position and relies on Safari to clamp it to a screen edge. On multiple monitors this
may select a different screen from the one containing the app. Allow popups for
the site if the browser blocks them.
Word output still downloads. The previous embedded preview implementation is retained
for possible restoration. Run `node docs_factory/tests/preview_window_test.js` for the
window and format-handling checks.
Run `node docs_factory/tests/generation_progress_test.js` for creation-status
continuity and progress-ticker cleanup.
Run `php docs_factory/tests/preview_html_postprocess_test.php` to verify that
repeated HTML previews retain their cover and floating table of contents when
R Markdown converts spaces in output filenames to hyphens.

Author test profiles hydrate through `loadTestProfile` in the main entry point.
The editor delegates to that loader; repeated requests for the same in-flight
selection share a promise, and older responses cannot replace a newer selection.
Loading waits for profile field initialization. Publish awaits confirmed
hydration rather than a nonempty association ID or a timed retry, and returning
to Publish preserves edits to the already loaded profile. Failures are surfaced
and remain retryable rather than leaving a stuck loading flag.
Run `node docs_factory/tests/author_profile_readiness_test.js` for delayed loads,
stale responses, failed hydration, editor synchronization, and unsaved edits.

Financial example inputs, assumptions, provenance, and maintenance steps are
documented in [Maintaining the handbook's financial examples](Handbook_Financial_Examples.md).

The handbook's **Template-Special Settings** dialog is now live, with author-only
editing. Child Apply updates the parent draft; parent Save validates and commits
per-publication YAML values. The shared server calculator supplies both previews
and generation, preserving existing financial variable names and inactive legacy
data. Definitions travel in packages and invalidate preparation caches when
changed. Run `php docs_factory/tests/template_settings_persistence_test.php` and
`php docs_factory/tests/template_settings_preview_test.php`; the maintenance guide
also documents isolated author/normal browser tests.
Symfony processing retains prior runtime variables and returns actual `let()`
assignments, including reassignments. The browser copies successful Symfony
assignments rather than evaluating them again in JavaScript.
Run `node docs_factory/tests/financial_runtime_values_test.js` and
`php docs_factory/tests/financial_runtime_values_test.php` for runtime and reserve
reconciliation regressions.
See the financial examples guide for usage. The visual definition editor supports
author-workspace permissions, backup recovery, and administrator-only profile
inspection/local preview. Live profile-definition saving remains disabled.
Run `php docs_factory/tests/form_definition_editor_test.php`
and `node docs_factory/tests/profile_definition_adapter_test.js`.
The profile definition's partially implemented `setup` section remains active for
association identity and common appearance defaults; the settings form does not edit it.

Switching mode validates access, drains in-flight application requests, and
reloads only that window with an explicit `hoa_mode` URL. New mode-sensitive
requests are blocked during the transition. Full navigation discards the old
callbacks and recreates PHP-rendered configuration consistently. Existing editor
save/discard/cancel prompts remain; profile baselines provide an explicit
unsaved-profile discard warning. A fresh entry defaults to normal; a tab can
remember its own mode while navigating away and back. Logout notifies other
application windows and clears their working state.

Deploy these server and client changes together. Existing open pages must reload
before mode-sensitive operations; they receive an explicit reload error rather
than falling back to shared session mode. No database or document migration is
required.

Run `node docs_factory/tests/workspace_context_test.js` and
`php docs_factory/tests/request_context_test.php`. The browser regression in
`docs_factory/tests/workspace_browser_test.js` accepts two disposable Playwright
Pages in the **same signed-in browser context**. It checks real chevron clicks,
interleaved file saves/reads, separate cover-template destinations, rejected stale
or conflicting requests, switching, and refresh. Its uniquely named file and
cover fixtures are deleted in `finally`. Separate browser contexts would conceal
the original bug.

## Fenced code blocks in PDF output

`place-image.lua` leaves fenced code blocks to Pandoc's native writers, including
LaTeX syntax highlighting. The former handler returned a `RawInline` from a
block callback, which discarded code blocks in PDF output; its custom listing
environment also referenced an undefined `codestyle`. Inline-code styling remains
unchanged. Do not convert a block into an inline element.

Run `php docs_factory/tests/fenced_code_pdf_test.php` to check the restored
deployment-guide command through the publishing filters in LaTeX, HTML, Word,
and an actual PDF, including extracted PDF text. The test requires Pandoc,
XeLaTeX, and `pdftotext`; override paths with `PANDOC_BIN`, `PDF_ENGINE`, and
`PDFTOTEXT_BIN`. Run `php docs_factory/tests/inline_code_latex_test.php` for
related inline-code regressions.

## Production secret protection

Never deploy public `phpinfo()` diagnostics: their output can disclose process
environment credentials even when `.env` is readable only by root. The root
`.htaccess` denies `phpinfo.php` at any directory level; deployment and Docker
build exclusions also omit that filename. Exclusions do not remove an existing
server copy: explicitly remove `pages/phpinfo.php` when updating an older server.
Keep production `.env` owned by root with mode `0600`; use `0600` for local
environment files as well.

After blocking a diagnostic exposure, revoke and replace the Anthropic API key
and assess other credentials present in the environment. Recreate the web
container after updating its protected environment file; a simple container
restart does not load changed Compose environment values. Review diagnostic
access logs and provider usage for abuse. Do not paste credentials into chat,
logs, command arguments, or diagnostic output.

Verify the diagnostic URL returns `403` or `404` using a HEAD-only request, not
by viewing its body. Check file permissions using `stat`, not by printing the
environment file or rendered Compose configuration.

## Template Catalog deletion

Site Administration Dashboard > Template Catalog > Delete opens a preview of the
selected entry and every entry sharing its author and distributed template folder.
Entry-only deletion preserves all package files. Entire-package deletion removes
the distributed folder and all catalog rows that share it, including hidden rows.
Author working sources and members' existing documents are never targeted.
The existing Shown checkbox remains the reversible alternative to deletion.

Publishing history retains its recorded title, author, format, and other details;
only its link to the deleted catalog ID is cleared. Author resubmission can create
a new catalog entry with a new ID; historical uses are not reassigned to that ID.
No database migration is required.

Deletion requires a current database-verified administrator role and a session
CSRF token. A confirmation fingerprint detects catalog changes since preview.
Package directories must be real directories, not symlinks. Files are staged in a
private temporary directory before the database transaction commits; transaction
failure restores the original folder. Once committed, staged files are removed
without following symlinks. A cleanup failure is explicitly reported and logged
with the staging location for administrator recovery. Database and filesystem
operations are not crash-atomic: a process/server failure during staging can
require manual restoration from the private staging directory or backup.

Run `php docs_factory/tests/catalog_deletion_test.php` and
`php docs_factory/tests/publication_catalog_test.php` for deletion, history,
rollback, authorization, CSRF, resubmission, and existing catalog regressions.
Both use connection-local temporary tables, never delete live catalog data,
and operate on randomly named filesystem sandboxes.
Run `node docs_factory/tests/catalog_deletion_ui_test.js` for dialog flow,
confirmation scope, in-flight protection, error display, and affected-row refresh.

## Publication YAML initialization

`file_functions.php` separates metadata reads from file creation:

- `getYamlData` reads existing YAML or returns unsaved defaults from `R_header.yaml`.
  Opening properties, restoring format preferences, and loading template metadata
  must not create YAML files.
- `initializeYamlData` persists defaults only when YAML is missing. New-publication
  creation, publishing, and proof generation use this explicit action.
- Both actions require the destination publication folder to exist. Neither creates
  publication folders, so stale selections cannot recreate deleted templates.
  Saving YAML properties also requires an existing folder.
- Existing YAML is never rewritten by either read or initialization. The response
  includes `persisted` to distinguish in-memory defaults from saved content.

Run `node docs_factory/tests/yaml_initialization_test.js` for focused regressions.
Set `PHP_BIN` to override the configured MAMP PHP executable.

## Cover editor foundation

[`HOACoverEditor`](../js/cover-editor.js) owns each cover editor's
mutable state: artwork, selection, zoom, output references, template selection,
SVG and asset caches, drag state, accent debounce, and undo/redo history.
Instances have independent defaults and history snapshots; the existing
50-snapshot history limit is unchanged.

[`cover-editor-actions.js`](../js/cover-editor-actions.js) provides
`HOACreateCoverEditorActions(editor)`. Each call creates an editor-specific closure
for rendering, selection, editing, history, preview loading, accent updates, and
SVG export. Calls between those actions stay in the same closure, including
asynchronous callbacks. Font-family suggestions belong to that closure;
document-wide injected font resources remain shared intentionally.

For SVG designs with an explicit `hoakit-overlays` group, only its immediate children become
editable entries. A child group stays one artwork element: its nested SVG,
transforms, and class-based colors are preserved rather than flattened into
independently positioned paths. Group position, size, rotation, visibility, and
locking survive SVG export and reimport. Artwork outside `hoakit-overlays`
remains background artwork; an SVG without editable overlays still previews.
The same group importer handles My Templates and Global Templates. Global
templates without this group retain their legacy discovery and customization.
Placeholders inside artwork groups are substituted into a separate resolved copy
(`resolvedGroupSvg`), so a profile change re-evaluates the original placeholders
without altering group transforms or the source template.

Document SVGs retain linked editable-text placeholders as
`data-cover-template-placeholder` and the original grouped text node as
`data-cover-template-node`. Template saves for either side restore those sources
on a separate element snapshot, including for fields with document-only text
overrides; document saves and the editor retain the current text. Fixed text is
left alone. Older document SVGs without this metadata can recover a canonical
placeholder from a recognized field name, but cannot recover an unnamed grouped
placeholder already replaced in the saved SVG.

Field text pairs with its `-container` rectangle at import
(`extractOverlayElements`). Container bounds become the text box, and
`coverFieldKey()` maps numbered names such as `Subtitle-1`, or Illustrator's
`data-name`, to their field. Typography is read from attributes or CSS classes.
`parseSvgClassRules()` is the single class-rule parser for both importers. It
handles Illustrator's grouped selectors (`.st0, .st1 { fill: none; }`), with later
rules adding to earlier ones, and inline `style` overrides classes. Imported
groups carry these styles inline, because the editor preview has no copy of
the SVG's stylesheet.
Illustrator exports no leading value; for Illustrator text (no `data-width`) with
two or more lines, leading is read from the baseline spacing of the first two
lines, scaled by the text transform. One-line placeholders keep automatic
leading (`null`).
Illustrator may encode visual alignment as positioned text rather than an
explicit anchor. Container-based alignment is inferred and can depend on font
measurements, so authors should open each exported SVG in Cover Builder, verify
each editable field's alignment, leading and other text settings, and save and
reopen the corrected design as a reusable template before distributing it.
Text rendering, wrapping, Align, Leading, and shrink-to-fit share one path,
`createCoverTextSvgElement()`. Saved SVGs record the box, alignment,
designed font size, leading, container bounds, and typed text (`data-text`) as
text `data-*` attributes, so containers are not needed after the first import.
The importer prefers `data-text` over the rendered lines, so typed line breaks
reload while automatic wraps do not become hard breaks. Attribute line breaks
survive only XML serialization (`&#10;`); serialize text elements with
`XMLSerializer`, never `outerHTML`. `applyCoverTextFromDialog()` keeps a field's
typed breaks while its words match the Publication Properties value. Return
inserts a break in the Text box: the dialog's Enter suppression in `publish.php`
exempts `coverInputText` but still stops propagation to the dialog's
default-button handler.
The **Aa**/**AA** buttons (`setCoverTextCase()`) toggle a text element's
`textCase` (`capital` or `upper`, saved as `data-text-case`). `coverDisplayText()`
applies it at render time, before wrapping, so `text` and `data-text` keep the
typed wording and field refreshes stay case-styled.
Text elements also carry `rotation` (degrees) and `glyphScaleX` (horizontal
glyph scale relative to the font size). `coverTextTransformShape()` splits an
Illustrator text transform such as `translate(...) rotate(90) scale(.7 1)` into
those two values plus a font-size scale. The box (`x`, `y`, `width`, `height`)
is the unrotated layout box, turned about its center. The importer places it
from the first baseline's start point, so placement is exact even if the
measured run length is not. Point text gets 10% length headroom to avoid wrapping, and a
rotated `-container` is kept in the text's own frame. Exports write
`data-rotation`, `data-glyph-scale-x`, and the matching `transform`. Unrotated,
unscaled text takes the original import path unchanged. Horizontally scaled text
(`glyphScaleX` ≠ 1) is exported with one positioned `tspan` per letter, measured on
the canvas including kerning. librsvg's PDF output (2.61, cairo 1.18) squeezes the
glyphs of a scaled run but not the spacing between them, so a single run comes out
about 1 ÷ scale too long in published PDFs, although PNG output and browsers are
correct. Keep the per-letter export, and test scaled text by rendering a PDF, not only a PNG.

The author-facing rules—layer organization, naming, fields and variables,
containers, fonts, colors, photos, page size, Illustrator export settings, and
the editor controls—are documented in the Authors Guide section
[Cover Builder: Designing Cover Artwork](../docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/Cover_Builder_Artwork.md).

Text Fitting below Weight/Style/Align maps to artwork suffixes: Wrap only
(`-fit-wrap`), Wrap & shrink (`-fit-shrink`), Single line & shrink (`-fit-line`),
Single line & grow/shrink (`-fit-grow`), and Single Line Sandwich
(`-fit-sandwich`). Sandwich uses the same fitting as `-fit-grow` and adds
text-width borders in the text color. The borders extend outside the text box;
leave clearance around nearby artwork. Default (legacy) removes explicit
fitting. `-baseline-fixed` is supported with all single-line modes. The UI
checkbox captures the baseline when checked; the authored suffix uses the SVG
baseline. Fixed-baseline text may grow above the box, while width and space for
descenders below the baseline constrain fitting. Color and fitting suffixes
may appear in either order, and containers retain plain matching names.
Save, Save as Template, and Undo/Redo preserve layout settings. Author and Position
are publication fields alongside Title, Subtitle, Date, and Byline.
Cover PDFs are produced by `rsvg-convert`, which uses only fonts installed on the
server and ignores SVG `@font-face` embedding; a missing font is silently
substituted (for example, Helvetica). The supported cover fonts are listed in
`COVER_FONT_FAMILIES` (`publish.php`): Open Sans, Cormorant SC, Encode Sans Semi
Condensed, Mea Culpa, Oswald, and Poppins. `Dockerfile.web` installs Open Sans from Debian
(`fonts-open-sans`) and copies the others, which Debian does not package, from
[`docker/fonts/`](../docker/fonts/) (SIL Open Font License, with each
`OFL.txt`) into `/usr/local/share/fonts/hoakit/`.
Cover Builder measures the bundled families using those same font files, served by
`cover_font.php`; HTML cover SVGs embed the corresponding files. A missing bundled
face stops the cover operation rather than measuring with a different font.

To add a cover font, keep these in step: the font files and license in
`docker/fonts/<Folder>/`, `CoverFonts`, `COVER_FONT_FAMILIES`, `GOOGLE_FONT_MAP` (editor preview),
the weight catalog in
`updateFontWeightOptionsForFamily()`, `resolve_font_path()` in `compose_cover.php`
(both the family-to-file map and the `/usr/local/share/fonts/hoakit/<Folder>/` entry
in its directory list), the expected family and folder lists in
`docs_factory/tests/cover_editor_test.js`, and the Fonts table in the Authors Guide.
Offer only weights and styles that are
installed on the server; otherwise the PDF substitutes a different face than the
preview shows. The font reaches production only through an image rebuild, because
`Dockerfile.web` copies `docker/fonts/` into the system font folder at build time; the
step-by-step procedure, including the `fc-match` check, is "Adding a new cover font" in
the Administrators Guide's Server Deployment Guide.
`normalizeFontFamilyName()` maps Illustrator's PostScript names (for example,
`Oswald-Bold, Oswald`) to the family. The editor waits for web fonts before it
measures line breaks, and re-renders when they arrive.

On a local macOS host (MAMP), install every cover font for all users
(`/Library/Fonts`). `config.php` sets `PANGOCAIRO_BACKEND=fc` on macOS so
Homebrew's `rsvg-convert` finds fonts through fontconfig, as on the server. Its
default CoreText lookup works from a terminal, but MAMP's Apache is launched as root
outside the login session and gets only system fonts from it, so every cover font
silently became Helvetica. Newly installed fonts are picked up without a restart.
The `docker/fonts/` files can be installed directly. Variable and static font
files both render correct weights. With a variable font, `pdffonts` may label the
text `CairoFont-*` instead of the family name. To verify,
publish a cover and confirm that `pdffonts` lists the cover font rather than
Helvetica, then check the weight visually. A check from a terminal is not enough;
render through the web server.

Cover composition also requires the PHP Imagick extension. In MAMP PRO, enable
`extension=imagick.so` in **File > Open Template > PHP (php.ini)** for the PHP
version serving the site, save the template, and restart the servers. For PHP
8.4.27, the template uses a `MAMP_Imagick_MAMP` placeholder rather than a
commented extension line; replace that placeholder line with `extension=imagick.so`
to enable it explicitly. MAMP PRO
regenerates its active configuration at startup, so editing the generated
`/Library/Application Support/appsolute/MAMP PRO/conf/php<version>.ini` alone
is not a persistent fix. After a PHP or MAMP upgrade, check the selected version's
template again; each PHP version has its own settings. The Docker web image
installs and enables Imagick separately.

[`publish.php`](../pages/publish.php) creates `publicationCoverEditor` and
binds its actions to the existing single-cover function names for compatibility
with publication workflows. Cover controls use `HOACoverEditor.forElement(this)`
to route events to their owning editor, not a mutable "active editor" global.
Binding the same root to two editors is rejected. Pointer and keyboard listeners
are editor-owned, deduplicated, and released when the editor closes.

The front instance binds to the actual Publication Properties dialog, rather than
looking up the shared `modal_dialog` ID for cover controls. Its keyboard handler
only handles events originating inside that dialog and leaves text inputs alone.
Safari doesn't focus clicked buttons, rows, SVG, sliders, or checkboxes, and
dropdowns and color wells lose focus once chosen. Without intervention, ⌘Z would
target the page body, and Safari would perform Undo Close Tab. A pointerdown in
the Cover Builder therefore focuses the builder itself (`tabindex="-1"`), and so
does a `change` from a non-text control. Text-entry controls
(`COVER_TEXT_ENTRY`: text and number inputs, textareas, contenteditable) keep
⌘Z for their own typing only while their value differs from the value last
applied to the design (recorded on focus, after `change`, and after undo/redo).
Applying a field rewrites its value, which leaves the browser no field undo, so
⌘Z there undoes the design instead. Delete/Backspace always stay with the field.
Page-wide, `guardBrowserUndoShortcuts()` in `profiler_form.php` absorbs any
⌘/Ctrl-Z or -Y not already handled, such as by CodeMirror or the Cover Builder.
It also absorbs those keys in a text field with no typing since it was focused.
Safari would otherwise perform Undo Close Tab, switching tabs unexpectedly.
Removing the dialog releases its listeners and cancels pending accent updates.
Reopening resets the model before loading saved cover properties. Session guards
discard obsolete asynchronous text/background updates after close, reset, or a
newer preview request. Independent editors do not invalidate each other's work.

The back instance binds to its own nested panel. Control IDs are prefixed with
`back_`, with `data-cover-control` retaining their canonical lookup names.
Keyboard routing selects the nearest owning editor, so the outer front dialog
cannot intercept back-editor undo/delete. Removal observation includes ancestors:
closing the Publication Properties dialog also releases the nested back's
listeners. The shared template browser and image picker receive the originating
editor for their selection callbacks.

### Cover-back editing and PDF publishing

The shared Publication Properties form includes **Include cover back**, unchecked
for legacy publications. It, the back editor, and **Download Cover PDF** live inside
the cover section, so they are shown only while **Include cover** is checked.
Checking reveals an independent editor using the same element controls as the
front. Select a back template, edit its artwork, then save the design with its
**Save** button or **Save Publication Properties**. Unchecking hides the editor
but retains the template and artwork. **Clear Back** intentionally clears the
design; an enabled empty or failed-to-load back cannot be saved. Like the front's
"Saved cover" bar, `updateCoverBackStatusLabel()` names the back's template above the
back editor: "Saved back" when the publication's saved back was made from it, otherwise
"Selected back". The back's own files have generated names, so the template name is shown.

`state.dirty` is an accessor (`HOACoverEditor.reset()`). Every assignment to it,
including unchanged values, calls `editor.onStateChanged`, as do reset, bind, and each
`renderCoverOverlay()`. The render matters because some loads, such as choosing a
template card, set `dirty` before the new background exists, and every load, edit,
undo and clear ends with a render. `updateCoverSaveButton()` in `publish.php` recomputes
from the current state each time, so no call is needed at each site.

`publish.php` loads `cover-editor.js`, `cover-editor-actions.js`, and `cover-pages.js` with a
`?v=<file modification time>` query, so browsers (including VS Code's built-in browser)
fetch them again after every change, here or after a deploy. Keep the version
query on any script tag added for the cover editor.

On the canvas, every click is preceded by a press that starts a drag (`startCoverDrag`).
A press with Shift, Command, or Control keeps the current selection, so
`handleCoverElementClick` can add or remove the element. A modified drag (Command constrains
the move to one axis) keeps the dragged element selected. In the Elements list,
`selectCoverElementById()` follows list conventions: Shift-click selects the range from
`editor.selectionAnchor` (the last plain or Command click, in either place) to the clicked
row, in the displayed row order (`.cover-tree-row[data-id]`, topmost first). Command- or
Control-click toggles one row, and Command-Shift-click adds a range. **Save** is enabled for an edit, or for a design that isn't yet the
publication's saved one (the front's `savedSvgUrl` is empty, or the back's template
differs from `cover_pages`). **Save as Template** needs only a loaded design.
The SVG persistence helper updates `savedSvgUrl` and `savedSvgPath` only for
document saves. A template-library save must not set those publication-output
references or establish a document saved-design baseline, even when overwriting
the currently selected template.
When **Download Cover PDF** finds a design's saved PDF missing or out of date, the
endpoint names that design (`side`). The design is marked `state.savedOutputsMissing`,
which enables its Save button, because saving recreates the files. A successful save
clears the flag.

Like the front, the back's files (SVG, PDF, PNG, JPG) are named after its template, for
example `cover/Binder spine back.*`. `coverBackOutputName()` appends " back" if that name is also
the front cover's. A changed back replaces its files in place (`force_overwrite`), and the
YAML records readable relative paths. An unchanged design reuses the saved files when three
things match: the merged-SVG digest, the file name, and `output_modified`, the server's
`Last-Modified` time for the SVG, recorded right after writing. A back saved and then abandoned
with Cancel has rewritten the files, so its time no longer matches and the next save regenerates
them. The server's time is used because the browser's clock can differ from the server's.

Earlier versions named each back save `cover/cover-back-<uuid>`.
`CoverPages::pruneUnusedBackOutputs()` deletes such sets once no YAML file in the publication
folder mentions them. It runs after `saveYamlString` writes publication properties, and when the
Publication Properties dialog closes by any route: `pruneCoverBacksWhenDialogCloses()` in
`publish.php` watches for the dialog's removal and calls the `pruneCoverBacks` action. It deletes
nothing when the folder has no publication YAML, and never touches the template-named files.

`savePublicationPropertiesModal()` wraps the save (`savePublicationPropertiesNow()`). It ignores
repeated clicks while a save is running and shows `processing.gif` beside the button. It also
disables the dialog's Save, Cancel and close buttons and blocks Escape, because overlapping
saves would each export the back and fail the "changed during export" check. A status line before the spinner
(`setPublicationSaveStatus()`, a no-op outside this save) names each step: checking the
form, checking the back, the back files being written, the front cover SVG, and the YAML file.

### Cover output controls

Each builder ends with **Save as Template** and **Save**. The row
(`data-cover-save-controls`) is cloned into the back, and its handlers,
`saveCoverDesign(editor)` and `saveCoverDesignAsTemplate(editor)`, route to the
owning design. Front: `composeCoverNow()` and `saveCoverAsTemplate()`. Back:
`saveCoverBack()` composes its assets now through `persistCoverBackAssets()`,
and `saveCoverBackAsTemplate()` writes the back's merged SVG to the user's or
author's `cover_templates` without changing the back's template.

The raster-format select and per-format download buttons are retired from the
UI but kept in HTML comments, with their JavaScript in place. Cover saves still
produce the raster (default `jpeg-high`) that Word and HTML publishing need.

**Download Cover PDF**, below both designs, calls `downloadCoverPdf()`, which
posts the saved PDF file names to
[`download_cover_pdf.php`](../docs_factory/utilities/download_cover_pdf.php). The endpoint
resolves them only within the session owner's publication `cover/` folder,
rejects a PDF older than its same-named SVG as out of date, and streams either
the front or `CoverPages::assemble(front, back)`, two pages with matching page
boxes. The client refuses to download a design that is unsaved: its editor is
dirty, it lacks a saved PDF, or the back's saved template differs.
Edits, Title/Subtitle/Date changes that alter cover text, and accent changes
(for recolorable templates) mark the affected design dirty. Saving clears it.
Accent and text changes update both designs.

[`cover-pages.js`](../js/cover-pages.js) reads and writes supplemental page
designs and invalidates their export references when artwork changes. The existing
`cover`, `cover_template`, and `cover_enabled` values remain
the authoritative front-cover settings; no migration or duplicate front record is
created. Supplemental pages use an ordered `cover_pages` list. Currently only
the entry with `id: back` is edited; future entries and unknown per-page fields
are preserved. `cover_back_enabled` controls inclusion independently of the
stored design. For example:

```yaml
cover_enabled: true
cover_template: cover/front.svg
cover:
  output_svg: cover/front.svg
cover_back_enabled: false
cover_pages:
  - id: back
    template: cover/back-template.svg
    elements: []
    photo_path: ''
    photo_href: ''
    photo_id: ''
    aspect_locked: true
    author_omit_byline_permission: false
    export_format: jpeg-high
    output_svg: cover/cover-back-example.svg
    output_pdf: cover/cover-back-example.pdf
    output_png: cover/cover-back-example.png
    output_digest: SHA-256-of-exported-artwork
```

Back designs save element geometry and text, not the preview DOM/background or
temporary tinted-image blob URLs. Reopening reloads the template and restores
the saved elements. Title/subtitle expressions and front-cover asset references
are not replaced by back-page values. Default title/subtitle/date/byline elements
refresh from the current publication properties on reopen, matching the front
editor; saved geometry and custom text elements remain independent.
Legacy publications gain no back metadata
until the feature is used.

With both cover checkboxes enabled, **Save Publication Properties** composes the
back into its own uniquely named SVG/PDF/PNG asset family in the publication's
cover folder. It never overwrites the front or the selected library template.
An unchanged export is reused when its artwork digest matches and its files are
still available. Composition failure prevents the properties save. Disabled
designs remain editable drafts and do not generate assets.
Back output references are publication-relative, and exported SVGs embed their
images. Copied/packaged publications therefore do not depend on the author's
original asset folder or hostname. If the editable source template is no longer
available, the editor can reopen the saved SVG artwork instead.

PDF publishing produces **Front, Back, Body**, or exactly **Front, Back** when the
Markdown body is empty. The back is the reverse of the front graphic, not a page
appended to the end of the document. Choose the appropriate two-sided printer
setting when printing; lettering is not mirrored automatically.

[`CoverPages.php`](../docs_factory/src/CoverPages.php) uses Symfony YAML to read supplemental
metadata, with front matter taking precedence over companion YAML. After
dependency changes, run `composer install` on deployment. The converter continues
using the existing front-only path for publications without an enabled back.
Back publishing requires **qpdf 11 or newer** (JSON version 2): it retains the body's PDF catalog so bookmarks,
named destinations, and TOC links continue to target the original body pages.
Both graphics must be single-page PDFs with matching physical media/crop boxes
(within 0.5 point), unrotated and at their original size. Mismatches are reported
instead of stretching or cropping artwork.

HTML publishing also places **Front, Back, Body** in that order, or just
**Front, Back** for artwork-only publications. Both artwork pages embed their
SVG graphics, fonts, and linked photos. Missing back artwork fails before
rendering rather than silently omitting the back.
The HTML screen preview leaves a one-line gap between front and back artwork;
this gap does not apply when printing.

Enabled backs are supported for **PDF and HTML**. Other full-document
formats report an explicit error. Uncheck Include cover back and save to publish
the front alone while retaining the back design; disabling covers entirely also
retains existing behavior. Duplex edge/alignment controls and nonprinting
reference overlays remain follow-up work.
Printer registration can vary even when digital page geometry matches.

Two-page PDF runs render under unique staging filenames in the publication
folder. The existing output is replaced only after successful rendering,
assembly, and page-count verification; errors return no output link and retain
the previous published PDF. Staging files are cleaned on request shutdown.

Focused checks:

- `node docs_factory/tests/cover_editor_test.js`
- `node docs_factory/tests/cover_back_export_test.js` covers independent asset
  routing, portability, reuse, regeneration, and failed/obsolete exports.
- `node docs_factory/tests/cover_pages_test.js` covers metadata retention,
  isolated on-disk property saves, PDF dispatch, and unsupported-format errors.
- `php docs_factory/tests/cover_pages_pdf_test.php` verifies real page assembly,
  vector text, page counts, matching geometry, named destinations, and bookmarks.
- `php docs_factory/tests/cover_pages_conversion_test.php` runs the actual
  converter in isolated CLI sessions/publication folders, including R/LaTeX body
  rendering and failure retention. It requires the configured publishing tools.
- `cover_back_browser_test.js` verifies independent editing/export/save/reopen
  in a temporary signed-in tab; composition and YAML saves are intercepted.
- Open `docs_factory/tests/cover_text_layout_test.html` on the application host
  while signed in for the preview/export text-layout checks.
- With Publication Properties open in the application, load
  `docs_factory/tests/cover_editor_browser_test.js` and call
  `runCoverEditorInstanceTests()` for temporary side-by-side rendered editor checks.
  The fixture disposes its editors and does not save cover or profile data.
- In a temporary signed-in tab with an existing front cover open, load
  `docs_factory/tests/cover_back_browser_test.js` and call
  `runCoverBackBrowserTests()` for back editing, nested keyboard routing,
  enable/disable, and YAML save/reopen checks. The save request is intercepted;
  no publication files are changed.
- `php docs_factory/tests/vector_cover_test.php`
- `php docs_factory/tests/compose_cover_pdf_test.php`

## Educational organization referral links

Use `?edu_id=cai` or `?edu_id=echo` on the profile page to select an educational
organization, for example `/pages/profiler_form.php?edu_id=echo`.
The landing page `index.php` also captures and remembers this parameter.
On `index.php`, a recognized URL or remembered identifier displays a member
welcome banner and the organization's logo at 250px wide above the introduction.
Without an identifier, the banner stays hidden; the default organization alone
does not enable it.
The registry is `$educational_organizations` in `../config.php`; `$default_edu_id`
selects CAI when initializing a new profile without a remembered identifier.
Registry entries currently contain `edu_org`, `edu_org_abbrev`, and
`edu_org_logo`. These values and `edu_id` are exposed as normal
`fields[name].value` entries for template evaluation and profile saving.
Additional string-valued fields added to registry entries are exposed in the
same way; use unique organization-related field names to avoid profile-field conflicts.

A recognized organization URL identifier replaces the profile's organization as
a complete set and is remembered in this browser. Without such an identifier,
saved profile values are restored; a recognized saved identifier refreshes the
organization fields from the registry. Profiles without a recognized saved
identifier retain their saved values, including blanks. Only new profiles are
initialized from the remembered identifier, then the configured default.
Unknown identifiers are reported in the browser console and ignored. Storage
failures are also reported; an explicit URL identifier still works for that page.
Only `edu_id` selects an organization from the URL; names and abbreviations are
not accepted as URL configuration.

Use `?edu_id=null` to clear the browser's referral branding. This selection is
remembered until another recognized organization is selected: the landing-page
banner stays hidden and new profiles start without an organization instead of
using the default. Existing saved profiles retain their own organization values,
including when opened through the `null` link.

Logo values are filenames, such as `logo-cai.png`, with website assets stored in
the repository's root `images/` folder. Website code can use `/images/` followed
by the configured filename. Document templates must supply a document-appropriate
path and include the logo asset in their package; a filename alone is not a
portable document image path. Existing Directors Handbook calculated expressions
still assign their own `images-md/` logo paths.

Run the focused tests with `node docs_factory/tests/ed_org_capture_test.js`
from the repository root. Set `PHP_BIN` to your PHP executable if not using the
configured MAMP installation.

## The Published Guides

The Users Guide, Authors Guide, and Administrators Guide are assembled by the
`HOA_Directors_Survival_Kit` author template at:

```
docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/
```

Edit chapter files **directly there** — there is no separate source folder and no sync step.
The master files at the template root, `Users Guide.md`, `Authors Guide.md`, and
`Administrators Guide.md`, each contain an ordered list of `{requireOnce("...")}` calls — the same composition primitive
`Directors Handbook.md` uses. Reading order for each guide is defined once, in that list;
because order lives in the master file instead of the filename, chapter files are **not
numbered**, and the same chapter file can be required in a different position — or by
another guide — without renaming anything.

* **sections/admin/** — Administrators Guide chapters (the canonical home for anything
  jurisdiction-aware — the Jurisdiction Context Engine / Adaptive Topics):
  + `Jurisdiction_Context_Orientation.md` — Plain-language start-here chapter: what the Jurisdiction Context Engine is, the vocabulary it uses, and how legal content flows from research to a generated document. Read this first if you are new to the system.
  + `Technical_Guide.md` — Architecture and maintenance reference. Start here if you maintain the subsystem.
  + `Adaptive_Topics_User_Guide.md` — Operator workflow chapter, shared with the Authors Guide.
  + `Rollout_Workflow.md`,  `Utility_Inventory.md`,  `Cross_Jurisdiction_Access_Strategy.md` — How to populate and expand jurisdiction coverage, and the CLI utilities that support it.
  + `Topic_Subtopic_Taxonomy_Guide.md`,  `Verify_Source_Process_Guide.md`,  `Composition_Tier_Implementation_Guide.md` — Deep-dive companions to the Technical Guide and Adaptive Topics User Guide.
  + `Architecture_Diagrams.md` — Rendered illustrations for the Technical Guide and Composition Tier Implementation Guide.
  + `Template_Catalog_Administration.md` — Showing, hiding, and featuring templates in Create Documents from Site Administration.
  + `Backups_and_Server_Health.md` — Site Administration's backup, restore, and error panels, written for administrators without a technical background.
  + `Server_Deployment_Guide.md` — Cookbook-style production deployment/ops guide for administrators without a technical background.
  + `Server_Deployment_Technical_Reference.md` — Engineering companion to the above: architecture decisions, TLS setup, database migrations, backups, the dashboard job service, troubleshooting. Update both together when the deployment process changes.
* **sections/author/** — Authors Guide chapters:
  + `App_User_Guide.md` — The main manual for operating the app.
  + `AI_Phase0_Operator_Runbook.md` — Checklist for verifying AI Phase 0 configuration and connectivity.
  + `Cover_Normal_Mode.md`,  `Cover_Author_Mode.md`,  `Cover_System_Internal_Reference.md` — Cover subsystem: end-user guides for both modes, plus an internal troubleshooting reference.

  Cover Builder text uses one SVG renderer for the editor, saved SVG, and export fallback. Text coordinates identify the text-box origin. Legacy/wrapped text places the first baseline one font size below it; single-line fitting anchors the font's capital top or uses a captured fixed baseline. Saved SVGs retain box coordinates and baseline offsets. Nonempty Text edits create a cover-only override, stored as `data-text-override`; clearing releases it, including stale empty overrides in older SVGs. Linked text resumes publication-field substitution on load; unlinked text restores `data-cover-original-text` when available. To verify fitting, baseline capture, and save/reopen behavior, run `node docs_factory/tests/cover_editor_test.js` and the scratch `runCoverTextFittingTests()` browser checks. For preview/export alignment, wrapping, and zoom, open `docs_factory/tests/cover_text_layout_test.html` on the application host while signed in. These checks do not save profiles or cover assets.

  Cover composition generates the downloadable PDF from the saved SVG first, preserving vector text and artwork. Text alignment is resolved into explicit line-start coordinates in the shared SVG renderer, avoiding PDF-renderer text-anchor offsets for centered and right-aligned lines. Raster-to-PDF is a logged fallback only when vector generation is unavailable or fails. Previously composed PDFs must be regenerated by saving the design in Cover Builder to pick up renderer changes; publishing the document alone does not refresh these download assets. Run `php docs_factory/tests/compose_cover_pdf_test.php` to verify downloadable PDF text, photos, page size, and raster fallback.
  Image localization and saved-photo URL rewriting preserve the editor's image position, dimensions, transforms, clipping, and fitting mode. They must not reset `x` to zero or impose right-aligned fill. The composition test also compares rendered pixels before and after front/portable SVG persistence; `cover_saved_photo_test.php` checks geometry preservation for linked and embedded background images.

  Primary cover images are encoded into a temporary file in the cover folder and then renamed over the saved image, preserving existing permissions. Encoding failures leave the previous image intact, remove the temporary file, and report the image writer's error. Run `php docs_factory/tests/cover_image_write_test.php` for JPEG/PNG replacement and failed-write preservation.

  Centered and right-aligned cover text uses explicit per-letter positions, like horizontally scaled and tracked text. This prevents PDF font-run width differences from shifting visible text away from its intended alignment when the page is resized. Run `node docs_factory/tests/cover_text_pdf_alignment_test.js` to measure the actual PDF text bounds against a two-point tolerance, rather than checking SVG alignment attributes alone.

  HTML publishing embeds the bundled cover font faces used by saved SVG text inside the SVG itself. Font discovery reads text and tspan presentation attributes, inline styles (including Illustrator font-family lists), and inherited inline/attribute settings. An SVG displayed as an image cannot inherit the page's web fonts; embedded font bytes preserve its typography without a Google Fonts request or a local font installation. Saving a cover updates its artwork assets, not an already generated HTML document: run Test Publish with HTML selected to regenerate that document. Run `php docs_factory/tests/vector_cover_test.php` to verify embedded font bytes and unchanged source artwork.

  For cover-only publications (such as binder inserts), leave the Markdown body empty and enable a saved cover in Publication Properties. PDF publishing uses that cover as the complete PDF, without rendering a blank body page. HTML publishing uses the normal HTML renderer and inserts the saved cover, including embedded SVG fonts. Author Test Publish accepts an empty generated body for PDF or HTML when a cover is enabled and configured; it skips the body assembly cache and lets the converter validate the saved artwork. Other empty generation results remain errors. YAML front matter and whitespace do not count as body content. A missing or unreadable cover produces an explicit error instead of reusing an old publication. Enabled cover backs are included in PDF and HTML. Documents with body content retain the normal rendering and cover-prepending workflow. Run `php docs_factory/tests/vector_cover_test.php` to validate cover-only output alongside the other vector-cover publishing checks, `php docs_factory/tests/cover_pages_conversion_test.php` for actual front/back PDF and HTML conversions, and `node docs_factory/tests/publication_preparation_cache_test.js` for Test Publish routing.

  Create Documents identifies customized cover-only entries from their empty Markdown body and enabled cover settings,   honoring the manifest's YAML mapping. These cards default to no AI enhancement and offer Create & Customize Cover. Creation copies the template, prepares the Publish table behind a loading screen, and opens Publication Properties directly; it does not send an empty document through the body editor or AI pipeline. Save closes back to Publish; the upper-left Return button and Cancel close without saving Publication Properties. Other customized documents retain Create & Edit. Run `node docs_factory/tests/cover_only_creation_test.js` and `node docs_factory/tests/publication_delivery_test.js` for classification, navigation ordering, and failure recovery.

  In normal mode, Publication Properties displays only the customization section, starting at Date, regardless of the saved Customized setting. Catalog details, publication identity/author fields, AI permission, delivery settings, and download management remain hidden. Their values remain available to Cover Builder, but a normal-mode save preserves the original hidden metadata and delivery permissions. Author-mode visibility and editing are unchanged.

  For normal-mode cover-only publications, the format note, table-of-contents/index controls, and section-numbering controls are hidden as a group. Date and Cover Builder remain available. Detection reads the selected Markdown body and enabled cover settings independently of AI permission; author mode and documents with body content retain these controls. Hidden controls remain initialized so their saved settings are retained. Run `node docs_factory/tests/publication_cover_only_properties_test.js` for detection regressions.

  Opening Publication Properties marks that publication's entire Publish table section with the current mode's lightest theme color (`$color_lightest_norm` or `$color_lightest_dev`), independent of the publication accent. Opening another publication clears the previous highlight. Companion titles no longer have a separate colored band in Publish. Run `node docs_factory/tests/publication_row_highlight_test.js` for selection and theme wiring checks.

  The legacy Special Author Overrides controls have been removed from Publication Properties. The Directors Handbook uses its definition-driven Template-Special Settings instead. Existing legacy override data is preserved, including inactive values, and the settings resolver still migrates active legacy values. Saving other publications does not create new legacy override blocks.

  Publication Properties offers Pre-published, Customize, and Allow AI Enhancement. Pre-published serves existing Word/PDF downloads; Customize controls expression and include evaluation for other publications. Disabling Customize preserves the codes in Markdown and metadata and warns before creation or publication. AI enhancement requires Customize and retains its saved preference while disabled. Existing `customized: false` YAML still means pre-published; `customize: false` selects conversion without expression evaluation. See [Publication Manifest Schema](Publication_Manifest_Schema.md) for details.

  Author Test Publish finalizes generated output using explicit author-mode file requests and passes the finalized relative path to preview/download. A finalization failure stops publishing instead of displaying an older output as a successful result. Run `node docs_factory/tests/publication_output_handoff_test.js` to check replacement of older output, preview paths, and failure propagation.

  Preview and Download share output discovery when no generated-file information is cached. Discovery uses the session author ID in Author mode (the association ID in Normal mode), explicit mode flags, and the selected Markdown entry's basename. It does not require an `author_id` profile field. File-check failures appear in the template row. An available-output tooltip confirms an existing file, not completion of the latest Test Publish. Run `node docs_factory/tests/template_output_discovery_test.js` for cached/uncached access, identity, filenames, and error handling.

  Cover-only PDF conversion bypasses palette temporary-file preparation and output remapping. Its response must name the PDF actually written (including the `Customized_` prefix when present); author finalization then replaces the final-named publication. Otherwise a pre-existing final-named PDF can incorrectly pass output verification and be shown instead of the new cover.

  Word publishing uses `gendocs/templates/reference_template.dotx` and applies the publication palette to a temporary copy. Heading and title colors use the dark accent; header and footer rules use the medium accent. The matching fallback colors are updated along with the Word theme. Run `php docs_factory/tests/cover_pages_conversion_test.php` to verify multiple palettes and the revision-date header through the conversion endpoint.

  PDF Preview uses the app-owned `pages/pdf_preview.html` viewer with PDF.js, rather than a browser PDF plugin. This also supports VS Code's integrated browser. Pages scroll continuously and open fitted to the available height; controls provide page navigation, zoom, fit height or width, download, and opening the original PDF externally. Load/render errors appear inside the viewer; PDF resources are released when the preview closes or changes documents. Run `node docs_factory/tests/pdf_preview_test.js` for viewer behavior checks.

  Image settings offer an SVG color using a publication accent shade or a three- or six-digit hex value. Blank retains the original. The setting is stored as the image's `fill` attribute, so each placement can use a different color without changing the source SVG. Tinting preserves visible strokes and transparency; check complex SVG artwork in Test Publish. Existing explicit `stroke_color` overrides retain their separate behavior. Run `node docs_factory/tests/markdown_image_edit_test.js` and `php docs_factory/tests/svg_image_color_test.php` for editor and cross-format checks.
  + `Adaptive_Topics_User_Guide.md` — Stored in `sections/admin/` and required from here too; shared with the Administrators Guide, single canonical copy.
  + `Jurisdiction_Author_System_Layers.md` — Visual map of legal authority layers and author/system workflow layers, for new contributors.
* **appendices/** — Currently empty of active chapters (the deployment cookbook moved to
  `sections/admin/` — see above).
* **reference-rollout/** — California source-path references published alongside the Administrators Guide.
* **diagrams/** — Editable `.drawio` sources for the images shown in `Architecture_Diagrams.md`. Re-export after editing:

```bash
  drawio -x -f png -t -o "../images-md/<name>.png" "<name>.drawio"
```

* **images-md/** — Rendered images (including the diagram PNGs) and cover artwork used by published chapters, referenced as `images-md/<file>` from any chapter.

Either guide's master file may `{requireOnce(...)}` a chapter from either folder. That is how
a shared chapter — the Technical Guide excerpt and the Adaptive Topics User Guide — is stored
once and published in both guides, with no duplicate copy to drift.

To add a chapter, create the file in `sections/admin/` or `sections/author/` and add a
`{requireOnce("sections/.../ChapterName.md")}` line to the relevant master file, in the
position where it should appear. No other code change is needed.

### Links between published chapters

Keep chapter links in Markdown source form, relative to the chapter containing
the link (for example, `Technical_Guide.md#layer-separation`). During generation
and Test Publish, included chapters receive source-boundary comments. After assembly,
the system removes pairs that are not needed to resolve existing chapter links, and
removes leading blank lines. It keeps both the source and destination boundaries
for links to Markdown chapters, including reference-style links and nested includes.
The cleanup uses the same Pandoc link parser and path resolution as publishing.
The publishing converter runs `docs_factory/gendocs/lua_filters/chapter-links.lua` before
heading-formatting filters. It uses Pandoc's heading IDs to turn links to chapters
actually included in that publication into internal links. A link without a
fragment goes to the chapter's first heading; a link with a fragment goes to that
heading, including when another chapter caused Pandoc to suffix its ID.
Existing template-root paths are also recognized when no source-relative chapter
matches; filenames alone are never used to guess a destination.

External URLs, images, existing fragment-only links, and links to chapters not
included in the publication are unchanged. Links to absent chapters therefore
still need an independently published destination; publishing does not invent
one. An unknown fragment in an included chapter produces a Pandoc warning rather
than silently redirecting to the wrong heading.

Remaining source-boundary comments are removed from published output. Do not delete them
from generated Markdown that will be published again; they are needed for existing
chapter links. New links to headings in an assembled document can use ordinary
fragment links. Existing generated
documents need to be regenerated from their master template (or Test Published
again) to obtain the source context and corrected links; merely reopening old
HTML does not update it.

Run the focused regression test with
`php docs_factory/tests/run_tests.php chapter_links` (requires Pandoc).

### Guide table typography

The Author and Administrator guide YAML settings opt into `table_font_size: 10pt`
and `flowing_inline_code: true`. PDF tables use the specified size within a local
group, so following prose retains its normal size. HTML uses table-scoped CSS
for header cells, body cells, and inline code; DOCX uses explicit text-run sizes
inside table cells. Table defaults and overrides apply to all three formats,
without resizing surrounding prose. Inline code in PDF retains its gray
background but can wrap at the available column width without forcing a line
break after each snippet. Other publications retain their existing behavior.

Use a fenced Div around a table for an override:

````markdown
::: table-9pt-20-60-20

| Role | Path | Visibility |
| --- | --- | --- |
| Base | `some/long/path.md` | Yes |

:::
````

Use `::: table-9pt` for size alone or `::: table-widths-20-60-20` for widths
alone. These class-only markers do not introduce braces that the template
expression engine might evaluate. Font sizes accept whole points from 8pt through
24pt; column widths are positive integer relative weights, one per column. Widths apply to
all output formats; font sizes apply to PDF/LaTeX, HTML, and DOCX.
Prefer whole-table sizing to inconsistent cell or row sizes. Start with 10pt
and use 9pt only when wrapping and column proportions are insufficient.
Run `php docs_factory/tests/run_tests.php guide_table_typography` after changes.

### Brace safety when documenting template syntax

PDF inline-code formatting in `gendocs/lua_filters/place-image.lua` escapes LaTeX-special
characters, including currency signs and percent signs. Keep code examples
literal in Markdown; do not add LaTeX escapes inside backticks to work around PDF
formatting. Run `php docs_factory/tests/run_tests.php inline_code_latex` after
changing this formatting (requires Pandoc).
In plain prose outside code spans, write currency with an escaped dollar sign
(for example, `\$200`) so Pandoc cannot interpret it as the start of inline math.
This does not apply to dollar signs inside code spans or template expressions.

These guides document template syntax, so they will contain literal text such as `{assn_ID}`

or `{ifThenElse(...)}` . Because these chapters are now processed by the real expression engine
when the guide is generated (not just mirrored as plain markdown), **any such example must be
fenced** — wrapped in a ``` code block — never left as bare inline text. The expression engine
protects fenced code blocks but does not protect inline code spans (single backticks); a bare
`{token}` outside a fence will be evaluated and silently replaced, and a lone unmatched `{` is
especially dangerous because the scanner spans newlines and can swallow the rest of the
document up to the next `}` . There is no longer an automatic neutralization step — this is now
the author's responsibility at write time.

### Why direct-edit instead of a separate source tree

Until 2026-08-20 these chapters lived in a separate `Documentation/author_guide/` and
`administrator_guide/` tree, mirrored into the template by a sync utility on every edit. That
utility is retired. Two real bugs came from the split (a stale-file prune gap, and a source/
target folder-name mismatch that made cross-guide links unresolvable after publish), and a
third incident — an editor autosaving a still-open tab onto an already-renamed path —
resurrected deleted duplicate files after the fact. None of these failure modes are possible
when there is only one copy.

## Key Files (this folder)

* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Jurisdiction_Context_Orientation.md**
* Purpose: Plain-language orientation to the Jurisdiction Context Engine for readers with no prior exposure to this system, including a glossary of its unusual vocabulary (Adaptive Topic, jurisdiction fallback chain, system vs author layer).
* Scope: Read before the Technical Guide or the Adaptive Topics User Guide.
* Notes: Keep this in sync if core vocabulary or the resolution flow changes; it is intentionally simpler prose than the Technical Guide.
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/admin/Technical_Guide.md**
* Purpose: Canonical maintainer entry point for the Jurisdiction Context Engine — architecture, resolver behavior, taxonomy, and safe-change playbooks.
* Scope: Supersedes the older "AI Legal Inserts" and "AI Legal Research and Language Synthesis" documentation sets, which were absorbed and removed under the Source Assimilation Rule below.
* Notes: Resolve any conflicting guidance across the admin chapters in favor of this file.

### Source Assimilation Rule

When material from an older or duplicate document is folded into a canonical chapter:

1. Validate that the source text still matches current implementation and terminology.
2. Merge the validated material into the canonical destination document.
3. If a source file is substantially absorbed, delete it rather than keeping duplicate prose in two places.
4. Retain only genuinely distinct source files (for example: active runbooks, schemas, or appendix references).

* **AI_Review_Log_Schema.json**
* Purpose: Defines required structure for AI review records (source checks, recommendations, human decisions, evidence, model metadata).
* Scope: Intended for backend validation and long-term audit consistency.
* Notes: Keep schema versioned; add fields in backward-compatible ways when possible.
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/AI_Phase0_Operator_Runbook.md**
* Purpose: Provides operator-level verification steps for Phase 0 status and connection testing.
* Scope: Day-to-day validation and troubleshooting guidance.
* Notes: Keep aligned with UI labels and backend action names.
* **docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/Jurisdiction_Author_System_Layers.md**
* Purpose: Helps new contributors separate legal authority hierarchy from template authoring/publishing workflow.
* Scope: Fast orientation aid and shared vocabulary for debugging and architecture discussion.
* Notes: Keep diagrams simple and update object notes when folder or workflow responsibilities change.

## Guidelines

* Keep durable, current technical references here; use the local
  `Documentation-Private/Construction_Notes/` archive for internal working notes.
* Use clear, descriptive filenames for all documents.
* When a feature is finalized, migrate its documentation to a top-level .md file or integrate into the comprehensive system manual.
* Keep machine-readable specs (JSON Schema, sample payloads) at the top level of `Documentation/` unless they are experimental, in which case use the local construction-notes archive.
