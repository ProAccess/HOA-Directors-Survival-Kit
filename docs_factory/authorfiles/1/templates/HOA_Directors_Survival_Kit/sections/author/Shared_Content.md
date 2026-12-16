# Shared Content: Write It Once, Use It Everywhere

Some material belongs in many templates: your firm's disclaimer, a standard
signature block, a logo. Copying it into each template by hand works until the
day the disclaimer changes. Then someone has to remember every place it lives,
and the one that gets missed is the one a client publishes.

The **common content folder** solves this. You keep one master of each shared
item, and the app updates unedited template copies when you save a master.

## How It Is Organized

The `common_content` folder is in your templates area. It is the
one place you edit shared material: open its files in the editor just as you would
any template file. It holds Markdown text and images alike, and you may organize it
into subfolders such as `logos`.

Each template that uses shared material keeps its own copies in a folder named
`common`. The app manages those copies for you, so the editor does not show them
and you cannot change them by accident. If a validation message points to a copy,
the editor opens the corresponding file in `common_content` instead. Your template
refers to the copies, never to `common_content` directly:

```text
{requireOnce("common/Firm disclaimer.md")}
![](common/logos/firm-logo.png){width=30%}
```

Why copies? Because a published template must work on its own. When an
association creates a document, it receives the template and everything the
template needs. Copies also protect you: changing `common_content` never silently
changes a published release or a document already delivered to an association.

## Using Shared Content in a Template

You rarely need to type a reference. In the editor's **Variables / Functions**
panel, choose `include`, `includeOnce`, `require`, or `requireOnce`, then choose
**Shared Files** and select the file. The template receives its copy, along
with any shared files that file needs, and the statement is inserted for you.
For shared text that every document must contain, such as a disclaimer, prefer
`requireOnce`: a missing file is reported as an error, and accidental duplicates
are skipped.

Images work the same way. Choose **Shared Files** or **This template** in
**Insert Image**. Choosing a shared image gives the template its copy and inserts
the image.

Choosing **This template** instead inserts one of the template's own files. Its
path is written from the template's main folder, which is where the app looks for
it, so it works from any subfolder. The file browser opens in `images-md`.
Use the directory links and double-click folders to find other image folders;
the browser offers images in folders whose names contain `images` and their
subfolders. Double-click an image or choose **Select**. **Upload Image to
images-md** places a new image in the template's main `images-md` folder.

## Managing Shared Content

In **Publish**, each template shows a one-line shared content summary. Choose
**Manage shared content…** to open its list.

- **Available in common_content** lists shared files this template does not
  use. **Add to template** copies the file and any other shared files it
  references, such as the logo a disclaimer displays. **Copy** places the
  reference to paste into your template on the clipboard.
- **Referenced but missing** lists shared files your template mentions but does
  not yet have. Add them from `common_content`.
- **This template's copies** shows each copy's status and what to do about it.

| Status | What it means | What to do |
|---|---|---|
| Up to date | The copy matches `common_content` | Nothing |
| common_content has a newer version | Someone improved the master | **Update**, then test |
| Copy changed outside common_content | The copy was changed outside the editor, for example by a restored backup | **Replace Shared File** to make the copy the master, or **Use Shared File** to discard the change |
| Copy and common_content both changed | Both versions changed | Compare them, then choose one |
| Differs from common_content | The copy differs, and the app cannot determine which version changed | Compare them, then choose one |
| Only in this template | A new file in `common` not yet shared | **Save as Shared File** |
| Removed from common_content | The master was deleted | **Save as Shared File** to restore it, or delete the copy |

**Update all** updates every copy that has not been changed. It never overwrites
a changed copy; those wait for your decision.

## Editing Shared Content

Open the file in `common_content`, make your change, and save. The app updates
unedited copies automatically and reports which templates changed. It also adds
available shared files newly referenced by those templates. Copies changed
outside the app and templates frozen for retirement are not overwritten; the
report identifies them for review in **Manage shared content…**. If a
dependency is missing from `common_content`, add it and resolve the missing reference.

Changed templates show a persistent **retest recommended** warning for each
publication until that publication completes Test Publish against the current
shared content. You may package without retesting, but review the change first.
An older package must be rebuilt before publishing. Retesting and rebuilding
are separate steps; rebuilding does not clear the test warning. Publish also
shows which catalog destinations have not been recorded as receiving the current
shared content from this installation; testing or packaging alone does not clear
that reminder. The command-line deployment updates the server's record but does
not clear the development computer's live-publication reminder.

A shared file may include other shared files and display images from `common_content`,
and refers to them as `common/...` just as templates do. That way it works in every
template that uses it. Its **Insert Image** dialog therefore lists only shared
images from `common_content`, and the editor preview shows them from that folder.

If one template needs a slightly different version, give it its own `common_content` file,
such as `Disclaimer - short form.md`. Text that only one template uses belongs in
that template, outside `common`.

## Before You Package

Packaging waits until every shared copy is up to date and every referenced file
is present. This is deliberate: a disclaimer is exactly the kind of text that
must not quietly fall behind. If packaging stops, open **Manage shared
content…**; the message names each file needing attention.

Associations that already created documents keep the version they received.
To deliver an updated disclaimer, update the template, test it, and publish a
new version.

## Good Habits

- Write shared files so they read well in every template that uses them. A
  shared file may use profile variables and expressions like any template text.
- Keep images a shared file displays in `common_content` too, and refer to them as
  `common/...`. A reference to a template's own `images-md` folder works only in
  templates that have that same image.
- Review which templates use a shared file before changing it. The update report
  after saving, and the **Used by** column in **Manage shared content…**, show
  where your change travels.
