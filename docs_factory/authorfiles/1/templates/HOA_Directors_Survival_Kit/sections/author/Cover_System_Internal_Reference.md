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

## Known Related Risks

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
