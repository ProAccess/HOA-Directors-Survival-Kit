# Maintaining the handbook's financial examples

These tables are teaching examples, not actual association accounts or a professional
reserve study. They adapt to the selected profile. No source spreadsheet has been
found in the repository or its tracked spreadsheet history.

## Files and provenance

- [calculated_values.md](../authorfiles/1/templates/Directors_Handbook/calculated_values.md)
  defines budget allocations and income-statement and balance-sheet examples.
- [reserve_example_values.md](../authorfiles/1/templates/Directors_Handbook/reserve_example_values.md)
  defines reserve components, assumptions, and derived amounts.
- [Directors Handbook core.md](../authorfiles/1/templates/Directors_Handbook/Directors%20Handbook%20core.md)
  contains the presentation tables.

Git history records profile-responsive budget changes on April 18, 2026
(`7b59b69e`), the reserve example on April 19 (`b2572e6b`), and financial-statement
repairs on April 24 (`8ab947d0`). The April 19 generated report had nonzero
replacement costs, annual funding, and transfer percentages.

## Inputs and adjustment points

| Assumption | Where to adjust | Current approach |
|---|---|---|
| Example annual budget | Association profile | Annual budget; if absent, homes × monthly dues × 12 |
| Operating/reserve shares | Publication Properties overrides, or calculation defaults | Defaults: 67% operating, 33% reserves |
| Utility mix | Publication Properties overrides, or calculation defaults | Electricity/water/sewer/garbage/gas/telecom weights: 6/10/8/6/3/1 |
| Operating category mix | `pct_corporate`, `pct_utilities`, `pct_fixed_maintenance`, `pct_repairs` formulas | Relative weights: 12/34/15/6 |
| Reserve contribution | `reserve_transfer_annual_example` and matching `stmt_reserve_transfer_annual_example` | Budget × (33% less amenity adjustments) |
| Component applicability | Profile and `reserve_has_*`/`reserve_weight_*` formulas | Inapplicable components receive zero weight |
| Component allocation | `reserve_weight_*` assignments | Relative weights, normalized across applicable components |
| Useful and remaining lives | `reserve_*_estimated_life_example` and `reserve_*_remaining_life_example` | Explicit illustrative years |
| Statement period | `stmt_ytd_months_example` | Six months |
| Example cash, receivables, prepayments, and payables | `bs_*` assignments | Multiples or percentages of example budget/income/expenses |

The reserve contribution currently uses its own 33%-based formula; it does **not**
automatically follow the publication's reserve-share override. Both transfer
formulas must remain synchronized until they are consolidated.

## How the reserve example works

1. Choose the illustrative annual reserve contribution.
2. Add the applicable component weights.
3. Allocate annual funding: contribution × component weight ÷ total weight.
4. Derive replacement cost: component annual funding × useful life.
5. Calculate transfer percentage: component annual funding ÷ contribution × 100.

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
3. Keep the two annual reserve-transfer formulas consistent.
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

## Next structural improvement

Keep the existing allocation-based example during the calculation repair.
The next step is a compact assumptions table, separate from formulas, using
these same component weights and lives. A later, deliberate alternative is an
independent replacement-cost model: estimated costs drive funding requirements
rather than being derived from a chosen budget. That changes the lesson and
requires revisiting the budget, statement, and reserve narratives together.
