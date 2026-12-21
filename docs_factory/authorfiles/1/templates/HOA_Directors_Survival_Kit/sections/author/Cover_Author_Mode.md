# Cover Guide for Authors

This guide is for template authors working in Author Mode.

## What You Can Do in Author Mode
In Publication Properties, you can:
- Turn cover output on or off.
- Select which cover template to use.
- Edit the cover design and save updated cover assets.

## Author Workflow (Recommended)
1. Enter Author Mode.
2. Open Publish and then Publication Properties.
3. In Cover, check Include cover.
4. Click Select Cover.
5. Click the thumbnail for the cover you want.
6. If needed, edit/compose and save the cover.
7. Confirm the saved status line reflects your new cover file.
8. Save Publication Properties.
9. Publish and verify page 1.

## Important On-Screen Confirmation
After selecting a cover, confirm the saved status line in the Cover section updates to the newly selected file. If it still shows the old file, the old cover can still be published.

## How Cover Fallback Works in Author Mode
The system tries cover files in this order:
1. The cover currently selected in Publication Properties for this template/document.
2. Template-local cover folder (preferred):
   - docs_factory/authorfiles/[author_ID]/templates/[Template_Name]/cover/
3. Author cover template library:
   - docs_factory/authorfiles/[author_ID]/cover_templates/
4. Shared global cover templates (last fallback):
   - docs_factory/publications/cover_templates/

## Where Final Cover Files Should Live
For predictable results, keep final cover assets in the template-local cover folder:
- docs_factory/authorfiles/[author_ID]/templates/[Template_Name]/cover/

This reduces confusion when multiple versions of similarly named covers exist.

To prepare new cover artwork, see **Cover Builder: Designing Cover Artwork**.

## Moving Several Elements Together

Select several elements with Command-click (Mac), Control-click, or Shift-click.
In the Elements list, Shift-click selects a range. Drag any selected element in
the preview to move the whole selection, keeping the spacing between elements.
Hold Shift while dragging to constrain the move horizontally or vertically.
The initial movement chooses the axis; release Shift to move freely again.
Command-drag remains available for the same constraint.

Locked elements do not move. Dragging an unselected element starts a new selection;
a plain click without dragging selects only that element. Resize handles still
resize their own element, not the whole selection. Undo restores the entire move
in one step.

In a Cover Builder field, Command-Z (Mac) or Control-Z undoes pending typing
first. After the field change is applied, it undoes the design operation.
Shift-Command-Z or Shift-Control-Z redoes it. These shortcuts stay inside
Cover Builder even when there is nothing left to undo.

To reuse a text element on another cover, select its row or click it in the
preview and copy with Command-C (Mac) or Control-C. Open the other cover, click
in its Cover Builder, and paste with Command-V or Control-V. Its formatting and
position come along. A linked field such as Byline uses the destination
publication's value rather than the original publication's wording. Adjust the
placement and save the destination cover. Copy and paste work while the app page
remains open; they do not transfer images or shapes.

## Text Fitting and Author Defaults

Select editable text in the Cover Builder and use **Text Fitting** below Weight,
Style, and Align. The modes are Wrap only, Wrap & shrink, Single line & shrink,
and Single line & grow/shrink. **Default (legacy)** removes the explicit fitting
instruction. Font Size remains the design size; Rendered size shows the size
used for the current wording. Check the warning when text overflows or becomes
very small.

Encode the same defaults in your SVG element names:

| Name example | Default |
| ------------ | ------- |
| `Title-accent-dark-fit-line` | One line; shrink but never grow above the design size. |
| `Subtitle-accent-dark-fit-shrink` | Wrap and shrink within its text area. |
| `Author-hex-888888-fit-grow` | One line; grow or shrink. |
| `Position-hex-888888-fit-wrap` | Wrap at the design size; warn on overflow. |
| `Title-accent-dark-fit-line-baseline-fixed` | One line with the baseline positioned in the artwork held fixed. |

Keep matching containers plain, such as `Title-container` or
`Subtitle-container`. Color, fitting, and baseline suffixes may appear in either
order. Use one fitting instruction per text element. The baseline suffix
requires a single-line mode. Complex artwork groups cannot use text fitting;
a simple named group containing one unnamed text child and a matching container
can be imported as editable text.

In the UI, **Keep baseline fixed** captures the baseline when checked. Larger
text may extend above the box, so check for overlap with decoration. Unchecking
returns to top-anchored lettering; checking again captures the new position.
The artwork suffix instead starts from the baseline placed in the SVG.

Title, Subtitle, Firm, Date, Byline, Author, and Position receive values from
Publication Properties. Firm initially uses the author's account organization
when no Firm has been saved; an author can change or clear it for a publication.
Keep profile expressions in those properties, not
in the artwork. Clear the Text override to restore the linked property on the
next load, or the original wording for unlinked text. Save the cleared override
to retain the reset when reopening the cover.

**Save** updates the publication cover and its PDF. **Save as Template**
preserves reusable fitting and baseline settings and restores linked field
placeholders. Undo and Redo include these settings. After a successful Save,
**Download Cover PDF** is available immediately unless you change the design.

## If the Wrong Cover Is Published
1. Reopen Publication Properties.
2. Click Select Cover and choose the intended cover again.
3. Confirm the saved status line updates.
4. Save Publication Properties.
5. Publish again.
6. If needed, remove old cover variants from unused fallback folders to avoid accidental reuse.
