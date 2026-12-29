# Inline symbols: Word, PDF, HTML, and editor preview

The Word publishing pipeline supports four inline ballot symbols: ☐, ☑, ☒,
and ▢. They can appear in paragraphs, lists, headings, links, and table cells.
Word output embeds a small symbol font so recipients do not need to install it.

PDF publishing supports these symbols and options, using pdfLaTeX or the
XeLaTeX recovery path. HTML publishing and the editor preview support the same
options and use the bundled symbol font. Published HTML embeds that font, so it
does not depend on a font installed by the reader. The appearance can still
vary among Word, PDF, and web output; check the published format before printing.
The editor preview displays a warning when symbol options or the server default
are invalid. It leaves invalid text visible so the author can correct it.

When using `inline-symbol.lua` directly with `sectionator.lua` for PDF or HTML,
run it first so heading options can be parsed before sectionator converts heading content.
The publishing pipeline supplies the filter automatically; do not add it again.
Sectionator preserves the resulting symbols without changing ordinary headings.
The pdfLaTeX renderer centers a smaller checkmark inside the box
and emits Unicode accessibility text without an extra byte-order mark. The
XeLaTeX renderer uses a separately named font subset that includes
the original space glyph. Its fixed 0.91 optical scale reproduces the accepted
visual calibration independently of the template's font scaling. Absolute
point sizes receive the same optical scale as relative sizes; literal code
uses the surrounding code font's scale instead.

Both renderers have been exercised through the publishing endpoint and R
Markdown with the application filter sequence. Poppler's default reading-order
and `-layout` extraction modes have been tested with ordinary text and symbols.
Use those modes rather than `-raw`: the latter is not recommended by Poppler
and can omit spaces even in ordinary text without these symbols. Ghostscript's
text extraction can also omit spaces in the tested PDFs. This does not establish
how every PDF viewer handles copy and paste. In a manual Adobe Acrobat test on
macOS, a sentence copied correctly from a XeLaTeX sample, but spaces adjacent
to symbols were missing when copied from a pdfLaTeX sample. PDF conversion
errors are reported or retried with XeLaTeX rather than treated as success
merely because an older PDF exists.

The XeLaTeX header requires the caller to define
`\HOAInlineSymbolFontDirectory` as the directory containing the PDF subset,
with a trailing slash, before including
[`inline-symbol-xelatex.tex`](../docs_factory/gendocs/inline-symbol-xelatex.tex). The caller
must supply a TeX-safe path; this has been tested with spaces. The publishing
endpoint creates a temporary engine-selecting header from the installed resource
paths and removes it when the request ends. Standalone Pandoc callers can
supply their own header without depending on PHP.

## Size, color, and position

A symbol without options is 1.15 times the surrounding text size. Put options
immediately after the symbol, in parentheses:

Separate ballot choices into paragraphs or list items when each needs its own
line. A single line break in Markdown normally joins the text into the same
paragraph when published.

For an inline blank beside a checkbox, use a single width setting, for example:

```markdown
☐(1.15) **Notice** — Please respond within {formline width=50px thickness=1px color=#ccc} days.
```

HTML formlines preserve surrounding bold text and symbol sizing. Do not join
two width settings together; `width=100%width=50px` is not a valid length.

| Example | Word, PDF, HTML, and editor preview |
| --- | --- |
| `☐(1.2)` | 1.2 times the surrounding text size |
| `☐(1.3)` | 1.3 times the surrounding text size |
| `☐(1.3x)` | The same relative size |
| `☐(s1.3)`, `☐(s1.3x)`, or `☐(s1.3em)` | The same relative size |
| `☐(s12pt)` | An absolute size of 12 points |
| `☐(s1.4x,c#336699,y-2px)` | 1.4 times the text size, blue, shifted down |

Use a six-digit hexadecimal color. A negative vertical offset moves the symbol
down; a positive offset moves it up. Separate options with commas; spaces after
commas are allowed. Specify each option at most once. Relative sizes must be
greater than zero and at most 100; absolute sizes must be greater than zero and
at most 1,638 points. Offsets range from -1,000px to 1,000px. Word also limits
the resulting size, so an exceptionally large relative size may be rejected.
Word rounds sizes to the nearest half point, so small size differences may not
be visible at every text size.

Word relative sizes follow the surrounding run and paragraph styles. A table
style that sets no font size does not prevent this inheritance, and an undefined
table-style reference falls back to the default table style. Size-bearing table
styles that the resolver cannot evaluate still produce an explicit error rather
than an estimated symbol size.

The shared default is stored as a JSON number in
[`inline-symbol-default.json`](../docs_factory/gendocs/inline-symbol-default.json).
It is independent of PHP so the Word filter also works when called directly by
Pandoc; the editor reads the same setting. Use an ordinary decimal number greater than zero and at most 100; do not
include quotes or units. An invalid or missing setting stops publishing with an
administrator message; individual symbol size options still override it.

The JSON file contains only the default multiplier; JSON does not support comments.
The Lua filters and shared syntax helper under `gendocs/` handle publishing, while
`js/inline-symbol-preview.js` handles the editor preview. Word postprocessors embed
and apply the symbol font; the PDF header helper selects the appropriate TeX renderer.

Ordinary parentheticals such as `☐(optional)` remain visible. Inline and fenced
code, image descriptions, and existing image-based checkboxes are not converted.
Options that look like symbol formatting but are invalid stop Word, PDF, or HTML publishing
with an explanation instead of silently using an earlier output file.

## Font provenance

The embedded **HOA Inline Symbols** font is a renamed four-glyph subset of
Noto Sans Symbols 2, copyright 2022 The Noto Project Authors. Its SIL Open
Font License is included with the bundled font and in generated Word packages.
The source is
[Google Fonts' Noto Sans Symbols 2 directory](https://github.com/google/fonts/tree/main/ofl/notosanssymbols2).
The subset has a separate family name so it cannot replace the full Noto font
used by other text in a document.

To reproduce the subset, use the project's
`docs_factory/utilities/build_inline_symbol_font.py` with the original
`NotoSansSymbols2-Regular.ttf` and the desired output path. The build tool
requires Python's `fontTools` package; publishing does not. The original source
used for this build has SHA-256
`7d5fb73b7ca67a6798101741f5d280a3d016a56a197afcd4199dbb57b4b82a21`.
For the PDF subset, add `--include-space`; it uses the distinct
family name **HOA Inline Symbols PDF** and retains the original space glyph.

The embedded subset has been structurally tested and visually checked in Mac
Word. Windows Word compatibility is not yet verified.
