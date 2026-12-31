# Cover Builder: Designing Cover Artwork

The Cover section of Publication Properties includes the **Cover Builder**, an editor that turns an SVG design into artwork that fills itself in from the publication's Title, Subtitle, Firm, Date, Byline, Author, and Position. A well-prepared design adapts to every association's profile without anyone touching the artwork again.

This section explains how to prepare that artwork. **Adobe Illustrator** (or a similar vector design app) is a great place to compose the design and follow the layer and naming rules below. However, Illustrator may not include required text formatting information in its SVG exports. Therefore, after exporting to SVG, open the design SVG file in the Cover Builder, check each editable text field and adjust its attributes like alignment, leading, etc., and save it as a template before distributing it.

Saving Your Design

Each front or back design has two independent save destinations. **Save** saves the cover for this publication and updates its cover PDF. **Save as Template** saves reusable artwork to My Templates; it does not update the publication's cover PDF.

When you save a reusable template, its publication-field placeholders are restored instead of saving the current publication's values. This also applies when you have edited a linked field's text for the current cover: **Save** keeps that edit for the publication, while **Save as Template** restores the placeholder so the field can fill in for another publication. Fixed text that was not linked to a publication field remains as you designed it.

To release a text override, clear the **Text** field. On the next template load,
linked text receives its Publication Properties value again; unlinked text
returns to its original artwork wording. Save the cleared override if you want
that reset to persist when reopening the saved cover.
Older saved covers with an empty override are also treated as released when loaded.

After a successful save, only that destination's button becomes disabled. Changing the design enables whichever buttons have changes to save. Saving to both destinations disables both buttons until you make another change. Undoing a change can also return the design to its saved state.

**Download Cover PDF** uses the saved publication cover. After **Save** succeeds,
you can download it immediately; a later design change requires another Save.

## How the Cover Builder Reads Your Artwork

Every cover design has two parts:

* **The editable layer**, a layer or group named `hoakit-overlays`. Each item placed *directly* inside it becomes one row in the Cover Builder's **Elements** list, where it can be moved, resized, recolored, hidden, or locked.
* **Background artwork**, which is everything else. It appears exactly as designed and cannot be edited in the Cover Builder.

A few behaviors follow from this:

* The Elements list shows items topmost first, matching Illustrator's Layers panel.
* A group inside `hoakit-overlays` stays one element. Its contents, positions, and colors are preserved exactly, and it moves and resizes as a single piece.
* Text fields named Title, Subtitle, Firm, Date, Byline, Author, or Position receive their values from Publication Properties.
* Rectangles whose names end in `-container` define text areas. They never print and never appear in the Elements list.

Older templates with text and matching container rectangles directly at the SVG root also use those rectangles for layout. The rectangles are omitted from the editor's element list and the exported cover artwork.

## Organizing Your Layers

Use this structure in Illustrator's Layers panel:

```text
Elements                     top-level layer
└── hoakit-overlays          everything the Cover Builder can edit
    ├── Subtitle-1           text field
    ├── Subtitle-1-container text area for Subtitle-1
    ├── Subtitle-2           text field
    ├── Subtitle-2-container text area for Subtitle-2
    └── Spine-lettering      group of fixed artwork, edited as one piece
```

Follow these rules:

* **Keep `hoakit-overlays` inside a top-level layer**, such as Elements. Illustrator can export a file's only top-level layer as the SVG itself. The importer also accepts an SVG root named `hoakit-overlays` and creates the nested editable group automatically.
* **Put text fields and their containers directly inside `hoakit-overlays`.** Illustrator sometimes exports a named text field as a group containing one unnamed text element. When that group has a matching container, the Cover Builder imports it as editable text and uses the container for wrapping. A group containing other artwork, separately named text, or clipping effects remains a group; its text receives field values but does not use a separate container.
* **Group everything else.** Items placed directly in `hoakit-overlays` must be text, rectangles, ellipses, polygons, paths, lines, images, or groups. Circles, polylines, and symbols placed there on their own are dropped, so put them inside a group. Grouping is also the safest way to keep complex artwork exactly as drawn.
* **Anything that should never change can stay outside `hoakit-overlays`** as background artwork.
* **Stack editable items in the order you want them painted.** The Cover Builder follows the exported SVG's drawing order, even when Illustrator retains old Cover Builder layer metadata. Legacy field placeholders recognized by their text, such as Date, also retain that order; place them above a shape when the text should appear on it.

## Naming Rules

The Cover Builder identifies items by the names you give them in Illustrator's Layers panel. Those names become the element names in the exported SVG.

* Use letters, numbers, and hyphens. Avoid spaces.
* Make every name unique. When two items share a name, Illustrator renames one of them. To repeat a field, number it instead: `Subtitle-1`, `Subtitle-2`.
* Capitalization doesn't matter: `Subtitle` and `subtitle` are the same field.
* The importer removes invisible line breaks, tabs, and zero-width spaces from names, including Illustrator's encoded forms such as `_x0A_`. Keep names on one line in Illustrator to avoid confusion.

### Repeating Artwork on a Sheet

For a ten-card business-card sheet, duplicate each card's text together with its
matching containers. Every copy of Title, Subtitle, Author, and Position receives
the same Publication Properties value, while retaining its own position and
fitting settings.

Illustrator may retain a repeated layer name in `data-name` while appending a
number to its unique SVG ID. The importer pairs those numbered copies with their
corresponding containers and gives them distinct editable names automatically.
For manually named copies, use `Title-1-accent-dark-fit-line` with
`Title-1-container`, then `Title-2-accent-dark-fit-line` with
`Title-2-container`, and so on. Keep text and containers directly inside
`hoakit-overlays`. Check all ten cards after loading and in the saved PDF;
print at actual size when checking alignment against your card stock.

### Special Names

These names have special meanings:

| Name                                                                    | Meaning                                                                                   |
| ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `hoakit-overlays`                                                     | The editable layer                                                                        |
| `Title`, `Subtitle`, `Firm`, `Date`, `Byline`, `Author`, `Position` | Text fields filled from Publication Properties. A number may follow, such as `Title-2`. |
| *field name*`-container`                                            | The text area for that field, such as `Subtitle-1-container`                            |
| `photo-1`                                                             | The replaceable photo (see **Photos** below)                                        |

## Text Fields and Variables

Each text field's value comes from Publication Properties:

| Field name | Value comes from      |
| ---------- | --------------------- |
| Title      | Title                 |
| Subtitle   | Subtitle              |
| Firm       | Firm                  |
| Date       | Date                  |
| Byline     | Author byline         |
| Author     | Author name only      |
| Position   | Author position/title |

The words you type into a field in your artwork are placeholders. They establish the font, size, color, and position; the Cover Builder replaces them with the publication's value. Every numbered copy of a field receives the same value.

**Put profile variables in Publication Properties, not in the artwork.** Publication Properties values are evaluated against the current profile each time the cover is displayed. For example:

```text
Publication Properties > Title:   {assn_name} Directors Binder
Cover for Redwood Acres shows:    Redwood Acres Directors Binder
```

Because the artwork itself never changes, the same design works for every association and for every test profile you use in Author Mode.

Two cautions:

* **Don't type template expressions (brace notation) into artwork text.** Keep variables and expressions in Publication Properties.
* **Avoid the words Title, Subtitle, Firm, Date, Byline, Author, or Position as decorative text inside a group.** Inside a group, text that consists of just a field name is treated as that field and replaced.

### Choosing How Text Fits

For designs such as business cards, set the fitting behavior in the artwork name
so the first customized draft stays within the space you designed. Add one of
these optional suffixes to a text element or its simple text-wrapper group:

| Suffix              | Text Fitting control      | Behavior                                                                                                                                              |
| ------------------- | ------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| No fitting suffix   | Default (legacy)          | Retain the element's existing automatic-fit behavior.                                                                                                 |
| `-fit-wrap`       | Wrap only                 | Keep the designed font size and wrap at the container width. Warn on overflow rather than shrink.                                                     |
| `-fit-shrink`     | Wrap & shrink             | Wrap and reduce font size as necessary to fit width and height. Never enlarge above the design size.                                                  |
| `-fit-line`       | Single line & shrink      | Keep one line and shrink as necessary. Never enlarge above the design size.                                                                           |
| `-fit-grow`       | Single line & grow/shrink | Keep one line and enlarge or shrink to fit.                                                                                                           |
| `-fit-sandwich`   | Single Line Sandwich      | Fit one line like `-fit-grow`, with a border above and below the text. |
| `-baseline-fixed` | Keep baseline fixed       | Combine with any single-line fitting mode to keep a fixed baseline; allow growth above the box while respecting width and space below the baseline. |

For example, use `Title-accent-dark-fit-line` for an association name,
`Subtitle-accent-dark-fit-shrink` for an address, and
`Author-hex-888888-fit-line` and `Position-hex-888888-fit-line` for a person's
name and role. Color and fitting suffixes may appear in either order. Containers
keep their plain matching names, such as `Title-container`.

Every fitting instruction requires a matching container with positive width
and height. Missing containers, unsupported fitting names, and multiple fitting
instructions on one element are reported as errors. Complex artwork groups
cannot use text fitting; keep the fitted text separate from decorative artwork.
The container's right edge must stop before any decoration the text should avoid.

Fitting changes font size proportionally, not the shape of the letters. Single-line
modes turn line breaks into spaces and anchor the font's capital-letter top to
the text box's top edge. Shorter names can enlarge without adding top padding.
Lowercase letters naturally sit below that capital reference; accents may extend
above it. Leading is retained but affects only wrapped lines. Without a fixed baseline, growth is limited by container height;
shrinking can produce very small text for unusually long values, so test the
longest names you expect and check readability. A console warning flags fitted
sizes below four points. The designed size is retained separately from the
rendered size so another association's shorter name can return to the design size.

The fitting choice survives Save and Save as Template, and the preview and exported
artwork use the same text layout. Existing artwork without fitting suffixes keeps
its previous behavior.

### Changing Fitting in the Cover Builder

Select editable text, then use **Text Fitting** below the Weight, Style, and
Align controls. The dropdown shows the instruction imported from your artwork:
Wrap only, Wrap & shrink, Single line & shrink, Single line & grow/shrink,
or Single Line Sandwich. The sandwich borders follow the text's width, color,
and alignment. They extend beyond the text box, so leave space around nearby artwork.
**Default (legacy)** removes the explicit instruction and restores the element's
existing automatic-fit behavior.

Changes update the preview and the artwork's fitting suffix together. **Font Size**
remains the design size; **Rendered size** shows the size used for the current
wording. A warning identifies overflow or text smaller than four points. Enlarge
the text box or choose a different mode, then check readability.

If the text has no container, the editor asks before using its current text box
as the fitting area. Canceling leaves the design unchanged. Fitting is available
only for editable, unlocked text, not artwork groups. Undo and Redo include
fitting changes, and Save and Save as Template preserve your choice.

For any single-line mode, **Keep baseline fixed** captures the baseline at the
moment you check it, without moving the line. Changes to wording, font size, or typeface then
resize around that line rather than keeping the capital top fixed. Fitting
checks the text box's width and the space below the baseline for descenders.
Text can grow above the box, so check for overlap with nearby artwork. Moving the text box moves its baseline too.
Unchecking returns to top-anchored lettering. Switching to wrapped or default
fitting clears the fixed-baseline setting.

Authors can add `-baseline-fixed` to a single-line fitting name, such as
`Title-accent-dark-fit-line-baseline-fixed`. The importer uses the baseline
positioned in the artwork, which must lie inside its matching container.
Color, fitting, and baseline suffixes may appear in either order. Save and
Save as Template retain the captured baseline offset; Undo and Redo restore it as well.
Unchecking and checking again captures the line's new current position.

## Text Areas (Containers)

Illustrator's area-type frames and guides are not included in an SVG export. To define where a field's text may wrap, draw a separate rectangle called a *container*:

1. Draw an ordinary rectangle covering the area the text may fill. Don't click it with the Type tool, which turns it into an area-type frame.
2. Name it after its text field plus `-container`, for example `Subtitle-1-container`.
3. Give it no fill and no stroke, and keep it directly inside `hoakit-overlays`. Lock it in Illustrator if that helps you avoid moving it.
4. Position the placeholder text where the first line should begin.
5. To give the Cover Builder a starting point for leading, type the placeholder as two lines (press Return between them) and set the leading you want. The SVG doesn't record leading for a single line, so the Cover Builder reads it from the spacing between the first two lines. The second line must contain at least one character, because Illustrator leaves empty lines out of the export. A single vertical bar (|) works well. The placeholder lines themselves are replaced. Check the Leading control after import.

For artwork without a fitting suffix, the Cover Builder retains its existing layout behavior:

* Keeps the first line where you placed it, wraps text to the container's width, and stops at the container's bottom edge.
* Tries to infer alignment from your placement when the SVG has no explicit alignment. Text placed flush against the container's left or right edge is treated as left- or right-aligned; otherwise it is treated as centered. Font measurements can affect that inference, so check the **Align** control for every editable field.
* Uses your leading from a two-line placeholder. A one-line placeholder uses automatic leading (1.2 × the font size), which you can change in the **Leading** field.
* Shrinks text that doesn't fit, never below 4 points, reducing the leading in proportion. Shorter values return to the designed size.

The container's position is saved with the text, so the alignment buttons described below continue to work after the cover is saved and reopened.

For newly imported artwork with a fitting suffix, the entire container defines
the text area, starting at its top edge. The chosen fitting mode governs wrapping
and font-size changes as described above.

## Fonts

Cover text falls into two kinds, and each has its own rule.

* **Fixed lettering** never changes, such as the name on a binder spine. Convert it to outlines in Illustrator (**Type > Create Outlines**). Outlined lettering reproduces exactly, with no font required.
* **Field text** (Title, Subtitle, Firm, Date, Byline, Author, and Position) must remain live text. **Set it in one of the cover fonts below.**
* **Rotated or condensed live text** keeps its rotation and horizontal scale from Illustrator, such as spine lettering turned 90° and set at 70% width. It appears in the Cover Builder and the published cover exactly where the SVG places it. Keep condensed live text inside `hoakit-overlays` (or outline it): the PDF converter spaces horizontally scaled background text too widely, and only text in `hoakit-overlays` is corrected for this.

**Positioning live lettering.** The Cover Builder and the publishing server space letters with the font's built-in spacing, which matches Illustrator when **Kerning** is **Auto** and **Tracking** is **0** in the Character panel. Export with **Decimal** set to **4** (see the export settings below) to preserve text and photo scaling. To center lettering between guides, turn on **Align To Glyph Bounds** in the Align panel's options; it centers the visible letters rather than the text's full line height. Outlined lettering avoids these concerns.

**Cover fonts.** These six typefaces are installed on the publishing server, and the Cover Builder displays each of them in every browser. The published cover matches what you see in the editor. Readers see the same typeface on any computer: published PDFs carry their fonts with them, and Word and HTML covers are placed as pictures.

| Font                       | Character                                                                                       | Weights                                    | Italic |
| -------------------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------ | ------ |
| Open Sans                  | Friendly, highly readable sans serif; the default                                               | Light, Regular, Semibold, Bold, Extra Bold | Yes    |
| Cormorant SC               | Elegant serif in small capitals; lowercase letters appear as smaller capitals                   | Light through Bold                         | No     |
| Encode Sans Semi Condensed | Readable sans serif that fits more words on a line                                              | Thin through Black                         | No     |
| Mea Culpa                  | Flowing calligraphic script; best for a short accent such as a name or a single word, set large | Regular only                               | No     |
| Oswald                     | Tall, condensed display sans serif for strong titles                                            | Extra Light through Bold                   | No     |
| Poppins                    | Modern geometric sans serif                                                                     | Thin through Black                         | Yes    |

To use one in Illustrator, install the same font on your computer from Google Fonts, then export as described below. The Cover Builder recognizes the font names Illustrator writes into the SVG.

**Embedding a font in the SVG does not work.** The published cover is produced on the server, which uses only the fonts installed there. A font embedded in the SVG is ignored.

**Use other fonts only after they are installed on the server.** The Cover Builder's font list also offers Arial, Courier New, Garamond, Georgia, Helvetica, Times New Roman, and Verdana. Many computers include these, but the standard publishing server does not. When a font is missing, the server substitutes another one, which changes the look and can change line widths enough that text no longer fits its container. Choosing a weight or italic that a cover font lacks has the same effect. If a design needs another font, ask the server administrator to install it first (the Administrators Guide's Server Deployment Guide explains how, under "Adding a new cover font"), then check the published PDF.

The Cover Builder reads typeface, color, size, weight, style, and letter spacing from the SVG where available, including bold and italic. An explicit SVG text anchor can identify left, center, or right alignment, but Illustrator may instead export only the placeholder's starting position. Without an anchor or a container, live text keeps that starting position; the Cover Builder does not infer center alignment from its position on the page. Check these settings in the editor before saving a reusable template.

## Colors and the Accent Color

**Artwork keeps its stored colors unless its name requests recoloring.** This applies to publication fields, fixed lettering, shapes, and groups at every template storage level. There is no automatic color matching.

Append a color instruction to the object's name in Illustrator:

| Example name                                 | Color instruction                                           |
| -------------------------------------------- | ----------------------------------------------------------- |
| `Base_1`                                   | Keep its stored colors                                      |
| `Base_1-accent`                            | Use the publication's selected Accent Color                 |
| `Title-2-accent-dark`                      | Fill the numbered Title field and use the dark accent shade |
| `Lettering-hex-44813d`                     | Use the fixed color #44813d                                 |
| `Panel-fill-accent-dark-stroke-hex-44813d` | Use a dark accent fill and a fixed-color stroke             |

The eight palette instructions are `accent-darkest`, `accent-darker`, `accent-dark`, `accent-medium`, `accent`, `accent-light`, `accent-lighter`, and `accent-lightest`. Fixed colors use `hex-` followed by six hexadecimal digits, without a hash sign in the object name. Instructions are case-insensitive.

An exported object name can contain an invisible zero-width space even when its name looks correct in Illustrator's Layers panel. In the SVG, that character appears as `_x200B_`, so the exported name may be `Title-accent_x200B_`. The Cover Builder removes both the literal character and its encoded form from imported names and updates SVG references to match. Newly saved artwork has clean names; you do not need to rename it in Illustrator. If cleaning would give two objects the same ID, the import reports the conflict rather than guessing which object a reference means.

A plain color suffix applies to existing solid fills and strokes. It does not add a missing fill or stroke. Use `fill-` and `stroke-` to specify different instructions for the two paints. Explicit instructions can recolor black, white, and gray too. Photos, gradients, patterns, clipping paths, and masks are not automatically tinted or flattened.

**Groups pass their instructions down through nested groups.** A child's own fill or stroke instruction takes precedence for that paint. Recoloring a group does not remove its children's explicit choices. Untagged artwork outside a tagged group keeps its stored colors.

**The color controls update the name for you.** Clicking a palette swatch records that shade's name; changing the Accent Color later updates it, including on saved publication covers and My Templates. Typing a hex value or choosing a color with the color picker records a fixed hex instruction, even when that value happens to match a palette shade. Black and white swatches also record fixed colors. The Fill and Stroke controls change only the selected paint. No Fill records `fill-none` or `stroke-none`.

An individual element with only a fill or only a stroke uses the short form, such as `Title-hex-005d9c`; a fill change does not retain an unused stroke-color instruction. Selecting No Stroke on an element that already has no stroke does not add `stroke-none`. A No Fill or No Stroke instruction is meaningful when removing existing paint, especially when overriding an inherited group color.

Each choice replaces the previous instruction for that paint. Selecting another palette shade returns fixed-color artwork to palette-based behavior. Undo and redo restore both the name and the color. Save the cover to retain the instructions when reopening it.

Color suffixes do not change publication-field or container identity: `Subtitle-1-accent-dark` still uses `Subtitle-1-container`. Existing templates without suffixes keep their stored colors; add instructions only where adaptation is wanted. There is no original-color restore command. To start over, select an unmodified source template.

## Photos

For a fixed photo that remains editable as ordinary artwork, place the image directly inside `hoakit-overlays`. Its name may be `Photo` or another unique name; it is not treated as a background-photo duplicate. Linked image files must be stored beside the SVG or at its referenced relative path. The selection browser and Cover Builder resolve these links from the selected template's folder.

Saving this artwork into the publication's own cover folder preserves the image shown in the editor. A photo selected for an earlier background design does not replace an editable overlay photo.

Linked image filenames may contain spaces. When saving a cover, the PDF renderer resolves the image's URL to its local file and embeds the photo in the PDF; downloading the saved PDF does not require a live link to the image.

Store linked photos with the artwork or select them from a workspace you can access. The Kit does not fetch missing cover images from other websites. If a link cannot be resolved, upload or embed the image and save the cover again.

A clipping path crops a background photo; it does not resize or move the image to fill that path. In Illustrator, edit the image inside its clipping group and make it cover the entire clipping shape, including any intended right and bottom edges. Cover artwork is not automatically inset to printable margins.

To let users replace a photo with **Change Photo**:

* Name the photo `photo-1`.
* Place it inside a clipping mask that defines its frame.
* Keep it outside `hoakit-overlays`, as part of the background.

Change Photo swaps the image while keeping the frame. Embed images in the SVG (see the export settings below) so the design is self-contained.

## Page Size and Cover Backs

* **Match the artboard to the intended page size.** For US Letter, use 8.5 × 11 inches (612 × 792 points). PDF covers retain an SVG's physical width and height; without physical dimensions, the SVG viewBox width and height are treated as points.
* **Use SVG artwork for non-Letter PDF covers.** Cover Builder's raster output uses a Letter-sized canvas.
* **Cover backs** (Include cover back) follow the same rules and must have the same physical page size as the front. The back is not mirrored automatically. Design it as it will appear when the sheet is turned over. With the usual long-edge flip, left and right swap: a cut line 1 inch from the front's left edge is 1 inch from the back's right edge.
* A cover back is currently published only in **PDF**.

## Exporting from Adobe Illustrator

1. Choose **File > Export > Export As**, select **SVG** as the format, and check **Use Artboards**.
2. In the SVG Options dialog, use these settings:

| Option     | Setting      | Why                                                                                                                                                                           |
| ---------- | ------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Styling    | Internal CSS | Fonts and colors are read from style classes, and Global Templates can adapt to the accent color                                                                              |
| Font       | SVG          | Keeps field text live. **Convert To Outlines** would outline the fields too, so outline fixed lettering with **Type > Create Outlines** before exporting instead. |
| Images     | Embed        | Keeps the design self-contained                                                                                                                                               |
| Object IDs | Layer Names  | Carries your layer names into the SVG; **required**                                                                                                                     |
| Decimal    | 4            | Preserves text and photo scaling. One decimal place can round a photo's scale from .648 to .6, making it too small to reach the clipping frame's edges.                       |
| Minify     | Off          | Keeps the file readable                                                                                                                                                       |

3. Save the exported SVG in a cover template folder where you can select it, or use **Select Cover** and **Upload new template (SVG)** to add it to your templates.
4. Open **Publication Properties**, enable **Include cover**, click **Select Cover**, and select the exported SVG. In the Cover Builder, select each editable text element and check its **Align**, **Leading**, font, size, weight, style, position, width, and height. Adjust any setting that did not import as intended. Check repeated fields individually and use representative short and long values to inspect wrapping.
5. Click **Save as Template** to save the corrected, reusable SVG in My Templates. Reopen that saved template and check the text settings and layout. To use it for the current publication too, click **Save**, then **Save Publication Properties**; publish a PDF and check the result.
6. Place the corrected SVG in the appropriate cover folder or folders for its intended use. The main locations are:
   * Global Templates: docs_factory/publications/cover_templates/
   * My Templates: docs_factory/authorfiles/[author_ID]/cover_templates/
   * The publication template's own cover folder: docs_factory/authorfiles/[author_ID]/templates/[Template_Name]/cover/

**After re-exporting a design**, the Cover Builder doesn't reload it automatically, even if Publication Properties is open. Publications that already saved a cover also continue to use their saved copy. Click **Select Cover** and select the updated export, check the editable text settings again, and save the corrected template. To update a publication, select the corrected template and save the cover and Publication Properties.

## Using the Cover Builder

* **Elements list.** Click a row to select it. Use the eye to show or hide an element, the lock to protect it, and the trash can to delete it. Drag rows to change their stacking order.
* **Selecting several elements.** In the Elements list, Shift-click selects every row from the last row you clicked to this one, ⌘-click (Ctrl-click on Windows) adds or removes a single row, and ⌘-Shift-click adds a range to the selection. In the preview, where elements have no order, Shift- or ⌘-click adds or removes a single element. A color, opacity, or stroke change then applies to every selected element, for example to recolor all of a design's lines at once. The controls show the values of the first selected element. Locked elements are not changed.
* **Add.** Choose an element type and click **Add** to place new text, an image, or a shape.
* **Position and size.** X, Y, Width, Height, Scale, and Z-layer adjust the selected element. The link icon keeps proportions, and the Transform buttons flip or rotate it.
* **Color.** The fill and stroke buttons choose which color you're setting. Click the large swatch for your computer's color picker, type a hex value such as `#5FB336` in the box beside it and press Return, or click one of the palette swatches.
* **Text controls** appear only when a text element is selected:
  * **Font Family**, **Font Size**, **Font Weight**, and **Font Style** set the typeface.
  * **Leading** is the distance between lines. Leave it empty for automatic leading (1.2 × the font size).
  * **Align** positions lines within the text box: left, center, or right.
  * **Text** shows the content. For Title, Subtitle, Firm, Date, and Byline, change the wording in Publication Properties; the Cover Builder fills it in. To fix an awkward line break, press Return in the Text box where a line should end. Your breaks are kept, and saved with the cover, until the field's wording changes in Publication Properties.
* **Case buttons.** **Aa** (Capital Case) capitalizes the first letter of each word, and **AA** (Upper Case) shows all capitals. Other letters keep their case, so acronyms such as HOA stay intact. Case is a setting on the text box, not a change to the wording, so it keeps applying when the Title or Subtitle changes in Publication Properties. Click the highlighted button again to turn it off.
* **Container alignment buttons.** For a text field with a container, three buttons beside the Text label move the text box to the container's left edge, center, or right edge. To change where lines break, narrow the field's **Width**, then click the center button to re-center the box over its container.
* **Keyboard.** Undo with ⌘Z (Ctrl+Z on Windows). Redo with ⇧⌘Z or ⌘Y (Ctrl+Y). Delete or Backspace removes the selected element.
* **Saving.** Each design has its own buttons at its bottom: **Save** stores that design with this document and updates its cover PDF, and **Save as Template** saves it to your templates for reuse. **Save** is available only when there is something to save: an edit, or a newly selected template. **Save as Template** is available whenever a design is loaded, so you can save a finished cover as a template right after saving it. **Save Publication Properties** also saves both designs. Confirm that the status line in the Cover section shows your file.
* **Download Cover PDF**, below both designs, downloads the saved cover as one PDF: the front, followed by the back when **Include cover back** is checked. It's ready to print two-sided. Save each design first; if one has unsaved changes, the button tells you which.

## Checklist Before Publishing

* `hoakit-overlays` sits inside a top-level layer.
* Every field and container has a unique, correctly spelled name.
* Each container is an unpainted rectangle directly inside `hoakit-overlays`, next to its text.
* Fixed lettering is outlined; field text is set in one of the cover fonts.
* Variables and expressions are in Publication Properties, not in the artwork.
* The artboard is 8.5 × 11 inches.
* The SVG was exported with Object IDs set to Layer Names.
* Every editable text field was checked in Cover Builder, including alignment, leading, and text-box dimensions; the corrected design was saved as a template and reopened for verification.
* The published PDF shows the correct values, fonts, and colors.
