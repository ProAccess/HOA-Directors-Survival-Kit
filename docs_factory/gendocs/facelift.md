# Facelift Lua Filter

Lightweight styling helper for paragraphs, headers, and inline form lines. Consumes `{style ...}` markers for typography/alignment and `{formline ...}` markers for inline horizontal rules. Designed to mirror the behavior of other gendocs filters (e.g., place-image, sectionator) while keeping format-specific fallbacks consistent across HTML, LaTeX/PDF, and DOCX.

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
* `offset`: vertical shift (px, pt, in, cm, mm; negative raises). DOCX is normalized to match HTML/PDF: negative raises (via run `w:position` plus consuming any existing top spacing), positive lowers (extra before-spacing). Upward movement is capped by the paragraph’s available top spacing.
* Format-specific offsets: `html.offset`,    `pdf.offset`,  `docx.offset` override `offset` per format;  `offset` is used when a format override is absent.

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
* Formline: renders a `\rule` inside a `\makebox`, respecting `width` and `thickness`; clamps percent widths and logs resolution to `facelift.log`.

### DOCX

* Style: emits run/paragraph properties (font, size, color, bold, italic, alignment map to `w:jc`). `docx.offset`/`offset`: negative raises by consuming paragraph top spacing (sets `w:before=0`, auto-spacing off) and run `w:position`; positive lowers by adding before-spacing; format-specific offsets override base.
* Formline: emits an underlined monospace run of underscores. Width is approximated by character count (scaled to ~780–800 chars at 100% to counter Word’s shortening), then underlined and colored. Line breaks plus a spacer run are inserted to preserve vertical spacing when the formline stands alone;  `lineheight` maps to paragraph spacing. Percent and absolute widths are both honored in scaling.

## Parsing notes

* Markers tolerate quoted and unquoted values; percent signs are preserved in unquoted widths (e.g.,     `width=20%`).
* Leading `style` keyword is stripped from markers; stray class/id tokens are ignored.
* Images or float-like wrappers bypass styling (markers are removed but no formatting applied) to avoid layout conflicts.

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

## Known trade-offsA

* DOCX formline width is approximate; Word collapses runs differently than HTML/PDF. The current scaling targets visual parity around 80% width but may vary with fonts or page widths.
* Table-based DOCX lines were avoided to prevent corruption issues; inline runs are safer across Word versions.
