# Cover System Internal Reference

## Purpose

This reference documents how cover selection, composition, YAML persistence, and publish-time cover application work across normal mode and author mode.

## Key Finding (Root Cause Fixed)

When a user selected a new cover template (for example `cover-example-2.svg` ), the YAML field `cover_template` changed, but stale `cover.output_path` / `cover.output_jpg` / `cover.output_pdf` often still pointed to the previous cover (for example `cover-example-1` ).

Because the converter prioritizes those raster/path fields, publish could still use the old cover.

## Fix Summary

Implemented in `pages/publish.php` :
* Cover selection now uses canonical card URL (`data-url` first).
* On template selection, stale `cover.output_path`,  `cover.output_jpg`,  `cover.output_jpeg`,  `cover.output_png`, and `cover.output_pdf` are cleared from in-memory YAML mirror.
* Sibling outputs are reseeded from selected template base (`.png`,  `.jpg`,  `.pdf`) so converter resolution aligns with selected template.
* Save path (`savePublicationPropertiesModal`) now detects template change and clears stale output path when no fresh composition output exists.
* Secondary save path (`savePublicationPropertiesFromModal`) also persists selected template metadata and derived sibling output assets for consistency.

## Runtime Modes

### Author Mode
* Preferred owner path roots: `docs_factory/authorfiles/[authorId]/...`
* Template-scoped covers live under template `cover/` folders.
* Author cover templates can also live under `authorfiles/[authorId]/cover_templates/`.

### Normal Mode

* Preferred owner path roots: `docs_factory/userfiles/[assn_ID]/...`
* Document-scoped covers live under document `cover/` folders.
* User cover templates can also live under `userfiles/[assn_ID]/cover_templates/`.

## Publish-Time Cover Resolution (Converter)

In `docs_factory/utilities/convert_md.php` , DOCX cover logic now:
1. Prefers template/document local cover assets first.
2. Prefers raster assets for DOCX (`jpg/jpeg/png`), not SVG.
3. Uses PDF first-page rasterization fallback when needed.
4. Uses ZIP-level DOCX prepend for deterministic first-page placement.
5. Uses a dedicated zero-margin cover section to maximize cover occupancy.

## Text Layout, Naming, and Persistence

Cover actions are instance-scoped in `js/cover-editor-actions.js` for front and
back designs. `createCoverTextSvgElement()` supplies the preview, saved SVG,
and export layout; do not introduce separate fitting calculations.

The shared name parser accepts `-fit-wrap`, `-fit-shrink`, `-fit-line`, and
`-fit-grow`, plus `-baseline-fixed` for either single-line mode. Color and layout
suffixes may be ordered interchangeably. Fitting requires a positive-size
matching container or persisted container metadata. Recoloring and UI fitting
changes preserve compatible suffixes. Unknown or conflicting fitting modes are
errors.

Without fixed-baseline behavior, single-line text uses the selected font's
capital-height reference to anchor its top. With a fixed baseline, the renderer
uses the persisted offset from the text-box origin. UI activation captures the
current rendered baseline; an authored suffix starts at the SVG's positioned
baseline. Fixed-baseline growth may extend above the box; width and descender
space below the baseline remain constraints. Wrapped text keeps its existing
baseline and leading behavior.

Saved text metadata includes `data-fit-mode`, `data-font-size` (design size),
`data-baseline-fixed`, `data-baseline-offset`, `data-first-baseline`, container
bounds, raw `data-text`, and `data-cover-original-text`. Original-baseline
metadata from the superseded behavior is not used. Save as Template preserves
layout settings while restoring publication-field placeholders.

Nonempty Text edits set `data-text-override`; clearing releases the override.
The importer also releases stale empty overrides in older SVGs. Linked fields
resume Publication Properties substitution; unlinked text can restore its
persisted original wording. Older files without original wording cannot recover
wording that was already overwritten; use the source artwork for that case.

Illustrator's invisible encoded newline, tab, and zero-width-space characters
are normalized in names. An SVG root named `hoakit-overlays` is normalized into
a nested editable group so merging never removes the document root.

Verification: run `node docs_factory/tests/cover_editor_test.js` and
`node docs_factory/tests/cover_text_pdf_alignment_test.js`. In a signed-in page,
run `runCoverTextFittingTests()` from the browser test script. These checks cover
fitting limits, baseline capture, upward growth, persistence, override resets,
and actual PDF alignment. Do not save real cover assets during browser checks.

## Other Related Risks

* If UI state and YAML diverge (unsaved modal state), publish may still use old YAML values.
* Duplicate legacy save functions in `publish.php` require mirrored fixes when behavior changes.

## Verification Checklist

1. Open Publication Properties.
2. Select `cover-example-2` and save.
3. Reopen modal and verify status bar shows selected file.
4. Inspect YAML for coherence:
   - `cover_template` matches selected template.
   - `cover.output_svg` matches selected template.
   - `cover.output_path` not stale from old cover (unless intentionally composed).
5. Publish DOCX and confirm first page cover matches selection.

## Primary Files

* `pages/publish.php`
* `docs_factory/utilities/convert_md.php`
* `docs_factory/utilities/compose_cover.php`
* `docs_factory/utilities/list_cover_templates.php`
* `docs_factory/utilities/upload_cover_template.php`
* `docs_factory/utilities/save_cover_svg.php`
