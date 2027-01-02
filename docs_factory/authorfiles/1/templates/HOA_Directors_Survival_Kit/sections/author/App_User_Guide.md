# Directors' Survival Kit App User Guide

## Purpose

This guide is the main user-facing manual for the Directors' Survival Kit application.

It is written for people doing real work in the app: profile setup, document creation, template authoring, legal insert operations, editing, and publishing.

This guide is intended to be complete enough that a motivated volunteer leader, author, or attorney can use the application confidently without reading source code.

Choose **Documentation** in the top navigation to open the Users Guide in a new tab. Your browser's PDF viewer normally provides a download option.
The Authors Guide is also available to registered authors whose publishing
privileges have been approved.

## Audience

This guide serves users who operate the app directly, including:

1. standard users creating and publishing HOA documents
2. authors creating and testing reusable templates
3. legal editors and attorneys reviewing legal insert behavior in author workflows

## Scope And Depth

This guide is intentionally not constrained to a short format. It should be as long as needed to be effective, readable, and practically useful. When a workflow is complex or high-risk, this guide should explain it in full.

## Chapter 1: App Purpose, Roles, And Workflow Model

The Directors' Survival Kit is an AI-assisted, profile-driven template creation and document publishing system built for two parallel processes:

1. Allow HOA leaders to complete a form with information comprising a *Profile* of their association, then select from a menu of document templates to produce practical governance documents, customized for their association and consistent with jurisdictional statutes as well as their association's governing documents.
2. Helping authors and legal editors create templates for that menu, from which HOA leaders can select to create such customized documents, ready for review and approval by their association's attorney.

Most users experience the app as a sequence of activities across tabs and pages. Under the surface, those activities share profile data, template content, expression evaluation, and publishing output paths.

At a practical level, the app supports two operational tracks:

1. Normal mode track: create profile, choose documents, edit, publish
2. Author mode track: create templates, test content, maintain Adaptive Topics, and package publishing-ready template assets

The same person may move between both tracks depending on assignment. A board member may operate in Normal mode for document production, while the same person or an attorney may use Author mode for template and Adaptive Topic maintenance.

### Activities At A Glance

1. Create Profile
   This captures association context used throughout templates and expression-based content.
2. Create Document Or Template
   Users select a publication/template or create new template content depending on mode.
3. Edit
   Users edit markdown content and expression-driven content. In author workflows, this includes Adaptive Topic-aware authoring.
4. Publish
   Users produce deliverables in target formats.
5. Adaptive Topic Operations
   Authors/operators maintain source citations, run verification checks, review suggested updates, and apply accepted Adaptive Topic changes.

### Why Adaptive Topics Belong In This User Guide

Adaptive Topic work is not an isolated side system. It is part of real template-authoring and document-quality workflows. Authors and attorneys often need to combine three tasks in one session:

1. edit template structure
2. adjust variables/functions and expression behavior
3. maintain Adaptive Topic content and source validity

Because these tasks overlap in audience and execution, Jurisdiction Context Engine workflows are integrated as chapters in this overall guide rather than maintained as a disconnected user manual.

If this is your first time touching jurisdiction-aware content, read [Start Here: How Jurisdiction Customization Works](../admin/Jurisdiction_Context_Orientation.md) before the Adaptive Topics chapter below — it explains the vocabulary (Adaptive Topic, jurisdiction fallback, system/author layer) in plain language.

## Chapter 2: Modes And Permissions

The app behavior changes based on mode and permission flags. Understanding this early avoids confusion when options appear or disappear between sessions or users.

### Normal Mode

Normal mode is intended for day-to-day document creation, editing, and publishing. It emphasizes operational simplicity and avoids exposing maintenance controls that are only relevant to template and legal subsystem governance.

### Author Mode

Author mode enables advanced workflows such as template development, Adaptive Topic operations, and other maintenance-oriented tooling.

Author mode is not just a visual preference. It changes available actions and expectations. For example, users may have access to legal insert maintenance interfaces and advanced content workflows that are hidden in Normal mode.

When you switch to Author mode, check **Don't show again** and select
**Continue** to skip the introductory confirmation next time. The app
remembers this choice for your account in that browser. Returning to Normal
mode does not require a separate confirmation. The app still prompts you
about unsaved work in either direction.

### Working In Two Windows

You can keep Normal mode open in one browser window and Author mode in another.
Each window keeps its own mode, document selection, and profile context. Changing
mode in one does not change the other window's activity buttons or save location.
Tabs work the same way.

Switching mode reloads only the window you are using. Follow the prompts to save,
discard, or cancel when a document is open. If the profile has unsaved changes,
cancel and save it first, or explicitly choose to discard those changes.

Both windows still share your login and account permissions. Signing out signs
you out of the other windows too. Changes to a saved file are also shared: avoid
editing the same document in both windows at once, because one save can overwrite
the other.

### Permission Layers

Even inside Author mode, specific actions remain permission-gated.

In practical terms:

1. Some users may maintain legal content but not system-level baseline content.
2. Some users may review and approve changes at author layer only.
3. Some users may have elevated rights for system-layer maintenance tasks.

When an action is unavailable, check mode and permission context before diagnosing the workflow as broken.

## Chapter 3: Create Profile

The profile is the foundation of document quality in this app. It is not a one-time formality. Profile values directly influence template outputs, expression-driven insertions, and publication quality.

### Why Profile Quality Matters

Profile data drives wording, conditions, variable substitutions, and jurisdiction-aware behavior in templates. A small profile error can cascade into many incorrect passages across generated documents.

For this reason, treat profile entry as controlled authoring work, not data entry cleanup for later.

### Recommended Profile Workflow

1. Complete required fields first, then complete high-impact optional fields.
2. Review profile values with a second pass before generating documents.
3. Regenerate or preview representative documents after significant profile updates.
4. Re-check any template output sections that rely on conditional expressions.

### Governing Documents In Test Profiles

Save a test profile before uploading its CC&Rs or Bylaws in **Governing Documents**. Drag a file onto its field or click the field to browse. The app analyzes the upload and suggests profile entries for your review. Save the test profile again to keep the entries.

Test documents and their analysis are kept separate from Normal-mode association files, even when the profiles have the same association ID. Test profiles with the same association ID share the same test documents. Test documents are not automatically removed based on age.

For Test Publish, **CC&Rs/Bylaws integration** uses the test documents to customize Adaptive Topics and may incur AI costs. It starts unchecked, remembers your choice for each publication, and may reuse unchanged results. Leave it unchecked to test without governing-document integration.

Use your saved test profile and test governing documents in Author Mode. Test Publish does not pull in a live association's profile or governing documents, even when the test and live profiles have the same Association ID.

PDF and HTML results open in a portrait preview window shaped like US Letter paper. This changes the window, not the document's page size.

The first run for a test profile can take several minutes while the AI customizes each topic. Finished topics are saved, so later runs skip this step unless the governing documents, a state topic, or the AI model setting has changed. The status message gives the reason and an estimate of the time left. For the rest of the work, it shows the usual time once the server has timed three successful runs of the same publication, format, and options for the same state. If the AI repeatedly fails to respond, the step ends by itself and the document uses saved or standard content for the remaining topics.

Administrators can select a test profile and use a template's **Optimization Report** button to review or download its latest saved report for that profile. Opening a saved report does not run AI again.

The **Report For Attorney** button lists possible conflicts between the selected test
profile's governing documents and state law. For a California profile it compares
the complete documents with selected statutes. It asks before sending their full
text to the AI provider, saves the results, and runs again only when the documents,
the association type, or the statute text changes. For other states it shows saved
comparisons with Adaptive Topics, which you create by enabling **CC&Rs/Bylaws
integration** when preparing the document. In both cases every uploaded governing
document must be processed first. The report does not review the draft or establish
legal compliance; have an attorney verify all findings and current law.

New documents begin with a **Draft: Attorney Review Required** page when the publication has both **Customize** and **AI Enhancement** checked in its properties. Use those settings for handbooks and other guidance. Leave **AI Enhancement** unchecked for items such as business cards, letterhead, and binder inserts, so they don't get the page.

**State statute integration** controls processing of jurisdiction-specific legal zones. Adaptive Topics may still include jurisdiction content when it is unchecked. Review the result before publishing.

### Common Profile Mistakes

1. Entering placeholder values and forgetting to replace them before publication.
2. Treating profile values as static even when board structure or association facts change.
3. Assuming all output changes are template errors when profile values are actually the source.

### Profile Maintenance Discipline

Use a simple maintenance cadence:

1. validate profile before major publishing cycles
2. update profile after governance changes (board size, policy structures, association details)
3. re-test affected documents and templates after updates

This keeps template output dependable and reduces last-minute publish failures.

## Adaptive Topics Chapter Material

Adaptive Topics should be integrated as a chapter in this overall user guide, not maintained as an isolated standalone user manual.

Current chapter draft content is maintained at:

* [Adaptive Topics User Guide Chapter Draft](../admin/Adaptive_Topics_User_Guide.md)

That chapter should be merged into this guide once the app-wide chapter sequence is finalized.

## Template Function QA: ifThenElse

Use this quick checklist when validating `ifThenElse(cond1, value1, cond2, value2, ..., elseValue)` in templates.

### Core Behavior Checks

1. First true condition wins.
   Example: `[ifThenElse(1 == 1, "A", 2 == 2, "B", "Z")]`

   Expected: `A`

2. Second condition used when first is false.
   Example: `[ifThenElse(1 == 2, "A", 2 == 2, "B", "Z")]`

   Expected: `B`

3. Else value used when no condition matches.
   Example: `[ifThenElse(1 == 2, "A", 2 == 3, "B", "Z")]`

   Expected: `Z`

4. No else value returns empty string when no condition matches.
   Example: `[ifThenElse(1 == 2, "A", 2 == 3, "B")]`

   Expected: empty output
05. Optional single-pair form works.
   Example: `[ifThenElse(num_homes > 0, "Has homes")]`

   Expected: `Has homes` if true, empty if false

### HOA-Focused Examples

1. State branching:
   `[ifThenElse(state_abbr == "CA", "Davis-Stirling", state_abbr == "FL", "Florida statutes", "state law")]`
2. Size tiering:
   `[ifThenElse(num_homes >= 500, "Large", num_homes >= 150, "Medium", "Small")]`
3. Nested conditional:
   `[ifThenElse(pools > 0, ifThenElse(num_homes > 200, "Large pool community", "Pool community"), "No pool")]`

### Chapter 6: Publish And Output Management

The Publish area is where you choose an output format, set document properties, configure optional features like a cover page, and produce your final file. The steps below walk through each part.

When a publication offers multiple variants, select the one you want before
publishing or opening its properties. The app remembers your choice for that
publication and association in this browser, separately for Normal and Author
mode. If the saved variant is no longer available, the app selects the primary
variant instead.

In Author Mode, a zero-byte Markdown file is labeled **No Markdown to validate**
rather than marked as needing validation. Other Markdown files retain their usual
validation rules. The label does not verify a cover or an uploaded download;
review the output and complete the applicable packaging checks.

For a customizable publication, Test Publish a PDF before packaging. The PDF
provides the example shown in Create Documents. Packaging does not include HTML
examples or their support files; HTML remains available for Test Publish and
ordinary publishing. Pre-published materials retain their PDF and Word downloads.
Repackage and resubmit an existing template to remove its old HTML example from
the distributed package.

---

#### 6a. Choosing an Output Format

When you click Publish, you will see options to generate your document as a PDF, Word file, or HTML preview. Choose the format that matches your intended use:

* PDF — for sharing a final read-only document, printing, or binder inserts.
* Word (.docx) — for sharing a document that others may still need to edit or annotate.
* HTML — for a browser-viewable proof or online sharing.

The system processes your current document and profile together to produce the output. You do not need to set up anything special for most documents; the defaults work for standard use.

#### PDF Image Layout for Authors

PDF publishing automatically coordinates most images that have text wrapping
around them. For example, place a left- or right-floating image at the start of
a normal, top-level paragraph, with no second wrapped image in that paragraph:

```markdown
![Board members at a meeting](images-md/meeting.jpg){width=45% position=float-left}
The board reviews the agenda before discussing each item.
```

Fenced code blocks show examples literally; image paths inside them are not
checked as images during template validation.

Text may follow the image in the same paragraph or in the next paragraph. The
image options must immediately follow the closing parenthesis, on the same
line. The image and caption form one frame: a caption above the image aligns
with the first adjacent text line. When the caption is below, the image aligns
with that line.

For these **coordinated images**, PDF publishing measures the frame, reserves
space before any immediately preceding heading or chain of headings, and wraps
text beside the frame. It closes the wrap before a following heading, list,
styled paragraph, or other block that cannot safely continue it. When there is
too little text to fill the space beside an image, some blank space may remain.
An image too tall to fit is scaled down and placed without text wrapping.
Review the published PDF, especially with long headings, unusual page sizes,
large images, or long captions.

If publishing reports a paragraph-style error, look for the displayed style
marker and nearby text in the template. The nearby text comes from the
processed document, so profile substitutions or formatting may differ from
the template. For PDF, a drop cap can share a paragraph with one coordinated
floating image placed at the start of that paragraph. The drop cap applies to
the first letter of the text, not the image. If that paragraph is too short
to fill the space beside the image, the next paragraph starts below the image.
Other image contexts and output formats may still report a style error.

Older templates may contain PDF layout adjustments. For coordinated images:

* `close_frame`, `adjust_frame_ht`, and `pdf_anchor_strict` are ignored; the
  automatic layout replaces them rather than applying their specified values.
* `keep_with_next` is replaced by the image reservation on the immediately
  preceding heading or heading chain. On other headings it still controls how
  much space to reserve with the following content. Use it where needed; it is
  not necessary to add it to a heading immediately before a coordinated image.
* `md_cap_ht_adj` adjusts Markdown caption layout; it does not adjust the PDF.

These settings can remain in existing templates. You may remove the first three
from a coordinated image, but check the PDF again after editing. Do not remove
them indiscriminately: images inside lists or tables, multiple wrapped images
in one paragraph, and other images outside the coordinated case retain their
previous handling, as does legacy PDF layout.

To select that previous PDF layout for an entire document, add this setting to
its YAML front matter:

```yaml
pdf_image_layout: legacy
```

The default is `coordinated`; the setting does not change Word or HTML output.
Changing modes can change page breaks and the effect of existing adjustments,
so test the published PDF after switching.

---

#### 6b. Adding a Cover Page (Normal Mode)

Your published document can include a cover page that fills the first page with a design image. This is optional, and you control it in Publication Properties.

**How to add or change a cover:**

1. In the Publish area, open Publication Properties.
2. Find the Cover section and make sure **Include cover** is checked. If it is unchecked, no cover will appear in your output even if one is saved.
3. Click **Select Cover**.
4. A panel opens showing available cover images. Click the thumbnail of the cover you want.
5. After clicking, look at the green status line just below the cover controls. It should now show the name of the file you chose, for example:

- *Saved cover: cover-example-2.png*

6. If the status line does not update, try clicking the cover thumbnail again.
7. Click **Save Publication Properties** to save your choice.
8. Publish your document. The selected cover will appear as page 1.

> **Important:** Saving Publication Properties is required. If you select a cover and close the window without saving, your selection will not be remembered.

**If the wrong cover still appears in your output:**

1. Open Publication Properties.
2. Click Select Cover and click the correct thumbnail again.
3. Confirm the status line updates.
4. Save Publication Properties.
5. Publish again.

---

#### 6c. Adding a Cover Page (Author Mode)

Authors have the same cover selection ability as normal users, plus the ability to edit cover content and save updated versions for use in templates. The overall process is the same.

**How to add or change a cover in Author Mode:**

1. Make sure you are in Author Mode.
2. Open Publish and then Publication Properties.
3. In the Cover section, check **Include cover**.
4. Click **Select Cover**.
5. The panel shows two sections: covers already saved for this template (at the top), and shared cover designs you can draw from (below).
6. Click the thumbnail of the cover you want.
7. If you need to edit the cover design before using it, use the cover editing controls, make your changes, and then save the cover using the **Save Cover** button.
8. Confirm the green status line shows your intended cover file.
9. Click **Save Publication Properties**.
10. Publish and check that page 1 of the output is your intended cover.

> **Author tip:** After selecting or editing a cover, always confirm the status line before saving. This prevents accidentally publishing with an older cover design that was previously saved for the same template.

Illustrator is useful for designing cover artwork, but its SVG export may not retain every editable text setting, such as alignment or leading. Before distributing an exported SVG as a template, select it in Cover Builder, check each editable text field's settings, and use **Save as Template**. Reopen the saved template and check the layout; then place the corrected SVG in the appropriate cover folder or folders. For layer organization, text fields, fonts, export settings, and the complete workflow, see **Cover Builder: Designing Cover Artwork**.

---

#### 6d. Cover Fallback: What Happens If No Cover Is Found

The system looks for a cover file in a specific order. If it cannot find a usable file at one level, it automatically tries the next. Understanding this order helps you know where to look if the wrong cover appears.

**In Normal Mode**, the system checks in this order:

1. The cover you selected and saved in Publication Properties for this specific document.
2. Cover files stored in the document's own cover folder:
   `docs_factory/userfiles/[assn_ID]/documents/[Document_Name]/cover/`
3. Cover templates you have saved to your user library:
   `docs_factory/userfiles/[assn_ID]/cover_templates/`
4. Shared global cover templates (last resort):
   `docs_factory/publications/cover_templates/`

**In Author Mode**, the system checks in this order:

1. The cover you selected and saved in Publication Properties for this specific template or document.
2. Cover files in the template's own cover folder (preferred location):
   `docs_factory/authorfiles/[author_ID]/templates/[Template_Name]/cover/`
3. Cover templates you have saved to your author template library:
   `docs_factory/authorfiles/[author_ID]/cover_templates/`
4. Shared global cover templates (last resort):
   `docs_factory/publications/cover_templates/`

**What this means in practice:**

* Keep the covers you want for a given document or template in the document/template's own `cover/` folder. That ensures the right cover is found first.
* If you have covers with similar names in multiple locations, the one found earliest in the order above wins, which can cause confusion.
* If no usable cover file is found at any level, no cover page is added, even if Include cover is checked.

**For full step-by-step detail and additional troubleshooting, see the standalone cover guides:**

* [Normal User Cover Guide](./Cover_Normal_Mode.md)
* [Author Mode Cover Guide](./Cover_Author_Mode.md)

---

## Drafting Roadmap For Remaining Chapters

### Chapter 4: Create Document Or Create Template

Describe document/template selection, startup decisions, and when to branch into authoring workflows.

### Chapter 6: Publish And Output Management

See above for the full content of this chapter, including cover page setup for normal and author modes with fallback level explanations.

### Chapter 7: Edit Document Or Template

Describe editing behavior, expression-driven content expectations, and collaboration-safe editing patterns.

### Chapter 6: Publish And Output Management

Describe format choices, validation expectations, and output troubleshooting patterns.

### Chapters 7-9: Legal Insert Operations

Integrate and refine the legal insert chapter draft material into three chapters:

1. fundamentals and insert semantics
2. source maintenance and verification
3. review/apply lifecycle and decision quality

### Chapter 10: Troubleshooting And Recovery

Consolidate user-facing issue diagnosis, safe reset steps, and escalation guidance.

### Chapter 11: Glossary

A plain-language glossary of Jurisdiction Context Engine terms (Adaptive Topic, fallback, author layer, system layer, pending, accepted, applied) already exists in [Start Here: How Jurisdiction Customization Works](../admin/Jurisdiction_Context_Orientation.md#glossary). Link to it here rather than duplicating definitions.

## Relationship To Technical Documentation

User-facing workflows stay in this guide.

Implementation architecture, resolver behavior, endpoint contracts, cache/audit internals, and maintenance guidance for coders remain in:

* [Jurisdiction Context Engine Technical Guide](../admin/Technical_Guide.md)
