# Template-Special Settings: Forms for Your Template

An association profile contains information that many documents can share: the
association's name, governing structure, amenities, and other facts. A particular
template may need something more. A training plan might use an estimated cost per
attendee. A handbook might need assumptions for an illustrative financial report.
Those choices belong with the publication, not necessarily in every association's
profile.

**Template-Special Settings** lets you define a form for that additional
information. You choose the fields, group them into sections, supply defaults, and
add calculations and checks. The template can then use the resolved values when
it generates a document.

> **Current permissions:** Authors can create and edit definitions in their own
> template workspace and set a publication's values. Normal users do not edit
> these settings; their documents use the author's saved choices, recalculated
> with the user's own profile. Do not design a form expecting each normal user
> to answer its questions during document creation.

The settings form does not add fields to the association profile. Only
administrators can inspect the profile form definition, and saving changes to
that definition is not enabled.

## Definition, Values, and Results

It helps to separate three things:

1. **The definition** describes the form: its fields, labels, defaults, layout,
   calculations, and checks. The default definition is stored in the template
   folder as `template-settings.json`.
2. **Publication values** are the editable choices saved in that publication's
   YAML file. Publications can share a definition while keeping separate values.
3. **Results** are calculated from the definition, saved choices, and the active
   association profile. They are recalculated for the profile in use rather than
   saved as competing inputs.

A definition can declare profile fields as read-only inputs. For example, an
association's number of homes can inform a calculation without creating another
place to edit that fact. Declaring profile inputs currently requires the advanced
JSON view; the visual editor lets you change sample values for those inputs.

For an existing publication, saved choices take precedence over defaults. Active
legacy overrides can also supply values where applicable. Changing a default
does not replace a value already saved for a publication. Use the settings form's
**Restore Definition Defaults** when you intentionally want to reset its draft,
then apply and save the publication properties.

## Open or Create a Form Definition

1. Turn on **Author Mode** and select a template in your own author workspace.
2. On the **Publish** page, open its **Publication Properties**.
3. Find **Template-Special Settings**.
4. Choose **Edit form definition…** to work on an existing definition. For a
   template without one, choose **Create template settings form…**.

Creating a form opens a starter **draft**; it does not immediately create a file.
The starter includes an example numeric field, which you can adapt while learning
the editor. A template with a definition also has a **Configure** button for
editing publication values. That button and **Edit form definition…** have
different jobs: one edits values, the other changes the form itself.

## Design the Form

Start with the questions the publication actually needs. Give each field a
clear label, a useful default, and help text explaining the expected unit or
decision. Group related fields into sections in the order an author is likely to
use them. A small, understandable form is easier to maintain than a large form
that tries to anticipate every possibility.

In the definition editor you can:

- Set the definition's identifier, title, and description.
- Add sections, edit their labels and descriptions, and change their order.
- Add **number**, **text**, and **boolean** fields. Edit labels, help, defaults,
  numeric minimums and maximums, and section assignments.
- Add calculations to fields and checks that must pass. Use the formula-reference
  picker to insert a field or input identifier at the last expression cursor.
- Edit supported labels, values, and expressions in an existing table.
- Enter sample profile inputs and preview the result.

Help for a top-level field can include expressions using the field and declared
profile input identifiers. Results update when you calculate the preview.
Use the supported pure functions: `ifThen`, `hasText`, `lengthOf`,
`valueExists`, `min`, `max`, `round`, and `ceil`. Test the help with
representative profiles and inputs. Table-column help is not yet displayed.

Choose identifiers carefully. An identifier is the stable name a calculation or
template uses; a label is the wording a person sees. After a definition is saved,
existing field, input, table, row, and column identifiers cannot be renamed or
removed, and existing field, profile-input, and table-column types cannot be
changed through this editor. These restrictions protect references and saved
values. Changing a label is different: it does not change the identifier.

The editor checks that each top-level field and table appears exactly once in the
section layout. Move a field using **Field section**; moving its position in
**Fields** changes its order within its section. A table section identifies its
table rather than listing individual fields.

## A Small Calculation Example

Suppose your template illustrates an annual training expense. Create three
numeric fields:

| Identifier | Label | Example default | Purpose |
|---|---|---:|---|
| `attendee_count` | Number of attendees | 5 | Editable assumption |
| `cost_per_attendee` | Cost per attendee | 40 | Editable assumption |
| `training_total` | Estimated training expense | 0 | Calculated result |

For `training_total`, enter this in **Calculation expression**:

```text
attendee_count * cost_per_attendee
```

With the example defaults, the calculated result is 200. The calculation uses
identifiers, not display labels. In the settings form, assumptions are editable
and calculated values are shaded. A change to an assumption marks calculated
results as needing recalculation.

To use the result in your Markdown template, insert the corresponding resolved
variable. In a real template, the following expression is evaluated; it is shown
in a fenced example here so that this guide displays the expression itself:

```text
Estimated training expense: {pub_setting_training_total}
```

The `pub_setting_` prefix is how resolved settings are made available to template
expressions. Use the field identifier after that prefix. Add this expression to
the actual template where the result belongs, outside a fenced code block.
Creating a form alone does not insert values into your document.

The settings calculator supports arithmetic and comparisons and a limited set of
pure functions: `ifThen`, `hasText`, `min`, `max`, `round`, and `ceil`.
Calculations in the form definition do not use the surrounding brace notation
used by Markdown template expressions. Unknown identifiers, circular
dependencies, unsupported functions, and invalid values are reported rather
than silently accepted.

You can add a check, for example, to require a positive number of attendees:

```text
attendee_count > 0
```

Give the check a useful message, such as “Enter at least one attendee.” A check
must evaluate to true for the definition and values to pass validation. Test
both passing and failing values; a check that never fails is not much of a
lookout.

## Bring Profile Facts Into a Calculation

The same definition can combine an author's assumption with a fact from each
association's profile. For example, to illustrate training for one attendee per
home, a calculated field can multiply the profile's `num_homes` by the editable
`cost_per_attendee` field. Describe the one-per-home assumption clearly; it is
an illustration, not a head count.

To declare that profile input:

1. In **Advanced JSON draft**, choose **Refresh JSON from visual draft**.
2. In the existing `inputs` object, add this member without removing other
   inputs. Include a comma between members when needed:

   ```text
   "num_homes": {"type": "number", "default_value": 0}
   ```

3. Choose **Import JSON into visual draft**. Add a numeric calculated field, for
   example `one_per_home_total`, and enter this calculation:

   ```text
   num_homes * cost_per_attendee
   ```

4. Under **Profile inputs and sample data**, try a sample home count and choose
   **Validate and preview**. Use **Open form preview** to inspect the form.
   Then save the definition and publication values as described below.

Use the exact identifier of an existing profile field and declare a compatible
type. The default is used when that profile value is missing; a real zero is
retained. A default of zero is not evidence that an association has no homes, so
choose defaults and explanatory text with care. Test the result with actual test
profiles as well as sample data.

## Preview, Save, and Apply

The definition and the publication's values have separate save steps:

1. In the definition editor, choose **Validate and preview** to calculate sample
   results and check the definition. **Open form preview** shows the draft using
   the settings-form layout; changes there are for preview only.
2. Test representative sample profile values and assumptions, including zero,
   missing information where applicable, and boundary values. Review the
   calculation results and any validation messages.
3. Choose **Save definition** only when ready. Confirm the warning: this saves
   the definition immediately for every publication using it. It is not undone
   by cancelling Publication Properties.
4. Cancel and reopen Publication Properties so it loads the newly saved
   definition. The older Properties draft cannot save settings after a definition
   change.
5. Choose the **Configure** button, enter the publication's values, and use
   **Calculate Preview**. Select **Apply to Publication Properties**, then
   **Save Publication Properties** to commit those values.
6. Run **Test & Debug** with representative profiles, then test-publish and
   inspect the document. Check the actual output, not just the form preview.

Cancel in the definition editor discards unsaved definition edits. Cancel in the
Configure dialog discards its un-applied values; cancelling the parent
Publication Properties dialog discards its pending value changes. Neither cancel
reverses a definition already saved in step 3.

## Advanced JSON and Recovery

The **Advanced JSON draft** section lets you inspect, import, and download a
definition draft. Use **Refresh JSON from visual draft** before copying the
current visual changes into the JSON view. After editing JSON, choose **Import
JSON into visual draft** to bring those changes back into the editor; merely
typing in the JSON box does not apply them.

Some structural operations, including adding a table, currently require the
advanced JSON view. Table definitions can have fixed rows, calculated columns,
and row-specific applicability expressions. In table expressions, the `ROW_`
prefix refers to a value in the current row. Do not assume that the visual
editor can create every table structure.

Keep the definition valid and preserve properties you do not intend to change.
The server validates defaults, sample values, and existing same-folder
publication values before a definition is saved. It also checks for conflicting
edits in another window. If a definition has changed elsewhere, reopen the editor
and review the current version before trying again.

When an existing definition is saved, the previous version is retained as a
backup with `.previous` appended to its filename. **Load previous saved
definition into draft** loads it for review; it does not restore it
automatically. Validate and explicitly save a recovery draft.
The identifier protections still apply, so a backup that omits identifiers added
since then may need adjustment before it can be saved.

## Before Sharing a Template

- Confirm that each assumption is appropriate for the intended audience and
  that help text explains units and limits.
- Check that template expressions refer to the correct resolved settings.
- Test profiles with different sizes and relevant amenities, including zero and
  missing values where appropriate.
- Confirm calculated totals and validation messages with independent examples.
- Test the publication as a normal user: the author's settings should be used
  with that user's profile, without offering a settings editor.
- Package and test the template again after changes. The validated definition
  travels with the package; existing generated documents do not update
  automatically when the definition changes.

The Directors Handbook's financial examples provide a larger working model:
budget assumptions, reserve components, calculated results, and reconciliation
checks. They are teaching examples, not actual association accounts or a
professional reserve study.
