# Publication Manifest Schema (`_publications.json`)

## Overview
The `_publications.json` file in a template folder defines all publication variants available for that template. Each variant can have distinct output configurations, intended audiences, and publication metadata.

## Packaging and catalog submission

Packages require a valid `_publications.json`. Packaging validates every
publication's Markdown entry and YAML file, then includes the manifest and
publication files unchanged in the package folder and ZIP. Catalog submission
creates or updates one catalog entry per manifest publication, reading each
publication's own `yaml_file` for its title, subtitle, and description. It never
infers a YAML filename from the template folder name. Publication metadata
remains in YAML; the manifest only identifies the files.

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
the entry file's stem (`Directors Handbook.md` -> `Directors_Handbook`); the YAML
file uses the same stem. Packaging and catalog submission therefore require:

- Each entry file is a Markdown file in the template folder. Spaces, hyphens,
  underscores, and other punctuation are allowed.
- Each `yaml_file` is the derived name, e.g. `Directors_Handbook_YAML.yaml`.
  Entries whose names reduce to the same stem (`A-B.md` and `A B.md`) are
  rejected as duplicate YAML files, since they would share a document folder.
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
setting. Republishing a corrected package does not override an administrator's
decision to disable a catalog record.

Submission status distinguishes catalog-enabled, catalog-disabled, validation
issues, and failed submission. A successful notification email does not change
the catalog outcome. The administration dashboard currently has no catalog
enable/disable control; the stored `publications.pub_enable` setting is not
editable through an application panel.

## Table-of-contents setting in publication YAML

In Publication Properties, Table of Contents defaults to checked when neither
the selected output format nor the top-level YAML defines `toc`. An explicit
`false` remains unchecked. Saving writes the top-level setting and updates the
selected format's existing output block, since format-specific values take
precedence when loading and publishing. Other formats' overrides are preserved.

## Cover artwork in published files

HTML publishing prefers the saved SVG and embeds it directly as an image data
URI, including its linked photos. The cover therefore remains available when
the HTML file is downloaded or moved without its source artwork folder.
JPEG/PNG covers remain fallbacks when no usable SVG is available.

PDF publishing prefers the saved `cover.output_svg`, converted to vector PDF
with `rsvg-convert`. If the SVG is unavailable or cannot be converted, it tries
the saved cover PDF before raster assets. Asset selection and conversion
failures are recorded in the cover log.

Word publishing embeds the saved SVG as native Office SVG artwork, with a
raster fallback for older Word versions and other viewers without SVG support.
The fallback is rendered from the same SVG when possible. Linked cover photos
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
      "type": "enum (primary|variant) (required)",
      "intended_for": ["string (board_members|template_authors|system_admins|normal_mode|author_mode)"],
      "output_formats": ["string (html|pdf|docx|latex)"],
      "version": "string (semantic versioning, e.g., '2.1.0')",
      "last_published": "ISO8601 datetime or null",
      "created": "ISO8601 datetime",
      "created_by": "string (user_id)",
      "metadata": {
        "accent_color": "string (hex, optional)",
        "preferred_format": "string (html|pdf|docx|latex)",
        "number_sections": "boolean",
        "toc": "boolean",
        "index_enabled": "boolean"
      },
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
| `type` | enum | `primary` (main template) or `variant` (derivative) |
| `intended_for` | array | Audience tags for documentation/filtering |
| `output_formats` | array | Supported output formats (controls which buttons appear on Publish page) |
| `version` | string | Semantic version (e.g., `1.0.0`) — bumped on each publication |
| `last_published` | ISO8601 or null | Timestamp of last publication (null if never published) |
| `created` | ISO8601 | Timestamp when variant was created |
| `created_by` | string | User ID of creator |
| `metadata` | object | Publication-specific metadata (accent color, TOC settings, etc.) |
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
    "type": "primary"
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
      "type": "primary",
      "intended_for": ["board_members", "normal_mode"],
      "output_formats": ["html", "pdf", "docx"],
      "version": "2.1.0",
      "last_published": "2026-07-02T14:30:00Z",
      "created": "2025-06-01T09:00:00Z",
      "created_by": "1",
      "metadata": {
        "accent_color": "#5cac34",
        "preferred_format": "html",
        "number_sections": false,
        "toc": true,
        "index_enabled": true
      },
      "sections": []
    },
    {
      "id": "authors-guide",
      "label": "Authors' Guide",
      "description": "Guide for creating custom templates using the HOA Directors Survival Kit",
      "entry_file": "Authors_Guide_Master.md",
      "yaml_file": "Authors_Guide_YAML.yaml",
      "type": "variant",
      "intended_for": ["template_authors", "author_mode"],
      "output_formats": ["html", "pdf"],
      "version": "1.0.0",
      "last_published": null,
      "created": "2026-07-03T10:00:00Z",
      "created_by": "1",
      "metadata": {
        "accent_color": "#5cac34",
        "preferred_format": "pdf",
        "number_sections": true,
        "toc": true,
        "index_enabled": true
      },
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
      "type": "variant",
      "intended_for": ["system_admins"],
      "output_formats": ["html", "pdf"],
      "version": "1.0.0",
      "last_published": null,
      "created": "2026-07-03T10:00:00Z",
      "created_by": "1",
      "metadata": {
        "accent_color": "#5cac34",
        "preferred_format": "pdf",
        "number_sections": true,
        "toc": true,
        "index_enabled": true
      },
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
