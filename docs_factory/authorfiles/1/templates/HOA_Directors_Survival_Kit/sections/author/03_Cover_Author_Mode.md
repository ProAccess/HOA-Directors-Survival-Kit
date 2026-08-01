<!-- GENERATED FILE - DO NOT EDIT HERE.
     Canonical source: docs_factory/Documentation/author_guide/03_Cover_Author_Mode.md
     Regenerate: php docs_factory/utilities/sync_guides_to_templates.php -->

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

## If the Wrong Cover Is Published
1. Reopen Publication Properties.
2. Click Select Cover and choose the intended cover again.
3. Confirm the saved status line updates.
4. Save Publication Properties.
5. Publish again.
6. If needed, remove old cover variants from unused fallback folders to avoid accidental reuse.
