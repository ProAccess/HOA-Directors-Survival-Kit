# Managing the Template Catalog

The template catalog is the menu of documents users see on the **Create Documents** page. Authors
fill it by submitting templates; administrators decide what users actually see and what comes
first. This chapter explains how to do that from **Site Administration**.

## Where entries come from

A catalog entry is created the first time an author submits a template with **Package &
Publish**, or when a developer promotes one with `./deploy-template.sh`. Each publication in
the template becomes its own entry. Its title, subtitle, description, files, and type come
from the author's template and are refreshed every time the template is resubmitted.

Your settings, described below, belong to administrators. Resubmitting a template never
changes them, so an author can fix a typo without undoing your decision to hide or feature
their work.

Each publication in a template has one of three types, set by the author in the template's
`_publications.json` file:

- **Publication** — a document an association generates and adopts, such as the Directors
  Handbook. Users see a reminder that an attorney must review it before use.
- **Companion** — a supporting item, such as the cover and spine inserts for the binders
  that hold an association's documents. Companion items appear after the publications
  without the legal-review reminder.
- **Internal** — material that is never offered to users, such as the Authors and
  Administrators Guides. Internal publications are never added to the catalog.

## The Template Catalog panel

Open **Site Administration** and scroll to **Template Catalog**. Each row is one entry:

| Column | What it tells you |
|---|---|
| **ID** | The entry's catalog number. Usage history is recorded against it. |
| **Publication** | A readable label identifying the entry. The document's customized title can differ. |
| **Author** | Who submitted it, and their organization. |
| **Template / entry file** | Where the entry's files live, for troubleshooting. |
| **Type** | Publication or Companion. |
| **Uses** | How many documents users have generated from it. |
| **Shown** | Whether users may see it. |
| **Featured** | Whether the entry carries a Featured badge. |
| **Order** | Controls for changing the entry's position within its section. |

Changes to **Shown** and **Featured** save automatically. The row shows **Saving...**
and then **Saved**. If saving fails, the checkbox returns to its previous setting and
an error appears; reload the dashboard to confirm the current state.

### Showing and hiding an entry

Uncheck **Shown** to remove an entry from Create Documents — for example, while an author
corrects a problem, or to retire an outdated template. Nothing is deleted: the entry, its
files, its usage history, and documents associations have already created all remain. Check
the box again to bring it back.

A newly submitted entry starts out shown if its title and description are complete, and
hidden otherwise.

### Featuring an entry

Check **Featured** to give an entry a gold "Featured" badge, or uncheck it to remove the
badge. This does not change its position.

To change the order, drag the handle or use the arrow buttons. The order saves
automatically. While dragging, hold the pointer near the top or bottom of the window
to scroll. Publications and companion items are ordered separately; newly submitted
entries follow the saved order.

### When an entry isn't listed

A warning beneath **Shown** explains why an enabled or author-withdrawn entry is not listed:

| Status | What to do |
|---|---|
| Listed in Create Documents | Nothing; users can see it. |
| Hidden by an administrator | Check **Shown**, if it should be visible. |
| The author's publishing permission is off | The author's account isn't permitted to publish. Turn that permission on only if they should be. |
| The catalog files are missing on this server | The entry exists but its files don't. Ask the author to resubmit the template. |
| Resubmit the template to give this entry its catalog identity | An entry from before the catalog's current design. Resubmitting the template fixes it. |
