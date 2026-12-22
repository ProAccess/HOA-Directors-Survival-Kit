# Publication Manifest Schema (`_publications.json`)

## Overview
The `_publications.json` file in a template folder defines all publication variants available for that template. Each variant can have distinct output configurations, intended audiences, and publication metadata.

### Registering and selecting publications

A variant is a separately publishable Markdown master, not necessarily a revision
of another document. In Author Mode, choose **File → New Publication Variant**
while a file in the template is open to create and register a master in that
template. Use a visible `.md` filename without a `#` character, which the editor
interprets as a URL fragment. Choose its type; **Internal** keeps it out of Create Documents.
The new variant receives separate YAML properties seeded from the current
primary, and the existing primary selection is unchanged. Review those copied
properties before publishing.

To register an existing Markdown master instead, save it in the template folder,
then check **Primary Publication** in the editor and confirm. This registers the
entry and creates its separate YAML properties if needed. The checkbox
distinguishes a publishable master from an included chapter; it does not make
every checked file the manifest's default.

Select the variant on the Publish page before editing its publication properties
or using Test Publish, Preview, or Download. The manifest's `primary_publication`
sets the default selection; it does not override a different selected entry.
New YAML properties may be seeded from the default publication, so review the
title, subtitle, description, and cover before publishing.

Generated-output records are scoped to the template, Markdown entry, and format.
Preview and Download must not reuse another variant's output. Older folder-only
output records are ignored; existing output files can still be discovered for
the selected entry without republishing.

Packaged `examples/` files remain in the catalog for Create Documents previews
and fixed downloads. They are not copied into a user's new document folder.
Test Publish creates a unique temporary Markdown file for each run without
replacing an existing file. Packaging excludes these temporary files and their
outputs. For compatibility with older Test Publish files, packaging also
excludes legacy `Customized_` intermediates and rejects manifests where a
legacy intermediate name is also a publication entry.
Catalog examples use PDF. Packaging excludes HTML examples and their resource
folders, while ordinary HTML output and Test Publish remain available. Existing
packages must be rebuilt and resubmitted to remove their previously packaged
HTML examples; source Test Publish files are not deleted.
Publishing prepares a separate Rmd for each run and replaces the final output
only after that run succeeds. Concurrent runs targeting the same output each
produce a complete file; the last completed replacement is the one available
at the shared output path. When automatic cleanup is enabled, each PDF run's
palette-patched temporary input is removed on success or failure.
For Test Publish PDF and Word outputs, the final output and catalog download
are finalized together under a per-output lock. If the final replacement fails,
the previous download is restored. The two paths are separate files, so they
cannot be replaced in a single filesystem operation.
Test Publish checks that the selected profile and preparation settings remain
unchanged from validation through conversion preparation. If they change,
publish again; jurisdiction is captured with the prepared publication.
For customizable publications, packaging restores marked cover text to its
saved expressions while preserving the authored layout. Matching rendered
PDF/image siblings are omitted from the package; the author's source files and
catalog examples are not changed. Packaging stops if it cannot safely restore
marked text, a recognized legacy field contains rendered text, or an omitted
asset is referenced by other cover artwork. These checks cannot identify all
profile data embedded in unmarked text or images, so authors must review
legacy cover artwork before submitting it.

When a reader creates a document, its copied publication properties and cover
artwork remain attached. In normal mode, copied cover and background-image
references resolve to that document's own files, including references saved
with an author's development-site address. A missing copied image does not
silently substitute the author's image.

The Publish page remembers the last **Legal optimization** choice separately
for each variant in workspace storage, including across reloads. A publication
without a saved choice starts checked. If its properties disallow AI enhancement
or mark it as a fixed download, optimization stays off without erasing the saved
choice; that choice is restored when optimization becomes available again.

## Publication types

Each manifest publication has a `type` (omitted means `publication`):

| Type | Meaning | Catalog behavior |
|---|---|---|
| `publication` | A document users generate (handbooks, policies) | Listed in Create Documents with the legal-review notice |
| `companion` | A Special supporting item, such as binder cover and spine inserts | Listed after publications with its own Special label and description, without the legal-review notice |
| `internal` | Never offered to users (the Authors and Administrators Guides) | Not submitted; a template whose publications are all internal is rejected, and `deploy-template.sh` asks for `--source-only` |

Catalog submission stores the type in `publications.pub_kind` and refreshes it on every
submission. Current templates: Directors Handbook `publication`; Directors Binder Cover
Art Inserts `companion`; HOA Directors Survival Kit (both guides) `internal`.

### Special template settings in Publication Properties

In author mode, **Publication Properties** has a **Special** checkbox immediately
above Title and Subtitle. It is unchecked for ordinary publications. Checking it
opens a small panel with an optional **Label** and optional **Brief description**.
There is no word-count limit on Label. Nonempty values replace the displayed
catalog title and subtitle respectively; blank values retain the original text.

Saving properties sets the selected manifest entry's `type` to `companion` when
checked, or `publication` when unchecked, and saves `special_label` and
`special_description` in that entry. These are catalog presentation settings,
not the manifest's existing publication `label` or the document's YAML title,
subtitle, or description. Unchecking Special retains its text for later reuse.
Internal entries have a disabled checkbox and remain `internal`.

The YAML and manifest are saved together: YAML is staged before the manifest is
updated, and a failed YAML commit rolls back the manifest. A legacy template
without a manifest gets a single-entry manifest for the selected Markdown/YAML
pair on explicit properties save; malformed existing manifests are not replaced.

Repackage and resubmit to update the public catalog. The package carries these
manifest fields unchanged. Create Documents reads each submitted entry's Special
text from its deployed manifest and displays **Label — Brief description**
immediately above that item, without a shared Companion heading or horizontal
rule. Text is escaped and is not interpreted as HTML or template expressions.
Either field can appear on its own; the separator appears only when both are
supplied. With neither field, no heading is displayed and Special coloration
is retained. These optional fields do not replace the required YAML Description.
Normal-mode document properties do not edit Special classification.

Run `PHP_BIN=/path/to/php node docs_factory/tests/special_publication_test.js`
for persistence, validation, catalog rendering, and properties-control regressions.

### Available publishing formats

Publication Properties shows **Available downloads:** when **Pre-published**
is checked, with **Word (.docx)** and **PDF (.pdf)** indicators. These report
ready-made downloads, not publishing formats. Hover over the group label for its purpose, or over the Special checkbox and label for its
classification explanation. Publication Properties tooltips render above the
dialog; the format-group label also supports keyboard focus.

Save Publication Properties records a top-level `available_formats` array in
the selected publication's YAML file, not in the manifest:

```yaml
available_formats:
  - docx
  - pdf
```

At least one download format must be selected for fixed publications. Publications
without this property offer Word and PDF. Customized publications retain hidden
download choices without applying them. The publishing dropdown is independent
of this list in both normal and author modes, including when switching variants.
HTML remains available for web publishing; there is no Web download checkbox.
Older lists containing `html` retain their Word/PDF choices but do not offer an
HTML fixed-download button. Download changes do not change the preferred
publishing format or delete existing outputs. Other format-specific YAML
settings are retained.

Run `node docs_factory/tests/publication_available_formats_test.js` for the
properties, defaults, validation, dropdown, and variant-selection regressions.

### Publication delivery and customization

**Pre-published** offers existing Word and/or PDF files for download instead of
creating a document. At least one nonempty download is required. Checking it
disables **Customize** and **Allow AI Enhancement** and hides publishing
properties without deleting their values.

Otherwise, **Customize** controls whether profile expressions and include
markers are evaluated. When it is unchecked, the original Markdown and metadata
are converted without evaluating them. A warning offers the choice to cancel
or continue: customization codes may appear in the output, which may not be
suitable for normal use. Markdown rendering may change how those codes look.
**Allow AI Enhancement** requires Customize because it enhances Adaptive Topics
during expression evaluation. Its saved preference is retained while disabled.

For compatibility, the top-level YAML property `customized: false` continues to
mean Pre-published, not conversion without evaluation. The new `customize: false`
disables expression evaluation for a publication that is not Pre-published.
Missing properties preserve the former defaults: creation with customization.

Create Documents uses a responsive entry header: titles and subtitles wrap to
their full height, actions sit at the top right (above titles on narrow screens),
and the complete byline spans the remaining width below, right-aligned. Page
margins reduce below 1200 pixels and again below 768 pixels. Create & Edit sits
beside AI enhance, using the theme's lightest background and darkest text, with
the light background on hover or keyboard focus.

Each entry has its own actions; there is no separate Select checkbox or selection
column. Create & Edit identifies the publication directly, including its author
and source template folder.

For publications with Customize enabled, catalog metadata is reevaluated after
loading or clearing a profile and whenever Create Documents is activated.
Older catalog responses cannot overwrite newer ones, and refreshes preserve
each card's AI enhance choice.

The available actions are:

- Publications that are not Pre-published have one **Create & Edit** button
  and, when permitted and customized, their own **AI enhance** checkbox.
  Create & Edit selects that publication and uses the existing
  Markdown generation and Edit-page workflow. AI choices are independent between
  cards. Creating still requires login and a complete profile.
- Fixed publications show **Download:** and Word/PDF links for their selected
  formats. They need no association profile or generation step. Missing files
  are marked **not yet published**, rather than linked to nonexistent outputs.

Successful non-proof author Word/PDF publishing stages and replaces a copy in
`examples/<entry-file-stem>.<format>`. Fixed author publishing skips the
association-specific template-generation and AI-enhancement pipeline.
Downloads always use these published copies, never customized user documents.
Each output replaces its previous downloadable version only after successful
conversion; a failed copy retains the previous download and reports an error.
Publish all required formats before packaging or submitting a fixed publication:
both operations reject missing or empty fixed-download files.
Repackage/resubmit after changing delivery settings or published downloads.

Authors can also import ready-made downloads in Publication Properties.
**Choose/replace download files** opens the native system file chooser with
PDF/DOCX multi-selection. Instructions ask users to select both versions, or one
if only one is available. Checking Pre-published displays this guidance when no
downloads exist; opening the native chooser requires clicking the button.
Selected files are uploaded from the user's computer. Browser privacy prevents
automatic discovery of unselected neighboring files. Uppercase format extensions
are supported. Original files are never renamed or modified.

Imported copies use `examples/<entry-file-stem>.pdf` and
`examples/<entry-file-stem>.docx`. **File base name** is permanently read-only and
displays that destination stem. The read-only format checkboxes indicate nonempty
files actually present, checked on opening and again before saving. These use the
standard themed checkbox appearance without disabled-state fading; mouse and
keyboard activation cannot toggle their reported availability. A Word-only
import does not generate a PDF preview; existing complementary downloads
remain available. Empty files, upload errors, unsupported formats, and duplicate
formats stop the upload before copying. Each replacement is atomic; a later copy failure is reported and
the successfully copied formats are refreshed so the author can retry.

Canceling the picker leaves the properties dialog open; saving a fixed
publication still requires at least one real download. Copies are made immediately,
so closing properties without saving does not undo file replacements. Save
Publication Properties and repackage/resubmit to update the public catalog.
The left-side Examples area is available for both customized and fixed
publications, showing the existing PDF example, never HTML or Word. Fixed
publications retain their separate PDF/Word Download actions. Catalog
retirement uses the same existing folder-level workflow for fixed and customized
publications, including their examples and downloads.

On Publish, fixed publications hide the format selector, preparation rebuild,
legal optimization, Test Publish, and optimization report controls. Their actions
instead link to the actual example PDF preview and uploaded PDF/Word
downloads. Catalog Publish checks the manifest and every fixed entry's declared
download files; it does not require an HTML test output, expression validation,
or a test profile. The packaging destination reports Available downloads rather
than Formats Tested. Unpublish remains enabled only for an existing catalog entry.
Delivery settings honor the manifest's explicit `yaml_file`, including filenames
that differ from the automatically derived underscore convention.

Run `node docs_factory/tests/publication_delivery_test.js` for delivery settings,
fixed-download readiness, output replacement, card rendering, and customization
controls.

Cover Builder saves the current background-photo position and size directly
into the exported SVG while retaining its clipping shape. The photo proxy is
an editing control, not a second printed image. Export does not modify the live
background; reopening the saved cover reads its image attributes and transform,
not an empty bounding box from a detached SVG. Run
`runCoverPhotoPersistenceTests()` from
`docs_factory/tests/cover_template_preview_test.js` in an application-origin
browser page for repeated save/reopen geometry and right-margin pixel checks.

Publication Properties leaves embedded background photos in the SVG rather than
turning their data URLs into filenames. Linked photos retain their actual asset
paths, including the `path` parameter of served image URLs; saving properties
does not relocate image files. Run
`node docs_factory/tests/cover_compose_photo_test.js` for these save checks.

### Reusing publication preparation across formats

Publishing always renders the selected output format anew. It no longer needs
to repeat unchanged preparation before each PDF, Word, or HTML conversion:

- Author Test Publish reuses successfully validated and resolved document
  assembly when its inputs match the previous preparation.
- Both modes cache the prepared Rmd content separately from conversion files.
  Every conversion receives a fresh working Rmd restored from that master.
  PDF/Word preprocessing cannot modify the reusable master.
- When legal-zone optimization is enabled, the fully optimized Rmd is also
  cached for reuse across formats. Its source content, jurisdiction, legal
  packages, and processing code must still match, and each underlying legal
  zone result must remain available and unexpired. Changes to legal packages
  also invalidate the affected zone-cache context.
- Editing content, includes, publication metadata, profiles, governing documents,
  legal-package sources, AI settings, or preparation code invalidates reuse.
  Author source dependencies are checked conservatively across the available
  template trees, so an edit to another shared template can also rebuild.
- Profile checks use the profile form's input values and checkbox selections,
  not the shared expression-variable registry. Calculated variables created
  during template evaluation do not count as profile changes.
- Changing only the selected output format, `preferred_format`, or download
  `available_formats` does not invalidate assembly. Resolved metadata and
  format-specific YAML options still participate in Rmd preparation checks.
  Date-sensitive assembly is checked again on a new calendar day.

Each publishing row has **Rebuild prepared document**. Check it to rerun
preparation even when inputs are unchanged; uncheck it to allow automatic reuse.
The customization and legal/AI tools retain their own internal cache rules.
This control does not promise a new AI response or refresh external legal sources.

Cache records live in private `hoakit-publication-preparation-...` directories
under PHP's system temporary directory, outside the web-served tree. Each
directory is keyed by the canonical mode-specific document/template storage root.
They are not publication assets or downloadable examples. Records are atomically
replaced, content-integrity checked, and remain available after temporary
Markdown/Rmd artifacts are cleaned up or the page reloads. A system temporary-file
purge safely causes fresh preparation, not lost source documents. Cache errors
and input changes during preparation are reported rather than silently
publishing stale content.

Run `node docs_factory/tests/publication_preparation_cache_test.js`
and `php docs_factory/tests/publication_preparation_cache_test.php` for routing,
dependency invalidation, PDF-to-Word/Word-to-PDF master restoration, forced
rebuilds, and error handling. These tests isolate preparation and use a render
stub; they do not benchmark full document conversion.

## Packaging and catalog submission

Packages require a valid `_publications.json`. Packaging validates every
publication's Markdown entry and YAML file, then includes the manifest and
publication files unchanged in the package folder and ZIP. Catalog submission
creates or updates one catalog entry per manifest publication, reading each
publication's own `yaml_file` for its title, subtitle, and description. It never
infers a YAML filename from the template folder name. Publication metadata
remains in YAML; the manifest identifies the files and stores classification and
Special catalog presentation settings.

Packages also include the template's `common/` shared content copies, and
packaging is blocked while any copy differs from the author's `common_content/` folder or a
referenced shared file is missing. See "Common content folder" in
[README.md](README.md).

**Finalize Publication Info** opens Publication Properties for the selected
manifest entry, including companion publications. Packaging retains the full
relative Markdown path; the properties dialog receives the entry filename so
the template folder is not duplicated during manifest or YAML lookup.

Author validation records persist in the same browser and are rechecked against
the recorded Markdown files and dependencies before reuse. A successful Package
Template operation also records fingerprints on the authoring machine. On a
later visit, the app restores package readiness only when the packaging inputs,
package folder, ZIP, and shared content still match. Changes require packaging
again; missing or changed validation files require validation again. Packages
created before readiness records were introduced must be packaged once more to
establish a verifiable record. Publishing status remains separate for the local
and live catalogs.

### Catalog identity

Each row in the `publications` table is identified by author
(`pub_author_ID`), template folder (`pub_template_folder`), and manifest
publication id (`pub_publication_key`); the database enforces uniqueness.
`pub_filename` stores the manifest's entry file. Create Documents copies the
template from `pub_template_folder` and opens `pub_filename`; it no longer
derives folder or file names from the title. Entries without identity, with an
unsafe folder name, or whose entry file is missing from the catalog folder are
not listed.

Resubmitting a template refreshes title, subtitle, description, and entry file
but keeps each entry's `pub_id` (referenced by usage history) and its enabled
setting. A new entry starts enabled only when its metadata passes validation.

A user's document is saved under the entry file's name, in a folder named with
the entry file's stem (`Directors Handbook.md` -> `Directors_Handbook`).
Packaging and catalog submission require:

- Each entry file is a Markdown file in the template folder. Spaces, hyphens,
  underscores, and other punctuation are allowed.
- Each `yaml_file` identifies a file in the template folder ending with
  `_YAML.yaml`. Explicit mappings preserve existing names, including hyphens;
  only omitted mappings use the derived name, e.g. `Directors_Handbook_YAML.yaml`.
  Duplicate YAML mappings are rejected.
- `template_id` is derived from the template folder name
  (`Directors_Handbook` -> `directors_handbook`). This catches a manifest copied
  from another template without being updated.

**Deployment:** migrations `0002_add_publication_catalog_identity.sql` and
`0003_backfill_publication_catalog_identity.sql` add the identity columns and
fill them in for the Directors Handbook and Binder entries. `./deploy.sh --live`
applies pending migrations right after syncing code, so new code and the schema
it needs arrive together (applied to the VPS on 2026-10-26).

Any catalog row that still has no `pub_template_folder` is not listed in Create
Documents; resubmit its template, for example with
`./deploy-template.sh <TemplateFolder>` (see the Server Deployment Technical
Reference, "Promoting Templates").

Both steps reject missing manifests, invalid mappings, missing publication
files, and file paths outside the template folder. Catalog submission validates
the package mapping before replacing an existing catalog template.
There is no fallback to the old folder-named YAML convention. Rebuild existing
packages from their author templates before submitting them again.

Catalog submission continues to preserve an existing record's enabled/disabled
setting and featured position. Republishing a corrected package does not override an
administrator's decision to disable or feature a catalog record.

Submission warnings for missing Title or Description identify the field in
**Finalize Publication Info** and explain the correction sequence: **Save
Publication Properties**, **Package Template** again, then **Submit Package**.
The warning also distinguishes a successful submission from validation issues
and explains that a disabled entry remains invisible until a catalog
administrator enables it.

When validation passes but publications are unavailable, the submission message
names each unavailable publication and its catalog entry number, and explains
why users cannot see it in Create Documents. Disabled entries need
a site administrator to check **Shown** in **Site Administration > Template
Catalog**; authors cannot change that setting. Author-hidden
entries instead receive instructions to open **Unpublish**, select the entry,
and click **Show in catalog**. Neither case requires another package submission.

### Catalog administration and ordering

Site Administration (`pages/admin.php`) has a **Template Catalog** panel listing every
entry with its author, files, type, and number of documents generated from it. Per
entry, an administrator sets:

- **Shown** — `pub_enable`. Unchecked hides the entry from Create Documents; nothing is
  deleted.
- **Featured** — whether `pub_pin_order` is set; adds a badge independently of order.
- **Order** — `pub_display_order`, maintained separately within each publication type.

Checkbox changes and row moves save automatically through
`docs_factory/utilities/admin_catalog_actions.php` (admin-only, POST).
When Shown is checked but the entry cannot be listed, a small warning beneath the
checkbox explains why: the author's publishing permission (`user_info.enable_publishing`)
is off, catalog files are missing on this server, or there is no catalog identity yet.
Author withdrawal also appears here, including when Shown is unchecked. Other unchecked
entries have no warning. The warning updates after a successful change and uses
the same checks as `pages/publications.php` (`catalogEntryStatus()` in
`publication_catalog.php`).

Create Documents order: publications, then companion items under their own heading.
Companion card headers use the theme's medium shade, one step lighter than the
dark publication headers. Normal-mode publishing uses the same medium shade for a
companion-only title banner; the selected manifest variant determines the type,
including for templates that have not yet been submitted to the catalog.
Create Documents headers follow the active palette. Author-mode Test Publish
titles remain plain, without companion banner coloring or padding.
Run `node docs_factory/tests/companion_listing_test.js` for the focused styling
and variant-selection regressions.
Within each, featured entries come first in featured order (with a Featured badge), then
the rest alphabetically by title **as evaluated for the user's profile**, so a title like
`{assn_name} Directors Handbook` sorts by the association's name rather than its
expression.

Submission status distinguishes catalog-enabled, administrator-hidden, author-withdrawn,
validation issues, and failed submission. A successful notification email does not change
the catalog outcome.

### Author Publish and Unpublish

The author activity is **Publish**. **Test Publish** remains the name of the test
rendering control: creating test files does not publish to the catalog. After the
existing test-validation and PDF check pass, **Publish…** opens the packaging
destination in the main application. Submit the package there to publish it.

**Unpublish…** is available for a selected catalog entry independently of test
validation. Its destination previews every entry sharing the author/template package:
Select the catalog entry to withdraw or restore there. The default matches the
calling development root when possible; older catalog entries remain manageable
even after a development root has been renamed or removed.

- **Publish updated version…** opens the same packaging flow, without first
  withdrawing the old entry. Existing test and file requirements still apply.
- **Temporarily withdraw chosen entry** affects that entry alone. **Restore to
  catalog** reverses author withdrawal, but never overrides administrator visibility
  or publishing permission.
- **Unpublish/remove entire distributed package…** requires confirmation of the
  complete affected-entry list. It removes the distributed files and all catalog
  rows for that package, not author development files, member documents, or
  publishing history. Shared retirement cleanup records any failure durably; a
  failed removal remains frozen for administrator retry, not scheduled source deletion.

Both destinations place **← Return to Publish** near the top. This is an application
transition, not browser Back: preserve author mode, the calling template/root entry,
format, live form/filter/expanded-row state, focus, and scroll position. Future
destinations reached from Publish should follow the same convention.

Migration `0009_publication_author_withdrawal.sql` adds `pub_author_withdrawn`
independently of administrator-owned `pub_enable` and `pub_pin_order`. Web and CLI
resubmission preserve all three settings; restoration is explicit. Retirement
cancellation restores administrator settings without clearing author withdrawal.
Author requests use session identity, refreshed account permissions, CSRF, the
author-scoped advisory lock, and the same active-retirement freeze. The author
endpoint never accepts scheduled deletion or removes development originals.

Focused regressions: `php docs_factory/tests/author_publication_test.php` exercises
the service and real dispatcher with connection-local temporary tables and
project-local fixture files; `node docs_factory/tests/author_publication_ui_test.js`
checks destination transitions, confirmations, selected entries, and return state.
The existing publication catalog, retirement, and freeze endpoint suites cover
Create Documents, CLI promotion, administrator settings, and retirement cancellation.

## Table-of-contents setting in publication YAML

In Publication Properties, Table of Contents defaults to checked when neither
the selected output format nor the top-level YAML defines `toc`. An explicit
`false` remains unchecked. Saving applies the choice to all formats by updating
the top-level setting and existing format-specific TOC settings. Existing YAML
with differing format-specific settings retains those differences until saved.
The HTML proof preview continues to show its navigation TOC.

Word output without a cover omits the generated title block; title and date
remain in Publication Properties.

Run `node docs_factory/tests/publication_toc_test.js` and
`php docs_factory/tests/publication_toc_endpoint_test.php` for setting and
rendered-output regressions.

## Cover artwork in published files

HTML publishing prefers the saved SVG and embeds it directly as an image data
URI, including its linked photos. The cover therefore remains available when
the HTML file is downloaded or moved without its source artwork folder.
JPEG/PNG covers remain fallbacks when no usable SVG is available.

PDF publishing prefers the saved `cover.output_svg`, converted to vector PDF
with `rsvg-convert`. If the SVG is unavailable or cannot be converted, it tries
the saved cover PDF before raster assets. Asset selection and conversion
failures are recorded in the cover log.
Cover SVGs with physical width and height retain those dimensions. Otherwise,
their viewBox width and height specify the PDF page dimensions in points.
Missing or invalid dimensions are reported rather than silently selecting a
paper size. Front and back artwork must have the same physical page size.

Word publishing embeds the saved SVG as native Office SVG artwork, with a
raster fallback for older Word versions and other viewers without SVG support.
For customizable covers, both versions are rendered from the current profile;
publishing reports an error instead of using an older cover if this fails.
Cover backs are supported in PDF and HTML, not Word. Linked cover photos
are embedded in the SVG so the document does not depend on local file paths or
authenticated URLs. Photos remain raster images; SVG text and shapes retain
their vector quality. Source cover files are not modified.

## Schema Definition

```json
{
  "template_id": "string (required)",
  "template_label": "string (required)",
  "template_description": "string (optional)",
  "primary_publication": "string (required, references publications[].id)",
  "publications": [
    {
      "id": "string (required, unique, kebab-case)",
      "label": "string (required)",
      "description": "string (optional)",
      "entry_file": "string (required, e.g., 'Authors_Guide_Master.md')",
      "yaml_file": "string (optional, derived from entry_file if omitted)",
      "type": "enum (publication|companion|internal) (optional; default publication)",
      "special_label": "string (optional; Special catalog display title)",
      "special_description": "string (optional; Special catalog display subtitle)",
      "intended_for": ["string (board_members|template_authors|system_admins|normal_mode|author_mode)"],
      "output_formats": ["string (html|pdf|docx|latex)"],
      "version": "string (semantic versioning, e.g., '2.1.0')",
      "last_published": "ISO8601 datetime or null",
      "created": "ISO8601 datetime",
      "created_by": "string (user_id)",
      "sections": [
        {
          "type": "enum (section|include|appendix)",
          "file": "string (relative path)",
          "label": "string (display label)",
          "order": "integer"
        }
      ]
    }
  ]
}
```

## Field Explanations

Publication and rendering settings (title, accent color, table of contents, and so on)
belong in the publication's YAML file. The validator rejects a `metadata` object in the
manifest so there is one source for them.

### Top Level

| Field | Type | Description |
|-------|------|-------------|
| `template_id` | string | Unique identifier for the template (e.g., `hoa_directors_survival_kit`) |
| `template_label` | string | Display name (e.g., `HOA Directors Survival Kit`) |
| `template_description` | string | Brief description of what this template contains |
| `primary_publication` | string | ID of the default/main publication variant |

### Publications Array

Each publication variant entry:

| Field | Type | Description |
|-------|------|-------------|
| `id` | string | Unique variant ID (kebab-case, e.g., `directors-handbook`, `authors-guide`) |
| `label` | string | Display label for publication selection UI |
| `description` | string | Short description (shown in variant selector) |
| `entry_file` | string | Markdown filename that serves as the master for this variant |
| `yaml_file` | string | Optional YAML filename (auto-derived as `{entry_file_stem}_YAML.yaml` if omitted) |
| `type` | enum | `publication` (default), `companion`, or `internal`; see "Publication types" |
| `special_label` | string | Optional Special catalog display title; no word-count limit |
| `special_description` | string | Optional Special catalog display subtitle |
| `intended_for` | array | Audience tags for documentation/filtering |
| `output_formats` | array | Supported output formats (controls which buttons appear on Publish page) |
| `version` | string | Semantic version (e.g., `1.0.0`) — bumped on each publication |
| `last_published` | ISO8601 or null | Timestamp of last publication (null if never published) |
| `created` | ISO8601 | Timestamp when variant was created |
| `created_by` | string | User ID of creator |
| `sections` | array | Composition: which files comprise this publication and in what order |

### Sections Array (Composition)

Used by variant to declare which include files to compose into the final output:

| Field | Type | Description |
|-------|------|-------------|
| `type` | enum | `section` (main content), `include` (nested file), `appendix` (reference material) |
| `file` | string | Relative path to markdown file (e.g., `sections/01_intro.md`) |
| `label` | string | Display label for TOC/outline |
| `order` | integer | Sort order (1, 2, 3, ...) |

## Migration Path from YAML

Current YAML files (e.g., `Directors_Handbook_YAML.yaml`) are:
1. Renamed to `{entry_file_stem}_YAML.yaml` (e.g., `Directors_Handbook_YAML.yaml`)
2. Referenced in `_publications.json` as the `yaml_file` for that variant
3. Left unchanged in content (full backward compatibility)

Example:
- Old: `Directors_Handbook_YAML.yaml` (contains full YAML front matter)
- New: Still `Directors_Handbook_YAML.yaml` (same content)
- New reference in `_publications.json`:
  ```json
  {
    "id": "directors-handbook",
    "entry_file": "Directors_Handbook.md",
    "yaml_file": "Directors_Handbook_YAML.yaml",
    "type": "publication"
  }
  ```

## Example: Full `_publications.json`

```json
{
  "template_id": "hoa_directors_survival_kit",
  "template_label": "HOA Directors Survival Kit",
  "template_description": "Complete template system for creating customized HOA board member handbooks and guides",
  "primary_publication": "directors-handbook",
  "publications": [
    {
      "id": "directors-handbook",
      "label": "Directors Handbook",
      "description": "Complete operational handbook for HOA board members",
      "entry_file": "Directors_Handbook.md",
      "yaml_file": "Directors_Handbook_YAML.yaml",
      "type": "publication",
      "intended_for": ["board_members", "normal_mode"],
      "output_formats": ["html", "pdf", "docx"],
      "version": "2.1.0",
      "last_published": "2026-07-02T14:30:00Z",
      "created": "2025-06-01T09:00:00Z",
      "created_by": "1",
      "sections": []
    },
    {
      "id": "authors-guide",
      "label": "Authors' Guide",
      "description": "Guide for creating custom templates using the HOA Directors Survival Kit",
      "entry_file": "Authors_Guide_Master.md",
      "yaml_file": "Authors_Guide_YAML.yaml",
      "type": "internal",
      "intended_for": ["template_authors", "author_mode"],
      "output_formats": ["html", "pdf"],
      "version": "1.0.0",
      "last_published": null,
      "created": "2026-07-03T10:00:00Z",
      "created_by": "1",
      "sections": [
        {
          "type": "section",
          "file": "sections/01_Author_Quick_Start.md",
          "label": "Quick Start",
          "order": 1
        },
        {
          "type": "section",
          "file": "sections/02_Template_Creation_Basics.md",
          "label": "Template Creation Basics",
          "order": 2
        },
        {
          "type": "appendix",
          "file": "appendix/A1_Jurisdiction_System_Overview.md",
          "label": "Appendix A: Jurisdiction System Overview",
          "order": 100
        }
      ]
    },
    {
      "id": "admins-guide",
      "label": "Administrators' Guide",
      "description": "System administration and jurisdiction management guide",
      "entry_file": "Admins_Guide_Master.md",
      "yaml_file": "Admins_Guide_YAML.yaml",
      "type": "internal",
      "intended_for": ["system_admins"],
      "output_formats": ["html", "pdf"],
      "version": "1.0.0",
      "last_published": null,
      "created": "2026-07-03T10:00:00Z",
      "created_by": "1",
      "sections": []
    }
  ]
}
```

## Validation Rules

1. `primary_publication` must reference an existing publication ID
2. All `entry_file` values must be unique within the publications array
3. `id` values must be unique, kebab-case, and match `[a-z0-9-]+`
4. If `yaml_file` is omitted, it defaults to `{entry_file_stem}_YAML.yaml`
5. `version` must follow semver: `{major}.{minor}.{patch}`
6. `sections[].order` values should be unique within a publication (but not enforced)
7. `type`, if present, is `publication`, `companion`, or `internal`
8. A `metadata` object is rejected; publication settings belong in the YAML file

## Canonical Naming Convention (Required)

This project uses a strict one-to-one publication mapping:

1. One publishable markdown entry file -> one YAML file.
2. Include-only/component markdown files do not require YAML.
3. `yaml_file` should always be explicitly stored in `_publications.json`.

### YAML file derivation rule

Given `entry_file`, derive `yaml_file` as:

1. Remove `.md` extension from `entry_file`.
2. Normalize stem by replacing spaces/punctuation with `_`.
3. Append `_YAML.yaml`.

Examples:

- `Directors Handbook.md` -> `Directors_Handbook_YAML.yaml`
- `Authors Guide Master.md` -> `Authors_Guide_Master_YAML.yaml`
- `Admins-Guide.md` -> `Admins_Guide_YAML.yaml`

### Why explicit `yaml_file` still matters

Even with a derivation rule, store `yaml_file` explicitly so:

1. Legacy naming patterns remain supported.
2. Refactors of entry filename do not silently break publish behavior.
3. Publish workflow can validate intent directly without inference.

## Publish-Time Guardrails

At publish-time, enforce these checks before conversion:

1. `_publications.json` exists and parses as JSON.
2. `primary_publication` resolves to a real publication id.
3. Selected publication has required fields: `id`, `label`, `entry_file`, `type`.
4. `entry_file` exists on disk and ends with `.md`.
5. `yaml_file` exists on disk and ends with `_YAML.yaml`.
6. `output_formats` contains requested format.
7. `id` is kebab-case (`[a-z0-9-]+`) and unique.
8. `entry_file` is unique across publication variants.
9. `yaml_file` is unique across publication variants.

If any hard check fails, publishing must stop with a clear author-facing error.
Warnings (non-blocking) may be shown for optional metadata gaps.

## Notes for Implementation

- This schema is additive — existing YAML files continue to work unchanged
- UI layer (edit.php, publish.php) reads from `_publications.json` to populate variant selector
- Migration: One-time script converts existing single-YAML setup to manifest + YAML
- Future: Can add `dependencies` array to track which sections/includes each variant requires
