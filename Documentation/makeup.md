# Markdown Makeup Lua Filter

Lightweight styling helper for paragraphs, headers, and inline form lines. Consumes `{style ...}` markers for typography/alignment and `{formline ...}` markers for inline horizontal rules. Designed to mirror the behavior of other gendocs filters (e.g., place-image, sectionator) while keeping format-specific fallbacks consistent across HTML, LaTeX/PDF, and DOCX.

The filter is `gendocs/lua_filters/makeup.lua`.

## Markers

### Style marker

Place a style block in a paragraph or heading, typically before or after its
text. The marker is stripped before rendering; it styles the entire paragraph
or heading, not just the text next to it.

```markdown
{style align=center size=1.2em weight=bold style=italic font="Georgia" color="#333"}
Your paragraph text with normal Markdown **emphasis** remains.
```

### Styles tab in the editor

In Author Mode, place a single cursor in a paragraph or heading and open the
**Variables / Functions / Styles** panel from the editor toolbar or Ctrl-T.
Choose **Styles**, set the options, and select **Apply**. The displayed code is
inserted at the cursor, and the panel closes. To change an existing paragraph
style, place the cursor anywhere in that paragraph and reopen the Styles tab;
the existing marker and its values appear for editing. **Remove Marker** removes the code without
removing the paragraph. **Cancel** closes the panel without applying pending
changes. Each applied action can be undone in the editor.

Select **Inline form line** to insert a form line at the cursor, or place the
cursor inside or immediately beside an existing form-line marker to edit it.
Advanced controls include format-specific widths, thicknesses, and offsets.
Blank controls leave settings unspecified. Other existing marker options are
preserved when recognized controls are changed.

The helper asks you to edit directly when a target is ambiguous, including
multiple style markers, selections, fenced or inline code, lists, and some complex
Markdown blocks. Named paragraph styles cannot be applied to headings; styles
cannot be applied to paragraphs or headings containing images.
The panel displays code, not a faithful visual preview: use **Test Publish** to
review the result in each desired format. The Styles tab is not available in
the expression-correction textarea.

Run `node docs_factory/tests/template_style_helper_test.js` for marker and
editor-interaction regressions. The browser test
`docs_factory/tests/template_style_helper_browser_test.js` exercises the real
panel and EasyMDE in a disposable author-mode page.

Supported keys:

* `align`: left | center | right | justify
* `size`: numeric factor, CSS size (e.g.,     `1.2em`,     `14pt`), or percent (e.g.,     `120%`)
* `weight`: bold
* `style`: italic
* `font`: font family (HTML/DOCX only)
* `color`: hex color (e.g.,     `#333`,     `#1a2b3c`)
* `lineheight`: CSS line-height (HTML only)
* `pstyle`: named paragraph style; `sandwich`, `dropcap2`, or `dropcap3` (see below).
* `offset`: vertical shift (px, pt, in, cm, mm; negative raises). DOCX is normalized to match HTML/PDF: negative raises (via run `w:position` plus consuming any existing top spacing), positive lowers (extra before-spacing). Upward movement is capped by the paragraph’s available top spacing.
* Format-specific offsets: `html.offset`,    `pdf.offset`,  `docx.offset` override `offset` per format;  `offset` is used when a format override is absent.

### Sandwich paragraph

Use the named style for a short, centered paragraph with a line above and below its text:

```markdown
{style pstyle=sandwich size=12pt}A short **important** message.
```

In HTML and Word, the lines follow the content width until the text wraps. In PDF, a wrapped or multipage paragraph uses the available line width; short single-line text uses its measured content width. Line breaks, inline formatting, links, and footnotes remain part of the paragraph; PDF also supports raw LaTeX. PDF requires multiple TeX passes; if the final measurements do not converge or text overflows, publishing reports an error instead of replacing the previous PDF.

The top and bottom borders scale with the paragraph's font size: 10-point text uses a 1 CSS pixel (0.75 point) border. Word rounds to the nearest eighth of a point and applies its supported border-width limits. For mixed-size Word text, the largest run determines the border thickness.

Set `color` to apply the same color to the paragraph and both borders in HTML, PDF, and Word. Inline formatting can still change individual portions of the text.

HTML sandwiches use normal line height and 0.15em of padding above and below the text. An explicit `lineheight` in the style marker overrides the default.

The style is for ordinary paragraphs, not headings, lists, images, or floating content. Do not combine it with a non-centered alignment. Unsupported style names, contexts, and output formats produce an explicit publishing error.

The shared settings are in [`markdown_styles.json`](../docs_factory/gendocs/lua_filters/makeup_styles/markdown_styles.json). Sandwich-specific Word and PDF helpers are in [`sandwich/`](../docs_factory/gendocs/lua_filters/makeup_styles/sandwich/); reusable PDF rendering is in [`common_helpers/`](../docs_factory/gendocs/lua_filters/makeup_styles/common_helpers/). The renderer accepts a validation function so callers can apply the checks needed by their styles before replacing a PDF. Word output uses a centered, auto-width, one-cell table and the named paragraph style in the selected reference template. A custom reference template must contain a paragraph style named `sandwich`. Border and spacing settings are applied by the Word postprocessor.

Style-specific PHP classes use the `HOAKit\MakeupStyles` Composer namespace, with subnamespaces matching their style folders. Live code deployment regenerates the server's Composer autoloader because its `vendor/` folder is not copied by the deploy script. After updating the mapping locally, run `composer dump-autoload --no-interaction` with your development PHP installation.

### Drop-cap paragraphs

Use `dropcap2` or `dropcap3` to enlarge the opening letter over approximately two or three lines:

```markdown
{style pstyle=dropcap2}This paragraph begins with a drop cap.
```

These styles are for ordinary paragraphs, not headings, lists, or images. In coordinated PDF layout, a paragraph may begin with one floating image followed by drop-cap text. Word also accepts a leading right-floated image in this arrangement; its image and drop-cap frames should be checked in Word. Other floating-image contexts are not supported. The browser handles the initial and any opening punctuation. Browsers without `initial-letter` support use a floating-letter fallback, so the appearance can vary.

To color only the initial, use `dropcap.color` with a hex color or a palette shade:

```markdown
{style pstyle=dropcap3 dropcap.color=accent-dark}This initial uses the dark accent.
{style pstyle=dropcap2 dropcap.color=#50ee40}This initial uses a fixed color.
```

The paragraph keeps its own color.

`dropcap.font` changes only the initial. Choose `sans` (Poppins), `serif` (Tinos), or `decor` (Mea Culpa); the font names also work, with quotes around `"Mea Culpa"`.

```markdown
{style pstyle=dropcap3 dropcap.font=decor dropcap.color=accent-dark}A decorative initial.
```

The full regular and bold faces of Poppins and Tinos are embedded in the HTML; Mea Culpa provides a regular face. The browser may synthesize italic or unavailable bold styling, so its appearance can vary. Embedded fonts remain available offline but increase the file size. HTML publishing requires the bundled font files and the `base64` command.

PDF embeds only the used glyphs. It uses regular, bold, italic, and bold-italic Poppins and Tinos faces when needed; Mea Culpa is available only in regular upright form, so bold or italic decorative initials report an error. The available characters depend on the selected font and PDF engine; pdfLaTeX is limited to its supported text encodings. PDF publishing requires the prepared font files in [`pdf_fonts/`](../docs_factory/gendocs/lua_filters/makeup_styles/dropcap/pdf_fonts/). Without a font option, the initial inherits the paragraph font.

PDF aligns the wrapped lines beside the initial and allows space for decorative letters that extend beyond their normal width. A coordinated floating image at the start of the paragraph can share those lines. If the paragraph ends before the image, the next paragraph starts below the image. Review the published result when choosing an ornate initial.

PDF supports opening quotation marks and cased letters, including precomposed accented letters, with bold or italic formatting. Combining accents on the initial are not supported. Links and footnotes later in the paragraph are preserved, but the initial itself cannot be a link, code, or another non-text element. Centered or right-aligned drop caps and paragraph offsets are not supported. PDF rendering requires the `lettrine` TeX package, listed in `latex-packages.txt`. Advanced raw PDF text-rendering modes around a drop-cap paragraph are not supported.

Server deployments must rebuild the web image when the bundled fonts or `latex-packages.txt` change.

PDF text extraction is arranged to preserve the opening word in Poppler's normal and layout modes; other extraction tools can expose a duplicate initial. Tagged-PDF and screen-reader behavior have not been verified.

Word drop caps are experimental and still undergoing layout validation. They use editable Word frames and embed full font faces; without a font option, the initial uses Noto Sans and the body font remains unchanged. Opening punctuation can accompany the initial. Sizing and line wrapping are approximate, especially with automatic or line-based paragraph spacing, and may need adjustment in Word. The decorative face is regular only; Word may synthesize its bold and italic appearance. Unsupported initials and contexts can still report an error. Embedded fonts increase document size, and Word may replace embedded faces when saving.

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
