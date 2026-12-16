# Cover Guide for Normal Users

This guide is for everyday users. You do not need to edit code or YAML files.

## What You Can Do

In the Publication Properties window, you can:
* Turn the cover on or off.
* Choose which cover design to use.

## What You Will Click

1. Go to the Publish area.
2. Open Publication Properties.
3. In the Cover section, make sure Include cover is checked.
4. Click Select Cover.
5. Click the cover thumbnail you want.
6. Confirm that the green status line shows your selected file.
   - Example: Saved cover: cover-example-2.png
7. Save Publication Properties.
8. Publish the document.

## What You Should See

After selecting a cover, the Cover section should immediately show your chosen file in the saved status area. If that status line still shows the old file, the old cover may still be used at publish time.

## If the Wrong Cover Still Appears

Use this sequence exactly:
1. Open Publication Properties again.
2. Click Select Cover and choose the cover again.
3. Confirm the saved status line updates to the new file.
4. Save Publication Properties.
5. Publish again.

## How Cover Fallback Works in Normal Mode

The system tries cover files in this order:
1. The cover you selected in Publication Properties for this document.
2. Cover files in this document folder:
   - docs_factory/userfiles/[assn_ID]/documents/[Document_Name]/cover/
3. Your user cover template library:
   - docs_factory/userfiles/[assn_ID]/cover_templates/
4. Shared global cover templates (last fallback):
   - docs_factory/publications/cover_templates/

## Simple Best Practices

* Always save Publication Properties after changing the cover.
* Use the status line in the Cover section as your confirmation.
* Keep your final cover files in the document cover folder when possible:
  + docs_factory/userfiles/[assn_ID]/documents/[Document_Name]/cover/

## Adjusting Text in the Cover Builder

Select an editable text element to display its controls. **Text Fitting**, below
Weight, Style, and Align, offers these choices:

* **Wrap only:** keep the chosen font size and wrap; warn when text overflows.
* **Wrap & shrink:** wrap and shrink as needed, without enlarging.
* **Single line & shrink:** keep one line and shrink as needed.
* **Single line & grow/shrink:** keep one line and enlarge or shrink to fit.
* **Default (legacy):** use the design's existing automatic-fit behavior.

**Font Size** is the design size. **Rendered size** shows the size used for the
current wording. Check readability when the editor warns about very small text.
If no text container exists, the editor asks before using the current text box
as the fitting area.

For single-line text, **Keep baseline fixed** holds the line at its position
when checked. Larger lettering can grow above the box, so check for overlap.
Moving the box moves the baseline with it. Uncheck to return to top-anchored
text; checking again captures the new baseline.

Editing **Text** overrides that cover element only. Clear it to restore the
Publication Properties value on the next load, or the original artwork wording
for unlinked text. Save the cleared override to keep that reset when reopening.

To reuse one text element on another cover, select it and copy with Command-C
(Mac) or Control-C. Open the other cover, click in its Cover Builder, and paste
with Command-V or Control-V. A linked field such as Byline uses the destination
publication's value. Adjust its placement and save the destination cover. This
works while the app page remains open and does not copy images or shapes.

Undo and Redo include fitting and baseline changes. Click **Save** under the
changed design to update its cover PDF, then use **Download Cover PDF**.
Saving Publication Properties or publishing the document alone does not
regenerate an edited cover PDF.
