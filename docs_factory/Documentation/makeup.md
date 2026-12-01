# Markdown Makeup Lua Filter

Lightweight styling helper for paragraphs, headers, and inline form lines. Consumes `{style ...}` markers for typography/alignment and `{formline ...}` markers for inline horizontal rules. Designed to mirror the behavior of other gendocs filters (e.g., place-image, sectionator) while keeping format-specific fallbacks consistent across HTML, LaTeX/PDF, and DOCX.

The filter is `makeup.lua`. A small `facelift.lua` compatibility entry point loads it for existing documents and publication templates that still use the former name.

## Markers

### Style marker

Prefix a paragraph or header with a style block; the marker is stripped before rendering and the remaining text keeps its inline formatting.

```markdown
{style align=center size=1.2em weight=bold style=italic font="Georgia" color="#333"}
Your paragraph text with normal Markdown **emphasis** remains.
```

Supported keys:

* `align`: left | center | right | justify
* `size`: numeric factor, CSS size (e.g.,     `1.2em`,     `14pt`), or percent (e.g.,     `120%`)
* `weight`: bold
* `style`: italic
* `font`: font family (HTML/DOCX only)
* `color`: hex color (e.g.,     `#333`,     `#1a2b3c`)
* `lineheight`: CSS line-height (HTML only)
* `pstyle`: named paragraph style; currently `sandwich` (see below).
* `offset`: vertical shift (px, pt, in, cm, mm; negative raises). DOCX is normalized to match HTML/PDF: negative raises (via run `w:position` plus consuming any existing top spacing), positive lowers (extra before-spacing). Upward movement is capped by the paragraph’s available top spacing.
* Format-specific offsets: `html.offset`,    `pdf.offset`,  `docx.offset` override `offset` per format;  `offset` is used when a format override is absent.

### Sandwich paragraph

Use the named style for a short, centered paragraph with a line above and below its text:

```markdown
{style pstyle=sandwich size=12pt}A short **important** message.
```

In HTML and Word, the lines follow the content width until the text wraps. In PDF, a wrapped or multipage paragraph uses the available line width; short single-line text uses its measured content width. Line breaks, inline formatting, links, and footnotes remain part of the paragraph; PDF also supports raw LaTeX. PDF requires multiple TeX passes; if the final measurements do not converge or text overflows, publishing reports an error instead of replacing the previous PDF.

The style is for ordinary paragraphs, not headings, lists, images, or floating content. Do not combine it with a non-centered alignment. Unsupported style names, contexts, and output formats produce an explicit publishing error.

The shared settings are in [`markdown_styles.json`](../gendocs/makeup_styles/markdown_styles.json). Sandwich-specific Word and PDF helpers are in [`sandwich/`](../gendocs/makeup_styles/sandwich/); reusable PDF rendering is in [`common_helpers/`](../gendocs/makeup_styles/common_helpers/). The renderer accepts a validation function so callers can apply the checks needed by their styles before replacing a PDF. Word output uses a centered, auto-width, one-cell table and the named paragraph style in the selected reference template. A custom reference template must contain a paragraph style named `sandwich`. Border and spacing settings are applied by the Word postprocessor.

Style-specific PHP classes use the `HOAKit\MakeupStyles` Composer namespace, with subnamespaces matching their style folders. After deploying a change to this mapping, run `composer install --no-dev --optimize-autoloader --no-interaction` in the server's app container: the server's `vendor/` folder is not copied by the deploy script. Until its autoloader is updated, Word publishing reports an error.

### Formline marker

Inline horizontal rule rendered within a line of text; marker is replaced in-place.

```markdown
Start of line. {formline width=80% pdf.width=20% thickness=1px color=#aaa} End of line.
```

Supported keys:

* `width`: length or percent (default `100%`)
* `thickness` | `height`: rule thickness (default `1px`)
* `color`: hex color (default `#000000`)
* `offset`: vertical shift (px, pt, in, cm, mm; negative raises the line). DOCX is normalized to match HTML/PDF: negative raises (consumes existing top spacing, then run positioning), positive lowers (adds before-spacing). Upward movement is capped by available top spacing.
* Format-specific offsets: `html.offset`,    `pdf.offset`,  `docx.offset` override `offset` per format;  `offset` is used when a format override is absent.
* Format-specific overrides: `pdf.width`,     `docx.width`,     `html.width`, etc.

## Format behavior

### HTML

* Style: wraps the paragraph/header in a `Div` with inline CSS for alignment, size, weight, style, font, color, and line-height.
* Formline: block-level `div` with a `border-bottom`, honoring `width`/`thickness`, plus margin/min-height that scale with `lineheight` to preserve spacing even when the line stands alone.

### LaTeX / PDF

* Style: uses environment wrappers for alignment and inline macros for size/color/weight/style.
* Formline: renders a `\rule` inside a `\makebox`, respecting `width` and `thickness`; clamps percent widths.

### DOCX

* Style: emits run/paragraph properties (font, size, color, bold, italic, alignment map to `w:jc`). `docx.offset`/`offset`: negative raises by consuming paragraph top spacing (sets `w:before=0`, auto-spacing off) and run `w:position`; positive lowers by adding before-spacing; format-specific offsets override base.
* Formline: emits an underlined monospace run of underscores. Width is approximated by character count (scaled to ~780–800 chars at 100% to counter Word’s shortening), then underlined and colored. Line breaks plus a spacer run are inserted to preserve vertical spacing when the formline stands alone;  `lineheight` maps to paragraph spacing. Percent and absolute widths are both honored in scaling.

## Parsing notes

* Markers tolerate quoted and unquoted values; percent signs are preserved in unquoted widths (e.g.,`width=20%`).
* Leading `style` keyword is stripped from markers; stray class/id tokens are ignored.
* Images or float-like wrappers bypass ordinary styling to avoid layout conflicts. Named paragraph styles instead report an error for these contexts.

## Logging

* No logging is emitted by this filter. If future debugging is needed, route through the app logger that honors `$debug` / `$verbose` flags in `config.php`.

## Examples

```markdown
{style align=center size=1.3em weight=bold color=#222}
Board Meeting Agenda

Start of line. {formline width=80% pdf.width=20% thickness=1px color=#aaa} End of line.

{style align=right size=0.9em color=#666}
(Revised January 2026)
```

```markdown
# {style align=center size=1.4em}Quarterly Report

{style align=justify lineheight=1.4}
This paragraph is justified with increased line height.
```

## Known trade-offs

* DOCX formline width is approximate; Word collapses runs differently than HTML/PDF. The current scaling targets visual parity around 80% width but may vary with fonts or page widths.
* Table-based DOCX lines were avoided to prevent corruption issues; inline runs are safer across Word versions.
