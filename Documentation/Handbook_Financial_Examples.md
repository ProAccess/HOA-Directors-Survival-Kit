# Maintaining the handbook's financial examples

These tables are teaching examples, not actual association accounts or a professional
reserve study. They adapt to the selected profile. No source spreadsheet has been
found in the repository or its tracked spreadsheet history.

## Files and provenance

- [template-settings.json](../docs_factory/authorfiles/1/templates/Directors_Handbook/template-settings.json)
  defines the editable assumptions, form layout, calculations, and checks.
- [calculated_values.md](../docs_factory/authorfiles/1/templates/Directors_Handbook/calculated_values.md)
  binds resolved settings to the existing budget and financial-statement variables
  and retains the other calendar and operating-category calculations.
- [reserve_example_values.md](../docs_factory/authorfiles/1/templates/Directors_Handbook/reserve_example_values.md)
  binds resolved reserve values to existing template variables and retains
  component descriptions and profile-based building counts.
- [Directors Handbook core.md](../docs_factory/authorfiles/1/templates/Directors_Handbook/Directors%20Handbook%20core.md)
  contains the presentation tables.

Git history records profile-responsive budget changes on April 18, 2026
(`7b59b69e`), the reserve example on April 19 (`b2572e6b`), and financial-statement
repairs on April 24 (`8ab947d0`). The April 19 generated report had nonzero
replacement costs, annual funding, and transfer percentages.

## Inputs and adjustment points

| Assumption | Where to adjust | Current approach |
|---|---|---|
| Example annual budget | Association profile | Annual budget; if absent, homes × monthly dues × 12 |
| Operating/reserve shares | Template-Special Settings | Defaults: 67% operating, 33% reserves; editing either immediately sets the other to total 100% |
| Utility mix | Template-Special Settings | Electricity/water/sewer/garbage/gas/telecom weights: 6/10/8/6/3/1 |
| Operating category mix | `pct_corporate`, `pct_utilities`, `pct_fixed_maintenance`, `pct_repairs` formulas | Relative weights: 12/34/15/6 |
| Reserve contribution | Template-Special Settings; definition's `annual_transfer` formula | Budget × (base percentage less amenity adjustments) |
| Component applicability | Profile and definition's row applicability expressions | Inapplicable components receive zero weight |
| Component allocation | Reserve component table in Template-Special Settings | Relative weights, normalized across applicable components |
| Useful and remaining lives | Reserve component table in Template-Special Settings | Explicit illustrative years |
| Statement period | Template-Special Settings | Six months by default |
| Example cash, receivables, prepayments, and payables | Template-Special Settings | Multiples or percentages of example budget/income/expenses |

The reserve contribution currently uses its own 33%-based formula; it does **not**
automatically follow the publication's reserve-share allocation. The definition
now supplies one annual transfer result to both reserve and statement variables.

## How the reserve example works

1. Choose the illustrative annual reserve contribution.
2. Add the applicable component weights.
3. Allocate annual funding: contribution × component weight ÷ total weight.
4. Derive replacement cost: component annual funding × useful life.
5. Calculate transfer percentage: component weight ÷ total applicable weight × 100.
   This is equivalent for a nonzero contribution and remains defined for a zero budget.

Replacement costs are therefore **derived from the funding allocation**, not
independently estimated project costs. The model intentionally balances to its
chosen contribution.

The displayed **% Funded** is calculated as
(useful life − remaining life) ÷ useful life × 100. It represents an assumed
age-based funding position, not measured reserve adequacy or actual cash allocated
to that component. Do not use it to judge an association's real reserve position.

## Safe maintenance workflow

1. Choose a test profile and note its budget, home count, and amenities.
2. Change assumptions, not individual displayed table cells.
3. Use **Apply to Publication Properties**, then **Save Publication Properties**.
   Operating/reserve percentages balance immediately in the draft; other financial
   results display **Needs recalculation** until Calculate Preview runs. Older
   relative-weight allocations retain their effective split when loaded.
   Enter in a settings input recalculates the preview; Escape closes only the
   settings dialog and discards changes that have not been applied.
4. Check component annual funding against the total transfer and percentages
   against 100%. Allow small display differences from rounding.
5. Check the operating budget and financial statements, including assets =
   liabilities + equity.
6. Test profiles with and without pools, courts, common buildings, and pavement.
7. Run Test & Debug, then regenerate the publication. Previously generated HTML
   and PDF files do not update merely because calculation code changed.

Run `php docs_factory/tests/financial_runtime_values_test.php` to check numeric
runtime dependencies, reassignment, and reserve reconciliation. This test does
not replace reviewing the published financial tables.

## Template-Special Settings

In author mode, open the handbook's **Publication Properties**. Under
**Template-Special Settings**, choose **Configure Financial Examples…**.
The dialog includes budget and utility assumptions, statement
assumptions, calculated balance-sheet totals, and all 21 reserve components.
The form follows the financial workflow: budget allocation, reserve transfer,
utility mix, statement assumptions/results, balance-sheet assumptions/results,
and reserve components with reconciliation totals. Utility weights sit beside
their calculated shares; balance-sheet assumptions sit beside the amounts they
produce. Labels appear above aligned controls. White controls are editable;
shaded values are calculated. **How calculated** expands the formulas once per
section rather than adding a disclosure to every table cell. On narrow screens,
paired fields stack and the reserve table scrolls within its own region.

The dialog takes a snapshot of the current profile when opened. Edit the
assumptions and select **Calculate Preview**. Changes invalidate displayed
results until recalculated. **Apply to Publication Properties** validates the
draft and returns it to the parent dialog. **Save Publication Properties** commits
the values. Cancel or Escape in the child discards its un-applied edits; Cancel
in the parent discards all pending changes, including applied child edits.
Reopen the child to use a changed profile.

**Restore Definition Defaults** changes the draft only. Apply and Save are still
required. Zeros are retained. The form checks values on the server before saving;
invalid settings stop generation with an error. If properties or the definition
changed in another window, reopen the parent dialog before saving.

Values are editable by authors only. Normal users receive the author's settings
with their own profile; they are not offered this editor. Profile facts remain
profile facts, and calculated results are recomputed rather than saved as inputs.

The template-local default definition is `template-settings.json`.
Version 1 defines typed profile inputs with defaults, editable fields, calculated
fields, fixed-row tables, sums, and validation checks. Table formulas use the
`ROW_` prefix to reference that row's fields. An input may be numeric, boolean,
or text; this handbook's editable assumptions are numeric. Zero is retained;
blank numeric assumptions are rejected rather than silently defaulted.
Definitions use `default_value` and `hlpMsg`, consistent with the profile field
vocabulary. Top-level field help can include expressions evaluated against the
calculated settings and declared profile inputs. Table-column help is not yet
displayed.

An optional `sections` list controls the presentation without changing formulas.
Each section has an `id`, `label`, optional `description`, and either an ordered
`fields` list or a `table` identifier. When sections are supplied, every top-level
field and table must appear exactly once; unknown, duplicate, or omitted entries
are rejected. Definitions without sections retain a default field-and-table
layout. This keeps handbook-specific organization in the definition, not the
shared renderer.

Calculations run through the existing Symfony handler. The shared service uses
Symfony's lexer to allow only pure supported functions and scalar arithmetic/
comparisons. It rejects unknown references, cycles, object/collection access,
unsafe functions, invalid ranges, and nonfinite results. Applicability controls
applied weights without erasing the editable allocation assumption.

Transfer shares are calculated from weights, so they remain meaningful allocation
shares when the example budget is zero; actual component funding is then zero.
This avoids dividing zero funding by a zero transfer. As in the original model,
the reserve base percentage remains separate from operating/reserve allocation
allocations.

### Storage, migration, and generation

Each publication's YAML has its own versioned namespace, even when variants share
one definition:

```yaml
template_settings:
  version: 1
  definition: template-settings.json
  definition_id: handbook_financial_examples
  values:
    roofs_allocation: 14
```

Only editable assumptions are stored. Missing values use definition defaults,
then active legacy overrides, then explicit saved values. Disabled legacy
overrides stay inactive; the original `special_author_overrides` block is retained
for recovery. All-zero legacy budget or utility totals retain their former
fallback behavior. Explicit new values take precedence, including zero.

The shared resolver feeds `pub_setting_` values into the existing Symfony-first
expression pipeline. The handbook's existing public variable names are retained.
Editor Test & Debug, author generation, normal creation, and publication metadata
loading use this same resolver. Changing profiles recalculates results. Existing
generated documents are not retroactively rewritten.

YAML commits use revision checks, a publication-folder write lock, and staged
atomic replacement. Packages include the selected definition and saved values;
package validation rejects missing or invalid definitions. Definition contents,
saved YAML values, and profile inputs participate in preparation-cache
fingerprints. No prepared content is reused after those inputs change.

Run `php docs_factory/tests/template_settings_preview_test.php` for all-component
comparison against recorded financial baselines, validation, and reconciliation.
Run `php docs_factory/tests/template_settings_persistence_test.php` for migration,
round trips, permissions, variant isolation, conflict handling, and package
validation. For the
browser regression, load `docs_factory/tests/template_settings_preview_browser_test.js`
in a disposable, hydrated author page and run `runTemplateSettingsPreviewTests()`.
It uses a temporary, nonzero financial fixture and restores the original profile
fields afterward. It checks grouping, label associations, alignment, contained
scrolling, edit/recalculate, zero values, defaults, errors, discard/reopen, and
absence of the preview on unrelated templates. Run at desktop and narrow viewport
widths.

For browser save tests, create an owned fixture with
`php docs_factory/tests/template_settings_persistence_test.php --browser-fixture`,
then load `template_settings_persistence_browser_test.js` in a disposable author
page and run `runTemplateSettingsPersistenceTests(folder)` using the returned
folder name. The test exercises the real Properties dialogs and evaluator.
Remove only that fixture using `--cleanup-browser folder`.

The same test script supports `--normal-fixture association-id folder` and
`--cleanup-normal association-id folder` in an existing normal workspace.
Run `runTemplateSettingsNormalModeTests(folder)` in a disposable normal page to
verify matching runtime values, hidden editing controls, and server rejection of
settings changes. Always clean up both owned fixtures.

### Later model choices

A later, deliberate alternative is an
independent replacement-cost model: estimated costs drive funding requirements
rather than being derived from a chosen budget. That changes the lesson and
requires revisiting the budget, statement, and reserve narratives together.
