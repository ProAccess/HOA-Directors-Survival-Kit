# Editing Your Document

![](common/progress_edit_documents.svg){width=120px position=float-left}

When document creation finishes, your new document opens here under the **Edit Documents** tab, automatically. When you come back later, the last document you had open reopens, right where you left off.

To open another document, select **File**, then **Open**, and double-click the file. Each document lives in its own folder, named for the publication, inside your **Documents** area. The document itself is the file ending in **.md**.

## About this *wierd* editor

Later, after you have published your document in Microsoft<sup>®</sup> Word<sup>®</sup> format, you will be able to edit your document in that environment, a common format most are comfortable with.

This editor lets you edit your document while still in *Markdown* format, the format created in the **Create Documents** tab. Markdown can be read by both humans and AI, making it ideal for purposes requiring editing by AI *and* humans. When you later move to the **Publish** tab to convert it to Word format, it will be transformed from Markdown format (with a type of *.md*), to Word (with a type of *.docx*).

## Why edit in *Markdown*

If you are already familiar with Markdown, you can continue editing with this editor. Material below provides help navigating and using Markdown syntax.

You also have the option of proceding directly to the **Publish** tab to convert it to Word format for editing with Word. If you are a Word *expert* and comfortable working with Word *styles*, image *wraps*, *floats* and *sizing*, this may be fine. Alternatively, you may prefer the extra help provided with formatting your custom image insertion and captions, by editing with this Markdown editor.

## Editing your Markdown document

![This built-in editor let's you edit the Markdown files produced under the *Create Documents* tab](images-md/edit document.png){width=100% position=center cap_width=95%}
A document fresh from **Create Documents** is a strong first draft, not a finished product. **Edit Documents** is where your board makes it its own: confirming the facts, replacing placeholder material, and trimming anything that doesn't apply.

Confirm that names, dates, roles, and other association details are correct. Check that the document reflects the board's current decisions and remove or revise anything that does not apply.

Some material may serve as *place-holder* text, such as rules, example financials, etc. There, you should substitute actual association material.

If you see a red marker such as <span style="color:red">**[Error 3]**</span> in the text, the app could not complete that bit of customization, usually because of a missing or unexpected profile entry. Correct the passage by hand, or fix the profile entry and create the document again. The status message at the end of document creation tells you when this has happened.


## Markdown in a minute

When you see the file, you will note it appears in plain text but follows certain conventions. For example, a heading is preceded by one or more "#" characters, depending upon the heading level. Words and phrases surrounded by single asterisks "\*" indicate italics and when surrounded by two asterisks "\*\*" indicate bold-face. This characterizes the **Markdown Format**. The reason we use it is because *Markdown is readable and writable by both humans and AI agents.* And special software allows us to translate it into multiple output formats.

A few more conventions cover most needs:

- A line starting with a hyphen and a space is a bullet; one starting with "1." and a space is a numbered item.
- A blank line separates paragraphs.
- A link is written as the link text in square brackets followed by the web address in parentheses.
- Lines made of vertical bars are tables. Keep each row on one line.
- A line containing only `\newpage` starts a new page in PDF output. Leave these in place.

You need not memorize any of this. The toolbar buttons insert the marks for you, and the **Markdown Cheatsheet** button above the editor opens a fuller reference.

Some text may look unfamiliar, such as settings in curly braces right after an image. These control layout in the published document. Leave them as they are unless you know what they do.

## The editor at a glance

![The toolbar](images-md/editor toolbar.png){width=80% cap_h_position=center}
The toolbar across the top of the editor offers, from left to right:

- **Bold**, **Italic** and **Strikethrough**.
- **Headings** 1 through 6.
- **Bulleted** and **numbered lists**.
- **Link** and **Insert Image**.
- **Preview**, **Side by Side** and **Fullscreen**.
- **PROFILE**, **CREATE**, **EDIT** and **PUBLISH**, shortcuts to the app's four tabs.
- **?**, a short Markdown guide.

**Side by Side** shows your Markdown on the left and a formatted view on the right as you type, which is the easiest way to learn Markdown. It turns off for very large documents to keep typing responsive; turn it back on with the toolbar button or F9 when you want it. **Show Line Numbers**, below the toolbar, numbers each line.

Use **Find** (Ctrl+F, or Cmd+F on a Mac) to search the document. Select the up-and-down arrow button beside **Find** to add **Replace**. **Match Case** and **Whole Word** narrow the search. The down arrow (**Next**) searches from your cursor, or from the end of selected text. **Replace** changes the selected match and selects the next one. When there are no more matches ahead, the editor asks before continuing from the start. Cancel to stay where you are; any replacement you just made is kept. **All** replaces every match at once. Look over the results after replacing all; a word can appear in places you didn't expect.

If you leave Find open while switching files, it keeps your search text and looks for matches in the newly opened file.

The editor does not check spelling. Your browser may underline misspellings; otherwise, check spelling in Word after you publish, and carry corrections back here so the next edition has them too.

## Previewing your work

The **Preview** button above the editor saves your document and opens it in a new window as a web page, much as it will look when published. Use it to check headings, lists, tables and images as you go. If nothing appears, allow pop-ups for this site and select **Open Preview** in the *Popup Blocked* message.

## Working with images

Most documents already include images, stored in the **images-md** folder inside the document's folder.

**To add an image,** place the cursor where it belongs and select the image toolbar button, or **File > Insert Image**. Your document must be saved first. Click a picture in **Select Image to Insert**, or select **Upload Image** to add one from your computer. The image settings dialog then lets you set its width, position (left, center, right, or floated with text wrapping around it), padding, and a caption. Select **Insert**.

**To change an image,** place the cursor in its Markdown and select the image toolbar button. Choose **Edit Settings** to adjust the existing image, or **Choose Another Image** to select a replacement while keeping the caption and settings. Review the settings and select **Update Image** to apply the change; cancel to leave the document unchanged.

Keep an image's Markdown and its settings on one line. If they are split apart, the settings stop working and appear as text in your document.

## Saving

**The editor does not save automatically.** Select **File > Save**, or press Ctrl+S (Cmd+S on a Mac). The line above the editor shows the file name and when you last saved it.

The app protects you in the common cases. It asks whether to save before you open, create or close another document, warns you before you leave the page, and saves automatically when you move to the **Publish** tab. But a session that times out, or a closed browser, loses unsaved work. Save after every few changes.

Other **File** choices:

- **Save As...** saves a copy under a new name. Keep copies in the document's own folder, so they can use its images.
- **Revert** discards all changes since your last save.
- **Close** closes the document.
- **New Markdown Doc** creates a blank document, handy for notes or a draft section.

Avoid editing the same document in two windows or on two computers at once. The last one saved wins, and the other's changes are lost.

## Managing your files

**File > File Manager** shows your **Documents** area. Double-click a folder to open it and a document to edit it. Select a file to preview, duplicate, rename, move, download or delete it, using the icons on its row or the dialog's **File...** menu. **Upload** brings files from your computer, and **Download** saves a file — or a whole folder, as a ZIP — to your computer.

**Deleting is permanent.** There is no trash or undo, and a single file or empty folder is deleted as soon as you select delete. Download a copy first if you might want it back.

## The attorney review page

Handbooks and similar documents begin with a page headed **Draft: Attorney Review Required**. Leave it in place until your association's attorney has approved the final language. Then delete that page and publish again.

When you're satisfied with your edits, select **PUBLISH** in the toolbar or the **Publish** tab. Your document is saved on the way.
