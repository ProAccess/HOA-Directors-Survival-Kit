# Template settings and shared form editor implementation plan

## Goal and scope

Replace handbook-specific financial controls with template-defined settings,
then reuse the definition editor for the existing profile forms. Preserve the
handbook's current allocation-based teaching model and existing saved values.
Design reusable components without attempting a cross-industry conversion now.

This plan describes the staged architecture. Implementation status is recorded
at the end. A first visual template-definition editor and a lossless,
inspection-only profile adapter are implemented; live profile saving remains disabled.

## Architectural boundaries

- `pages/profiler_form.php` remains the main entry point; included generation,
  editor, and publishing scripts share JavaScript globals.
- New form UI belongs in a namespaced module, using the existing dialog lifecycle.
  Do not introduce duplicate global helpers or error-analysis functions.
- Definitions describe fields, layout, defaults, calculations, and checks.
  They contain no executable JavaScript/PHP or arbitrary rendering HTML.
- Profile facts remain in profiles. Publication choices remain in publication
  YAML. Derived results are evaluated, not persisted as competing inputs.
- Shared components serve both forms; adapters preserve their different formats,
  storage, permissions, and behavior.
- Symfony-first evaluation remains authoritative. JavaScript fallback must not
  create a second independently maintained calculation model.

## Phase 1 — Inventory, baseline, and definition contract

Trace existing financial overrides end to end: property dialog, YAML persistence,
generation inputs, cache fingerprints, packaging, and installed document use.
Inventory the profile definition's field types, dynamic options, appearance
settings, help/proof expressions, validation, and dependencies.

The profile definition's `setup` section is partially implemented, not unused.
Current consumers include association identity and shared appearance defaults
(section colors/borders, label width, and alignment). Preserve these active
behaviors and unfinished shared-form metadata through the future adapter.

Capture baseline financial results for representative profiles, including missing
optional values and absent amenities. Do not overwrite user outputs.

Define a small, versioned JSON contract supporting:

- Stable definition, field, group, and table-row identifiers.
- Numeric, text, checkbox, and selection fields; groups and fixed-row tables.
- Labels, units, help, defaults, limits, and conditional visibility.
- Read-only calculated fields with explicit dependencies.
- Reconciliation checks with author-friendly messages.
- Explicit mappings to existing template variable names.

Initially use a fixed component inventory with editable cells, not arbitrary
row addition. Repeatable rows can follow once stable row references are designed.

**Exit:** agreed example definition, baseline fixtures, documented precedence and
validation rules. Unknown schema versions fail explicitly.

## Phase 2 — Definition loader and shared calculation service

Add validated, template-local definition loading through existing authenticated,
workspace-aware file/path infrastructure. Declare the definition in publication
metadata rather than hard-coding the handbook folder name.

Resolve values in this order: definition defaults, migrated legacy values, explicit
saved settings. Profile facts are read-only inputs, not silently overridden.
Distinguish blank, zero, false, missing, and invalid values.

Evaluate dependencies in order. Detect cycles, unknown references, name collisions,
division by zero, and nonfinite results. Restrict formula capabilities to pure,
approved functions: no includes, assignments, file access, or AI/network calls.
Reuse the existing evaluator's parsing/error facilities rather than regex-based
formula analysis or a separate language.

**Exit:** deterministic results matching baseline; identical evaluation contract
available to dialog preview, Test & Debug, and publishing.

## Phase 3 — Handbook settings dialog

Show **Template-Special Settings** in author mode. Provide
**Configure Financial Examples…**, a summary, and **Restore Defaults**.
No generic enable checkbox; legacy disabled overrides resolve to existing defaults.

Provide budget/utility assumptions, a compact reserve-component table, and
financial-statement assumptions. Calculated cells are read-only with a
"How calculated" explanation. Show input origins and the current test profile.

Edits remain a draft until confirmed. Cancel changes nothing; failed validation
keeps the draft available for correction. Restore Defaults also requires Save.
If settings are nested in Publication Properties, the outer Cancel must cancel
their changes too.

Preserve the current reserve-transfer formula and financial meaning. Explain
that replacement costs are allocation-derived and "% Funded" is age-based.
Do not silently make reserve funding follow a different override formula.

**Exit:** accessible keyboard-operable dialog, correct zero handling, scoped reset,
predictable Save/Cancel, and no UI on unrelated templates.

## Phase 4 — Persistence, migration, and generation integration

Store settings under a versioned publication-YAML namespace. Migrate
`special_author_overrides` without discarding the original data. Preserve inactive
legacy values for recovery, but do not activate them accidentally.

Preserve per-publication isolation, even when variants share one definition.
Missing settings use defaults; invalid settings stop processing with specifics.
Validate on the server and use conflict detection plus atomic writes.

Wire one resolved settings/calculation path into editor testing, author Publish,
normal document creation, and publishing saved documents. Consolidate duplicate
transfer formulas only after equivalence tests; preserve public template variables.
Avoid evaluating profile-dependent defaults too early or freezing them into saved
publication values.

Include definitions and values in package validation, export/install, catalog
delivery, preparation-cache fingerprints, and cache invalidation. Do not reuse
prepared output after settings, formulas, definitions, or profile inputs change.

**Exit:** legacy and migrated outputs agree; round-trip packaging works; edits
persist across reloads; author and normal modes agree; stale output is rejected.

## Phase 5 — Visual definition editor

Reuse shared field/table/property controls to edit definitions. Start with section
and field creation, ordering, labels, types, defaults, limits, and help.
Add formula/reference selection, validation checks, and preview with sample data.
JSON inspection/import/export is an advanced view of the same draft.

Separate permission to edit values from permission to change definitions.
Show validation and changes before applying; support revision recovery.
Renaming/deleting identifiers requires impact checking and explicit confirmation.
Do not promise complete dependency discovery for dynamically constructed references.

**Exit:** author can create a second small template definition without application
code changes, and invalid definitions cannot replace a working one.

## Phase 6 — Profile-definition adapter

Adapt `docs_factory/formfields.json` without rewriting its format or changing the
profile renderer initially. Preserve unsupported/unknown properties losslessly,
including appearance, option sources, help/proof expressions, and validation.
Mark unsupported features read-only rather than dropping them.

Profile-definition writes require administrator privileges. Protect identity,
authentication, storage, and other system-required fields. Provide draft preview,
impact warnings, backups, and reload guidance. Preserve values in older profiles
when fields are removed from the visible form.

**Exit:** no-op load/save is structurally equivalent; representative profile fields
render and behave unchanged; older profiles still load; writes are authorized and
recoverable.

## Verification gates

- Baseline comparison: default and migrated settings, multiple profiles, empty and
  zero inputs, with/without applicable amenities.
- Financial checks: component funding equals transfer; applicable transfer shares
  total 100%; useful/remaining lives are valid; assets = liabilities + equity.
  Define rounding tolerances; handle zero-transfer cases explicitly.
- Failure checks: malformed JSON, unsupported versions, cycles, unknown fields,
  invalid formulas, conflicting edits, missing definition/package assets.
- Lifecycle checks: nested cancellation, restore defaults, reload, profile switch,
  independent windows, and author/normal workspace isolation.
- Integration checks: Test & Debug, generation, cache invalidation, package
  installation, and representative actual HTML/PDF outputs.
- Profile-adapter checks: unknown-property preservation and no-op round trips.

## Decisions and non-goals

Recommended defaults: author-facing template settings; administrator-only shared
profile-definition changes; no generic enable checkbox; fixed reserve rows first;
definition selection explicit per publication; values isolated per publication.

Defer alternative reserve financial models, arbitrary layout designers, user-supplied
scripts, unrestricted formula functions, wholesale profile-format migration, and
cross-industry terminology/authentication/storage changes.

After handbook and profile reuse are demonstrated, test one small non-HOA
definition/template pair before generalizing the platform further.

## First implementation milestone

Deliver Phases 1–3 as a reviewable vertical slice using a handbook definition,
server-calculated draft preview, and compact assumptions dialog. Keep current
generation unchanged until Phase 4 connects and verifies the new data path.
Clearly label draft-only behavior; do not imply preview edits affect publishing
before persistence and generation integration are complete.

## Initial draft-preview slice (historical)

The first slice used a preview-only `template-settings.preview.json` definition.
Publication Properties discovers it within the authenticated author's template
folder and offers a draft dialog. Server evaluation uses the existing Symfony
handler with lexer-validated pure functions and dependency ordering. No settings,
YAML, profile definitions, or generated documents are written.

This slice deliberately leaves the legacy Special Author Overrides controls
operational and does not import their values. It includes budget/utility weights,
statement assumptions, and the 21-component reserve table. A separate native
modal dialog preserves the enclosing shared Publication Properties dialog and
avoids temporary global callbacks. This is a scoped exception to using the shared
dialog creator: it provides a nested preview without replacing the parent.

That slice intentionally deferred persistence, migration, package handling,
and generation integration to Phase 4.

The legacy Special Author Overrides controls were subsequently removed from
Publication Properties. The Handbook uses its definition-driven settings form;
unrelated publications no longer display or create financial overrides. Existing
legacy data remains untouched and active values remain available to migration.

The preview layout is now definition-driven through an optional ordered
`sections` list. Sections reference fields or a fixed-row table; validation
requires every field/table to appear exactly once. The handbook pairs utility
weights with shares and balance-sheet assumptions with their results. Controls
are consistently aligned, formula explanations are consolidated per section,
and narrow screens stack fields while containing table scrolling. Layout changes
do not change calculation results.

## Saved-settings and generation slice

The handbook now uses `template-settings.json`. Each publication saves
`template_settings` with version, definition filename/identifier, and editable
values in its own YAML. Definition discovery supplies defaults until the first
save; the saved declaration makes the per-publication selection explicit.
There is not yet a visual definition-file picker.

The user selected author-only editing. A child Apply updates only the parent
draft; parent Save commits it. Cancel in either dialog retains its intended scope.
Restore Defaults does not write until Apply and Save. Active legacy overrides
are imported without changing the original legacy block, disabled overrides stay
inactive, and explicit zeros survive migration and round trips.

`TemplateSettings` owns loading, migration, server validation, revision checks,
and atomic YAML commits. `TemplateSettingsPreview` is the pure shared calculator.
Runtime metadata loading resolves values into the `pub_setting_` namespace;
handbook bindings preserve existing public variables without duplicating the
financial calculations in JavaScript. The former two reserve-transfer formulas
now consume one resolved result. Editor testing stops explicitly when settings
cannot be loaded instead of continuing with stale or default financial inputs.

Generation, editor testing, author Publish, normal document creation, and metadata
preparation share the resolver. Normal-mode value changes are rejected by the
settings save path. Packages carry validated definitions; manifest validation
also checks them before catalog installation. Preparation fingerprints include
definition contents, saved settings, and profile inputs.

Verification covers all 21 component baselines, active/inactive legacy values,
zero, profile changes, YAML round trips, variant isolation, stale-write rejection,
definition changes, package ZIP inclusion, and cache invalidation. Disposable
browser tests exercise real nested Apply/Cancel and parent Save/Cancel, reopen,
the actual expression evaluator, matching normal-mode values, and rejected normal
edits. This slice does not run R/Pandoc to regenerate the complete handbook.

## Visual definition editor and profile-inspection slice

An isolated server-side help-expression batch evaluator is available as
`FormHelpExpressionEvaluator`. It accepts already-extracted expressions and an
explicit scalar value snapshot (plus declared boolean checkbox option maps), uses the Symfony template handler independently
for each expression, and permits only a limited set of pure functions. The
settings calculator shares its lexical safety guard. Top-level template-field
help is interpolated after settings calculation and refreshed on preview; invalid
help is reported with the field identifier. Profile-validation migration remains
follow-up work. Profile help now uses
the same isolated Symfony evaluator through a read-only authenticated endpoint.

The shared field vocabulary uses `default_value` and `hlpMsg`, matching the
profile definition. Template-special `hlpMsg` supports the isolated evaluator's
pure functions and declared settings/profile input values. Table-column help is
not yet displayed. The profile field layout remains unchanged; help evaluation
now runs through Symfony.
Template calculations, numeric bounds, checks, sections and tables remain
template-specific extensions. Profile `errCheck`, dynamic options and other
control types are not yet supported in the settings form; do not silently treat
them as equivalent. The help editor control is shared; the rest of the two
editor workflows and their renderers are not yet unified.

### Expression-engine comparison before profile-help migration

The Symfony handler is the reference for the comparison, not a guarantee that
every existing Symfony behavior is desirable. Do not silently change its
semantics or assume the JavaScript fallback is equivalent.

Current call sites:

- Profile tooltips, variable descriptions and printable profile reports use
  `HOAProfileHelp` and the authenticated `profile_help.php` endpoint, which calls
  `FormHelpExpressionEvaluator`. There is no JavaScript evaluation fallback.
- Profile `errCheck` validation, section proof text, and some cover and package
  dialogs still use `evalExpressionsSync`.
- `evalExpressionsSync` calls `evaluateWithJavaScript` directly. Its remaining
  non-help callers leave failed expressions in the text while logging a warning.
- Document expressions and publication metadata use `evaluateExpression` and
  the Symfony processor first. Network failures and gateway unavailability may
  fall back to `evaluateWithJavaScript`; Symfony expression errors, application
  errors, malformed responses, cancellations and workspace transitions do not.
  Editor expression testing also calls this path.
- Settings form help uses `FormHelpExpressionEvaluator` directly with a scalar
  settings snapshot. It does not use either JavaScript evaluator.

Run the characterization and comparison suite from the repository root:

```bash
node docs_factory/tests/expression_engine_comparison_test.js
```

Set `PHP_BIN` when the MAMP PHP path is unavailable. The test exercises the
production JavaScript functions and PHP handler, including real profile help
expressions with blank, populated and edge-case values. It asserts selected
Symfony outcomes and reports differences; a passing test does **not** mean the
engines agree. It does not cover every function, operator, context or profile.

The comparison now asserts matching results for the current profile help
expressions across blank, populated and selected edge-case profiles, as well
as selected `valueExists`, `lengthOf` and `hasText` cases. JavaScript uses
Symfony's current `"0"` existence behavior, UTF-8 byte length, and ASCII-only
case matching in those helpers. It also retains explicit null variables. These
are compatibility choices, not a claim that byte length or treating `"0"` as
empty is ideal for all uses.

The comparison also asserts PHP-style truthiness for the `ifThen` and
`ifThenElse` functions and half-away-from-zero rounding for selected finite
numeric inputs, including negative values and decimal ties. Other expression
operators and unusual rounding inputs have not been comprehensively aligned.

Declared numeric profile fields are normalized for evaluation; text and unknown
fields retain their original strings, including leading zeroes in postal codes
and association identifiers. Settings calculations and help use their declared
field types, which take precedence over profile types. Runtime `let()` values
keep their assigned types even when their names match profile fields. The
processor transports values as JSON objects to preserve numbers, booleans,
nulls and nested checkbox maps; older form-encoded requests remain supported.
Numeric strings outside JavaScript's safe integer magnitude, or which convert
to non-finite numbers, produce an evaluation error rather than being silently
clamped. This check covers the evaluation snapshot, including numeric fields
not referenced by a particular expression.
The disposable-page `docs_factory/tests/numeric_expression_transport_browser_test.js`
exercises the actual endpoint, sequential assignments, batch requests, legacy
form requests and malformed JSON.

Profile checkbox snapshots use a boolean for a single-option `checkbox` and a
boolean option map for multi-option `checkbox` and `checkbox_h` fields. The
option state, not the potentially stale field value, is authoritative. Both
engines support `objJoined` with an option map or a legacy quoted field name;
only options whose value is boolean true are included. Empty selections retain
the existing placeholder. Nonempty maps remain truthy even when all options are
false, so a multi-option map should not be used directly as an "any selected"
condition. The isolated help evaluator accepts maps only when explicitly
declared as checkbox types, rejects nested or non-boolean values, and does not
permit object access in expressions. The existing profile section proof now
passes the field directly instead of accessing global `fields` internals.
The comparison and checkbox snapshot tests exercise both engines and profile
switching; `docs_factory/tests/checkbox_expression_browser_test.js` checks the
real profile proof and Symfony endpoint in a disposable page.

Open differences include arithmetic on *untyped* numeric strings: PHP may
coerce them for addition while JavaScript concatenates them. Use declared
numeric fields or numeric runtime values for arithmetic. Other differences
include logical syntax and default validation messages.
The printable report captures profile values and definitions before awaiting
help, without storing results on profile fields; repeated reports reflect the
latest values. Tooltip, variable-description and printable-report
help show `[Help unavailable]` when an expression fails or returns null;
author mode also displays the failed expression. Surrounding text and other
expressions remain visible, and the warning includes the technical error.
Validation, section proofs and cover-dialog text retain their previous
synchronous error behavior. Variable-list descriptions and report help are
escaped as text.

`js/profile-help.js` owns a bounded, window-local cache keyed by the explicit
value/type snapshot, help messages and operating mode. Requests are debounced
for 120 ms, deduplicated and split into batches of at most 200 expressions, with
a 15-second timeout per batch. Vue observes completion state and watches profile
values, checkbox options and help definitions. Selected test-profile changes
explicitly refresh the variable panel; their help uses the selected snapshot,
not live form values. Superseded responses cannot replace the current cache or
refresh the UI. Plain help is immediate; expressions show `[Loading help...]`
until evaluation completes. Service, malformed-response and expression failures
are logged and shown as unavailable, never evaluated by JavaScript. A changed
snapshot or page reload retries failed help.

Reports open their window synchronously to retain popup permission, then await
help for one captured snapshot before rendering and printing. Closing the window
during loading cancels presentation. The expression parser and checkbox snapshot
helper remain in `profiler_form.php`; no duplicate global evaluator or error
analysis was added.

The separate test-profile selector description evaluator now binds the existing
`hasText` helper rather than the obsolete JavaScript `contains` reference.
Its corporation-description conditional and `hasText` binding are covered by
`docs_factory/tests/profile_selector_expression_test.js`; this evaluator remains
JavaScript-based.

The current profile-help inventory has 75 help messages on 76 fields: 13
expression occurrences in 12 fields, with seven distinct expressions. They use
`ifThen`, `valueExists`, `lengthOf`, `hasText`, string addition and a length
comparison; none uses the remaining incompatible logical syntax or untyped
numeric addition. The comparison suite checks these expressions against both
the general Symfony handler and the isolated help evaluator with declared field
types and checkbox snapshots. Blank, populated, zero/edge, null, Unicode,
quoted-name and short-name scenarios pass. The isolated evaluator test also
renders all current help messages and checks that plain help remains unchanged.
This is regression coverage of the current definition, not a claim of parity
for arbitrary future expressions.

The three live help surfaces are now migrated together. Regression commands:

```bash
node docs_factory/tests/profile_help_cache_test.js
node docs_factory/tests/profile_help_errors_test.js
node docs_factory/tests/profile_report_help_test.js
```

Run `runProfileHelpBrowserTests()` from
`docs_factory/tests/profile_help_browser_test.js` in disposable normal and author
pages to verify the real endpoint, reactive tooltips, unavailable messages,
selected-profile descriptions and captured report help. These checks restore
in-memory values and do not save profiles. Profile `errCheck` migration remains
a separate validation-safety task.

Section validation uses named row/input references and skips rows without
rendered inputs. This covers the governing-document upload row hidden in author
mode; visible fields retain their checks, and successful sections retain their
proof dialog. Run `node docs_factory/tests/profile_section_validation_test.js`
for hidden-row, invalid-entry and silent-validation regressions.

### Profile validation compatibility inventory

The current profile definition has 41 nonempty `errCheck` expressions. Field
validation calls the synchronous JavaScript evaluator and treats an empty result
as valid; an unresolved or null expression remains nonempty and therefore
blocks validation. Section validation aggregates those field results. Profile
validation has not been migrated to Symfony.

Run the characterization suite with the installed PHP executable, for example:

```bash
PHP_BIN=/Applications/MAMP/bin/php/php8.4.27/bin/php node docs_factory/tests/profile_validation_comparison_test.js
```

The test compares every current expression with an independently constructed
Symfony handler over blank, populated, null, zero, Unicode, conditional and
boundary snapshots. It also exercises selected cross-field dependencies, unknown
variables and malformed/null expressions. The comparison evaluates the actual
expressions directly and through the isolated validation service, not the live
form UI, and cannot prove equivalence for all values or profile interactions.

`ProfileValidationEvaluator` accepts field-keyed complete `errCheck` strings,
an explicit value snapshot, and field types. It returns one field-keyed result
with `status` (`valid`, `invalid`, or `error`) and `message`. An empty check is
valid; missing values, malformed or unsafe expressions, evaluation failures,
and non-text results are errors. Invalid snapshots and invalid field identifiers
raise exceptions instead of returning a success-shaped response. Messages are
unescaped text; the UI renders them safely. Evaluation uses the pure
guard, explicit allowed functions, and independent handler instances. The
service is used by the live form through the POST endpoint
`docs_factory/utilities/profile_validation.php` accepts only a values snapshot,
uses server-side profile definitions for checks and types, and returns all
field results for signed-in and unsigned-in users. It rejects unknown fields,
malformed requests, and oversized payloads; it does not save the profile.

`js/profile-validation.js` provides the form's request coordinator. It tracks
snapshots and profile/mode
context, validates complete response shapes, rejects evaluation errors, applies
timeouts, and discards stale responses. Its `idle`, `pending`, `ready`, and
`error` states are covered by `node docs_factory/tests/profile_validation_client_test.js`.
Field and section checks use its results, while section proof text retains its
existing evaluator. Field messages are inserted as text and refreshed even when
the field remains invalid. Pending and failed checks block document creation;
the profile shows a retry action on failure. Profile edits, mode changes and
profile switches invalidate earlier results. Creation and agreement recheck the
current snapshot, including before copying a template. Visible-section behavior
for hidden rows remains unchanged. Integration tests exercise status, retries,
stale snapshots, profile switches and creation gates.

Profile help separately requires a signed-in session; profile validation itself
supports both signed-in and unsigned-in users.

Findings and migration blockers:

- The isolated pure-expression guard provides an explicit opt-in for `&&` and
  `||`, used by current profile checks. Its default remains unchanged for help
  and settings. The comparison tests every current check with this opt-in and
  the isolated service's explicit validation-function list.
- `requireFieldLength` counts Unicode code points in both evaluators, including
  surrounding whitespace as before. This intentionally changes live JavaScript
  validation for supplementary characters: one emoji no longer satisfies a
  two-character minimum. Code points are not necessarily visible characters:
  a decomposed accent or a multi-code-point emoji can count as more than one.
  The separate `lengthOf` helper retains its existing byte-count semantics.
- `requireFieldMin` and `requireFieldRange` reject blank, nonnumeric, boolean,
  and non-finite values in both engines. Numeric zero and the text `"0"` are
  valid when allowed by the bounds; the current profile minimums are positive.
  The change intentionally makes numeric zero valid in zero-minimum custom
  checks, where JavaScript formerly rejected it, and prevents Symfony from
  accepting blank or nonnumeric values as zero. Decimal and scientific
  notation are supported; hexadecimal notation is not. Declared numeric fields
  retain the existing typed snapshot normalization for formatted numbers.
- The author confirmed corrections to cross-field references: homes per
  building is required for condominium, cooperative and mixed-use associations;
  monthly dues must be at least $10 and annual budget at least $100. A
  professional manager's name must contain at least five Unicode code points
  after surrounding whitespace is removed; management
  contact fields remain conditional on the management type. A professional manager's phone must contain at least
  seven digits, ignoring punctuation and spaces. `digitCount` is implemented in
  both Symfony and the JavaScript fallback. Once the profile has been verified,
  changes to profile values or checkbox selections recheck all sections, so
  cross-field conditions cannot leave generation availability stale. Generation
  also rechecks a completed profile before opening publication properties.
- Unknown identifiers, malformed expressions, null results, transport errors
  and stale asynchronous responses are treated as validation failures rather
  than valid entries.

In author-mode Publication Properties, use **Edit form definition…** beside
the settings Configure button. A template without settings offers
**Create template settings form…** instead. This creates a draft, not a file.
Authors can edit definitions only in their own template workspace; ownership and
author-mode permission are checked on the server for every request.

The visual editor supports:

- Definition title/description and new definition identifiers.
- Section creation, titles/descriptions, ordering, and field placement.
- Field creation (number, text, boolean), labels, help, defaults, numeric limits,
  calculations, and ordering. The reference picker inserts identifiers at the
  most recently focused expression cursor.
- Existing table labels, column calculations, row labels, editable assumptions,
  and profile-applicability expressions.
- Check messages/expressions and adding validation checks.
- Sample profile inputs, server calculation results, and **Open form preview**,
  which uses the real settings form renderer with the unsaved definition.
- Advanced JSON draft inspection, explicit refresh/import, and JSON download.
  Complex structural edits, such as adding tables or removing draft sections,
  currently use this advanced view.

The renderer and server calculator are shared with the value editor. Preview
values never apply to Publication Properties. Allowed functions remain the pure
settings-calculator functions; there is no expression execution in the profile
inspector.

**Save definition** is a separate, immediate write, not part of Publication
Properties Save/Cancel. The confirmation explains that it affects all
publications using the definition. After saving, cancel and reopen Publication
Properties to load the new definition and revisions. The old Properties draft
cannot save stale settings. No publication YAML values are rewritten by a
definition save.

Before writing, the server validates defaults, sample inputs, stable identifiers,
and existing values in same-folder publication YAML files using that definition.
It rejects cycles, missing references, incompatible values, disallowed functions,
and stale revisions. Existing field/input/table/row/column identifiers cannot be
removed or renamed; existing field, profile-input, and table-column types cannot change. This conservative policy
protects template references without claiming complete dependency discovery.
Full profile coverage still requires the author's representative test profiles.

Writes use the same folder lock as settings saves and an atomic replacement.
The prior definition is retained byte-for-byte as `definition-filename.previous`.
**Load previous saved definition into draft** does not restore automatically:
review, validate, and explicitly save it. A recovery draft must still retain any
identifiers introduced after that backup; destructive identifier migration is
not implemented.

Administrators can open **Forms Editor** from the account menu and select
**Inspect profile definition**, independently of Author mode. The page and
profile API both verify administrator permission against the database. The
Publication Properties definition editor is limited to the current template
and does not offer a profile-inspection entry point.
The server refreshes administrator permission from the database. The adapter
retains the complete original structure, including active/unfinished `setup`
properties, appearance, options, expressions, and unknown features. Its section
view exposes all 76 currently typed profile fields. Side labels, input
labels/placeholders, help, alignment and supported field widths can be edited
outside the read-only Setup section. Widths support the existing size classes and
non-negative lengths in px, em, rem, ch or %. Width controls appear only for
field types whose live renderer uses width. Existing unsupported values are
preserved unless explicitly replaced. A blank alignment removes the explicit
override; the current renderer does not consistently apply its calculated section
alignment default.
Section hue is optional and accepts whole numbers from 0 to 360; a blank value
removes the currently edited hue and uses its fallback. New settings use the
section-level hue. For compatibility with older definitions, the renderer still
uses an existing non-null hue in `section_appearance` before the section hue
and global default. The single hue control edits that legacy value when present;
clearing it falls back to the section hue. New nested hue overrides cannot be
created, and non-numeric legacy hues remain read-only. The appearance object and
all other appearance settings are preserved.
The **Section appearance (read-only)** disclosure shows the selected section's
complete stored `section_appearance` value, including unfamiliar properties, or
states when it is absent. It does not calculate effective inherited settings;
the hue control can change a pre-existing legacy hue in the object.
The disabled-control preview does not render section appearance.
Defaults, validation rules and other unsupported properties are read-only.
Outside Setup, existing checkbox fields offer standard or horizontal layout;
the change is reviewed as a type change and does not change options or saved
profiles. Other field types, including unrecognized types, are displayed
read-only. Broader type changes require a migration design: checkbox
profiles store selections in options, while other fields use values, and smart
selects, file uploads, input formatting, defaults and validation have
type-specific behavior. Existing profiles and dependencies must be assessed
before enabling any conversion; neither inspection nor preview migrates values.
Profile and template definition controls provide contextual help through
keyboard-focusable help buttons; hover, focus, or activate the button to see
the explanation. The checkbox layout help explains single and multiple choices.
Synthetic conversion tests exercise the production profile loader, expression
and validation snapshots, JSON serialization, and validation evaluator.
Text-to-textarea retains a stored single-line value; textarea-to-text loads a
multiline value into the model, but the browser's single-line input strips line
breaks from its displayed value and an input event writes that stripped value
back to the model. A saved profile containing line breaks therefore needs an
explicit compatibility policy. Both checkbox layouts reload matching option
selections. Both checkbox layouts now produce a Boolean expression value for
one option and an options map for multiple options. Previously, a single
`checkbox_h` produced a map; custom definitions and expressions relying on that
behavior must be updated. The current profile's only horizontal checkbox has
multiple options and retains its map. Multiple-option maps matched in the tested
cases; that alone does not establish that every dependent expression is compatible.
The profile renderer also treats both layouts alike for the required-field
asterisk, so changing layout does not introduce or remove that marker.
These tests serialize synthetic field objects rather than writing real profiles
or exercising the profile save endpoint. Only checkbox layout changes are allowed;
other type changes remain blocked.
**Validate and review changes** checks locally and then sends the draft to the
administrator-only, CSRF-protected `profile_validate` action. The server reads
the current definition, rejects stale revisions, checks edits independently,
and returns original and draft values for supported text and field appearance properties.
It rejects changes to all other properties and preserves JSON objects and arrays.
The review action does not write any files.
Review also checks changed help text for complete expressions, permitted
functions, known profile references and Symfony syntax. It does not evaluate
expressions against profile values or validate dynamic options or live-form
behavior; representative profiles remain necessary.
The simplified disabled-control preview is deliberately not the live Vue profile
renderer: it does not evaluate expressions, dynamic options, or file controls.
The complete draft JSON is available for inspection.
Profile definition initialization is shared through `js/profile-form-initializer.js`
and accepts an explicit definition, field map, section list and smart-select builder.
The live initializer mutates the definition and maps passed to it. Its isolated
entry point clones a JSON draft, creates a separate field map and section list,
and uses only the restricted smart-select builder. A future preview must use
that entry point, report initialization errors, and own its resulting state.
The Forms Editor loads these helpers but does not yet mount a live-renderer
preview. Expression/help services, validation and uploads still require separate
preview policies. Smart-select option
building is shared in `js/profile-smart-select.js`: the live form retains its
legacy JavaScript label evaluation, while the isolated entry point permits only
literal text, numeric literals, and indexed column references and rejects
unsupported or ambiguous label syntax. Current definition labels produce the
same results in both paths. A future preview must use the isolated entry point
and report unsupported custom labels; it must not use legacy evaluation on a
draft. These extractions alone do not provide an isolated or faithful
live-renderer preview.
The tooltip, section, row and input components are now registered from
`js/profile-form-components.js`, which is also loaded by the Forms Editor.
The live page registers them at its original initialization point. Loading the
module does not register components or mount a preview. The components still
require explicit isolated root services and policies before they can safely be
used in a preview.
Row border defaults now come from the component's Vue root rather than the
global definition, allowing separate roots to retain separate appearances.
Row appearance interpolation also delegates to the root. The live root retains
its legacy evaluator with the row as its context. The shared
`HOAProfileAppearance.substituteIsolated` policy supports the current
`section_hue` substitution with an integer hue from 0 through 360 and rejects
unsupported or malformed expressions. A preview must use the isolated policy
and report errors; it must not pass draft appearance strings to the live
evaluator. The preview foundation validates hue, label styles, field widths and
appearance values before initializing a draft. Interpolated appearance uses a
restricted resource-free CSS vocabulary; unsupported CSS is rejected rather
than rendered. Future changes that permit editing appearance in an already
initialized preview must revalidate before applying the changed values.
The live interpolation loop uses an invocation-local index so nested rendering
cannot overwrite another row's progress.
Other component dependencies are not yet isolated.
Smart-select processing uses the component root's field map for parent lookup,
autofill and dependent-option refresh; concurrent selections keep their own
column state. Dependent-option refresh calls the component root's builder; the
live root delegates to the existing legacy builder. Dependent-refresh errors are
reported through the root; the live root retains its console warning. A future
preview must supply the isolated builder and a reporting policy that surfaces
its errors. Autofill error-marker cleanup is scoped to the component root, and
missing markers do not prevent subsequent autofills.
Smart-select dropdowns locate their own input through a component reference and
use a root-supplied portal container. The live form keeps its body-level portal;
the isolated foundation requires the component to belong to its own open
dialog and uses that dialog as the container. Components remove their portal
and cancel pending blur processing when destroyed; refocusing cancels a pending
blur as well. A future preview must mount inside the open dialog and preserve
viewport-based portal positioning.
Row-level validation markers are scoped to their row component, not the document.
Section status markers are likewise scoped to their section component. Field
and section marker IDs and their lookups use a root-supplied policy; the live
root keeps existing IDs, while a preview must provide unique IDs.
`HOAProfilePreviewIdentifiers.create()` supplies a fresh secure UUID namespace
for control names and IDs, section wrapper and collapse IDs, and field/section
markers. It rejects missing names and unavailable secure UUID generation. The
Forms Editor loads this policy but does not yet attach it to a preview root.
`HOAProfilePreviewFoundation.create()` combines independent draft data and
identifiers with the isolated appearance, disable-rule and smart-select
policies. It rejects smart-select updates to fields outside its own draft and
propagates unsupported expressions. It is not a complete Vue root: validation,
help, proof, upload, button, field-edit and error-reporting services must still
be supplied before mounting.
Section validation keeps error counts and status-transition flags local to each
invocation, rather than writing shared JavaScript globals.
Section collapse targets use root-supplied IDs, retaining the existing live
collapse IDs while allowing a preview to supply distinct ones. The section card
no longer declares the same ID as its collapse panel. Other section and wrapper
IDs still need isolation review. The field-row wrapper no longer repeats an
unused literal ID; prompts for text-like, textarea and smart-select controls
target their root-specific control IDs.
Disable-rule target lookups and evaluation are routed through the form root.
The live root retains JavaScript evaluation with the field component as its
context; a preview must provide its own safe evaluator and surface failures.
`HOAProfileDisableRules.evaluateIsolated` recognizes the three exact conditions
in the current definition without evaluating JavaScript; it rejects other
conditions and invalid values. A preview must use an isolated policy, surface
its errors, and must not execute draft conditions through the live evaluator.
Control names also come from the form root, including disable-rule lookups; the
live root retains existing names. A preview must supply names unique to its root
so radio groups do not interfere. Text, textarea and smart-select IDs also come
from the root; text and smart-select floating labels target those IDs. The live
root preserves existing text and smart-select IDs, while textareas now have
field-specific IDs. A preview must provide unique IDs for its root. Checkbox and
radio option labels contain their own controls, so label activation does not
depend on document-wide IDs. Other component IDs still need isolation review.
Field help also delegates to the form root; the live root retains the existing
shared help service and global profile sources. `HOAProfileHelp.create()`
can create independent caches with explicitly supplied evaluation, snapshot,
fetch and update dependencies. The live singleton retains its existing API and
refresh behavior. Independent instances have an idempotent `dispose()` that
cancels queued work and active requests, rejects pending consumers and prevents
late updates. `HOAProfilePreviewHelp.create()` binds an independent cache to
one preview's draft fields and definitions, with explicit fetch and update
callbacks and author-friendly errors. Its root-compatible help reader never
accepts a source from the caller. A future preview root must refresh this
service as needed and dispose it on teardown; it is not mounted yet.
`HOAProfileExpressionValues.fieldValue()` is shared by the live expression
wrapper and the Forms Editor, so preview snapshots can use the same checkbox
and field-value conversion without depending on live profile state.
`HOATemplateBalancedExpressions.find()` exposes the existing balanced-expression
parser to both pages; the live global wrapper and expression analysis remain in
the profile page. Preview help uses both shared helpers without live profile state.
Field edits delegate education-organization metadata handling to the form root.
The live capture service and `HOAProfilePreviewFieldEdits` share the field-only
unlink rule; the preview policy binds it to its own draft and does not capture
URL parameters or access browser storage. Preview roots must supply the
appropriate draft-only organization metadata where needed; this policy does
not initialize those fields and is not mounted yet.
Button actions also delegate to the form root; the live root retains legacy
JavaScript evaluation with the field component as its context.
File selection and drops delegate to the form root; the live root owns the
upload and processing workflow. The shared input component no longer contains
that workflow. `HOAProfilePreviewActions` blocks button execution and file
uploads for fields belonging to the preview, reporting the restriction through
an explicit notification or the field's upload status. It never evaluates draft
actions or invokes upload services. A future preview must supply a visible
notification callback; the policy is not mounted yet.
Field and section components request validation, check snapshot freshness and
trigger post-validation rechecks through the form root. The live root delegates
to the existing live validation service. A preview requires a separate validation
policy. `ProfilePreviewValidationRequest` evaluates an explicit field-keyed
projection of draft types and checks with the same restricted evaluator, without
reading or writing saved definitions. The Forms Editor endpoint exposes this
through the read-only `profile_preview_validation` action, protected by its
administrator, active-account and CSRF checks and request-size limit. The live
validation endpoint remains unchanged. `HOAProfilePreviewValidation` projects
the preview fields' checks, types and values, uses the shared request coordinator
for response validation and stale-result handling, and provides disposal. A future
preview root must supply visible status/error callbacks and dispose it on teardown;
the service is not mounted yet. `HOAProfilePreviewRecheck` silently reapplies
current validation results only to the preview's own rendered sections, reporting
completeness and errors through callbacks without touching live document controls.
The future root must supply those callbacks and dispose the adapter on teardown.
Successful section proof
display also delegates through the root; the
live root still uses the shared expression evaluator and dialog. A preview must
supply its own proof behavior. The current help evaluator rejects all ten
`conditionalPlural` calls in the Assets proof; it must not be used as a
success-shaped proof substitute. `profile_preview_proof_compatibility_test.php`
inventories current proof expressions and characterizes that incompatibility.
The Symfony implementation resolves its first argument as a field name and
converts field values to integers; the JavaScript fallback also accepts direct
numbers and field wrappers and retains decimal values. A string format of `2`
selects spelled-out numbers in Symfony but numeric output in the fallback.
The proof compatibility and plural fallback tests record these differences;
preview support must not assume the two implementations are interchangeable.
`ProfilePreviewProofEvaluator` evaluates batches against an explicit isolated
snapshot using the restricted help functions plus `conditionalPlural`. For
that function it accepts only a literal name of a scalar draft field; missing
or dynamic field references are errors rather than silently blank output.
It uses Symfony semantics and unsupported expressions fail explicitly.
`ProfilePreviewProofRenderer` reuses the help text expression parser and
escapes every evaluated value. In literal proof text it preserves only
attribute-free `em` and `br` tags, escaping all other markup; HTML entities
are treated as literal text. It rejects malformed or unsupported expressions
and proofs with more than 200 expressions. The read-only
`profile_preview_proof` Forms Editor action accepts explicit draft proof text,
types and values, with matching field keys, under the existing administrator,
active-account, CSRF and request-size checks. `HOAProfilePreviewProof` binds
that endpoint to isolated fields and sections, rejects stale results, reports
errors through a required callback, and supports cancellation and disposal.
The future root must check `isResultCurrent` immediately before displaying a
result, provide visible error handling, and dispose the service. It does not
mount the preview. The future display must use this safe output rather than
reconstructing HTML from raw proof text or values.
`HOAProfilePreviewServices` composes the isolated foundation, help, validation,
recheck, proof, action and field-edit policies with explicit callbacks and a
single disposal method. `HOAProfilePreviewRoot.mount` can mount the shared
components in an open dialog using those services, refreshing help when draft
values change and disposing services with the Vue root. Callers must provide
visible status, error and proof presentation, manage draft-only education
metadata, and revalidate changed appearance. The Forms Editor does not yet
invoke this mount or replace its simplified preview.
The disposable-browser root test exercises two simultaneous roots, field and
section validation, draft-only proof output, dialog-owned dropdown portals,
isolated teardown and the unchanged saved-definition revision.
`HOAProfilePreviewPanel` supplies an accessible status, visible errors and
section proof presentation to an isolated root. It hides displayed proof when
sample values change and owns the root's teardown. The panel is not yet
connected to the Forms Editor preview button.
Disable-rule debug logging delegates through each root, so preview components
do not depend on the live page's `Logger` global.
Uploads and other component behavior still use
live or document-wide services and are not safe for a separate preview.

After reviewing the current draft, an administrator can confirm **Save profile
definition**. The server independently checks permission, CSRF, revision,
allowed edits and changed help expressions under the shared write lock. It
backs up the exact prior bytes before atomic replacement. Other open profile pages
must reload to use the new definition. No-op saves are rejected.

**Load backup into draft** lists profile-definition backups. It copies only
eligible text for matching existing fields of the same type onto the current
definition, leaving Setup, new fields, options and other newer properties intact.
Field alignment and width are retained from the current definition, not restored
from the backup. Section hue and appearance hue are also retained.
Recovery matches field types exactly, so text from a backup with a different
checkbox layout is skipped rather than restored.
It does not write or restore the complete file; the result must be reviewed and
explicitly saved. Some backup fields may not be eligible and are not restored.
The simplified preview is not a substitute for testing representative profiles.

The jurisdiction splicer and profile editor use
`ProfileDefinitionStore` to serialize cooperating writers, retain the exact
previous bytes in a uniquely named backup, and replace the definition atomically.
The standalone splicer calls the same implementation. It preserves existing
country help and JSON object/array distinctions. The lock is advisory: manual
edits and other nonparticipating writers are not protected from races.
Validation-rule editing and live-renderer fidelity remain later work.

Verification:

```bash
php docs_factory/tests/form_definition_editor_test.php
php docs_factory/tests/profile_definition_draft_test.php
php docs_factory/tests/profile_definition_editor_test.php
php docs_factory/tests/profile_definition_store_test.php
node docs_factory/tests/profile_definition_adapter_test.js
```

In a disposable, signed-in author page, load
`docs_factory/tests/form_definition_editor_browser_test.js` and run
`runFormDefinitionEditorTests(folder)` using only a fixture created by
`template_settings_persistence_test.php --browser-fixture`. This saves only the
owned fixture and tests field/section creation, validation failures, rendered
preview, profile draft isolation, backup recovery, stale writes, CSRF, and path
rejection. Clean up with the fixture's guarded `--cleanup-browser` command.
