# Shared Content: Write It Once, Use It Everywhere

Some material belongs in many templates: your firm's disclaimer, a standard
signature block, a logo. Copying it into each template by hand works until the
day the disclaimer changes. Then someone has to remember every place it lives,
and the one that gets missed is the one a client publishes.

The **shared content library** solves this. You keep one master of each shared
item, and the app tells you exactly which templates need updating when a master
changes.

## How It Is Organized

Your library is the `common_content` folder in your templates area. Open and edit
its files in the editor just as you would any template file. It holds Markdown
text and images alike, and you may organize it into subfolders such as `logos`.

Each template that uses shared material keeps its own copies in a folder named
`common`. Your template refers to those copies, never to the library directly:

```text
{requireOnce("common/Firm disclaimer.md")}
![](common/logos/firm-logo.png){width=30%}
```

Why copies? Because a published template must work on its own. When an
association creates a document, it receives the template and everything the
template needs. Copies also protect you: changing the library never silently
changes a template you have already tested, published, or delivered.

## Managing Shared Content

In **Publish**, each template shows a one-line shared content summary. Choose
**Manage shared content…** to open its list.

- **Available in the shared library** lists library files this template does not
  use. **Add to template** copies the file and any other shared files it
  references, such as the logo a disclaimer displays. **Copy** places the
  reference to paste into your template on the clipboard.
- **Referenced but missing** lists shared files your template mentions but does
  not yet have. Add them from the library.
- **This template's copies** shows each copy's status and what to do about it.

| Status | What it means | What to do |
|---|---|---|
| Up to date | The copy matches the library | Nothing |
| Library has a newer version | Someone improved the master | **Update**, then test |
| Edited in this template | The copy was changed here | **Save to library** to make it the master, or **Use library version** to discard the edit |
| Changed here and in the library | Both versions changed | Compare them, then choose one |
| Only in this template | A new file in `common` not yet shared | **Save to library** |
| Removed from the library | The master was deleted | **Save to library** to restore it, or delete the copy |

**Update all** updates every copy that has not been edited in the template. It
never overwrites an edit; those wait for your decision.

## Two Ways to Edit

**Edit the master.** Open the file in `common_content`, make the change, then
update each template that uses it. This suits a planned revision.

**Edit in context.** Open a template's copy in its `common` folder, run Test
Publish to see the change in a real document, then choose **Save to library**.
Every other template using that file will then show **Library has a newer
version**, so none is overlooked.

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
- Keep images a shared file displays in the library too, and refer to them as
  `common/...`. A reference to a template's own `images-md` folder works only in
  templates that have that same image.
- Review the **Used by** column before saving to the library; it shows where your
  change will travel.
