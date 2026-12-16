<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\TemplateSettingsPreview;

$definition = json_decode(file_get_contents(dirname(__DIR__) . '/authorfiles/1/templates/Directors_Handbook/template-settings.json'), true, 32, JSON_THROW_ON_ERROR);
$engine = new TemplateSettingsPreview();
$profile = [
    'budget_annual' => '220000', 'num_homes' => '150', 'dues_monthly' => '680',
    'pools' => '1', 'hot_tubs' => '1', 'tennis_courts' => '2',
    'streets' => '1', 'driveways' => '4', 'clubhouses' => '1',
    'assn_type' => 'Condominium', 'elevators' => '1', 'laundry_rooms' => '1'
];
function expect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function fails(callable $run, string $message): void
{
    try { $run(); } catch (Throwable $error) {
        expect(str_contains(strtolower($error->getMessage()), strtolower($message)), $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure: ' . $message);
}
$result = $engine->evaluate($definition, $profile, []);
$split = $engine->evaluate($definition, $profile, ['operating_pct' => 68, 'reserves_pct' => 32]);
expect($split['values']['operating_share_pct'] === 68.0, 'Percentage input was reinterpreted.');
fails(fn() => $engine->evaluate($definition, $profile, ['operating_pct' => 68, 'reserves_pct' => 33]), 'must total 100');
$invalidPair = $definition;
$invalidPair['percentage_pairs'] = [['operating_pct', 'operating_pct']];
fails(fn() => $engine->validateDefinition($invalidPair), 'percentage pair');
$legacySplit = (new \HOAKit\TemplateSettings())->values($definition, [
    'special_author_overrides' => ['enabled' => true, 'budget' => ['operating_pct' => 60, 'reserves_pct' => 20]]
]);
expect($legacySplit['operating_pct'] === 75.0 && $legacySplit['reserves_pct'] === 25.0, 'Legacy split changed.');
$withoutLayout = $definition;
unset($withoutLayout['sections']);
expect($engine->evaluate($withoutLayout, $profile, [])['values'] === $result['values'], 'Layout changed financial results.');
$values = $result['values'];
expect($values['total_weight'] === 128.0, 'Component weights changed.');
expect(abs($values['annual_transfer'] - 64900) < 0.00001, 'Reserve contribution changed.');
expect(abs($values['roofs_annual'] - 7098.4375) < 0.00001, 'Roof annual funding changed.');
expect(abs($values['roofs_cost'] - 177460.9375) < 0.00001, 'Roof replacement cost changed.');
expect(abs($values['total_annual'] - $values['annual_transfer']) < 0.00001, 'Funding does not reconcile.');
expect(abs($values['total_pct'] - 100) < 0.00001, 'Allocation percentages do not reconcile.');
expect(abs($values['total_assets'] - $values['total_liabilities'] - $values['total_equity']) < 0.00001, 'Balance sheet does not balance.');
expect($result['origins']['budget_annual'] === 'Profile', 'Missing input origin.');
$zero = $engine->evaluate($definition, ['budget_annual' => 0, 'num_homes' => 0, 'dues_monthly' => 0], []);
expect($zero['values']['total_annual'] === 0.0, 'Zero budget must not create funding.');
expect(abs($zero['values']['total_pct'] - 100) < 0.00001, 'Weight shares remain defined for a zero budget.');
$legacyVariables = array_replace(array_map(static fn(array $input) => $input['default_value'], $definition['inputs']), $profile);
$legacyVariables['budget_base_example'] = 220000;
foreach ($values as $id => $value) $legacyVariables['pub_setting_' . $id] = $value;
$legacy = new \HOAKit\TemplateExpressionHandler();
$legacySource = file_get_contents(dirname(__DIR__) . '/authorfiles/1/templates/Directors_Handbook/reserve_example_values.md');
foreach (explode("\n", $legacySource) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    $evaluated = $legacy->evaluate(substr($line, 1, -1), $legacyVariables);
    expect($evaluated['success'], 'Legacy reserve baseline failed: ' . $line);
}
$legacyValues = $legacy->getAllVariablesWithValues();
$names = [
    'pipes' => 'underground_pipes', 'tennis_surface' => 'tennis_resurfacing',
    'tennis_replace' => 'tennis_replacement', 'club_roof' => 'clubhouse_roof',
    'club_siding' => 'clubhouse_windows_siding', 'club_refurbish' => 'clubhouse_refurbishment',
    'fences' => 'fences_gates'
];
$baseline = [
    'roofs' => [14, 25, 18], 'siding' => [10, 30, 20], 'balconies' => [6, 25, 16],
    'asphalt' => [10, 20, 12], 'sidewalks' => [8, 35, 25], 'pipes' => [8, 40, 30],
    'pool_pump' => [4, 15, 10], 'pool_filter' => [3, 12, 8], 'pool_furniture' => [2, 12, 7],
    'pool_replaster' => [6, 15, 12], 'tennis_surface' => [4, 10, 6], 'tennis_replace' => [3, 30, 20],
    'club_roof' => [5, 30, 20], 'club_siding' => [4, 25, 15], 'club_refurbish' => [6, 20, 15],
    'fences' => [7, 25, 18], 'elevators' => [6, 30, 20], 'laundry' => [4, 15, 10],
    'lighting' => [6, 20, 12], 'irrigation' => [8, 25, 15], 'signage' => [4, 20, 12],
];
foreach ($definition['tables'][0]['rows'] as $row) {
    $id = $row['id'];
    $legacyId = $names[$id] ?? $id;
    [$weight, $life, $remaining] = $baseline[$id];
    expect(abs($values[$id . '_annual'] - 64900 * $weight / 128) < 0.00001, "Annual baseline changed: $id.");
    expect(abs($values[$id . '_cost'] - 64900 * $weight / 128 * $life) < 0.00001, "Cost baseline changed: $id.");
    expect(abs($values[$id . '_age_pct'] - ($life - $remaining) / $life * 100) < 0.00001, "Age baseline changed: $id.");
    foreach (['annual' => 'annual', 'cost' => 'replacement_cost', 'pct' => 'pct', 'age_pct' => 'percent_funded'] as $column => $legacyColumn) {
        expect(abs($values[$id . '_' . $column] - $legacyValues["reserve_{$legacyId}_{$legacyColumn}_example"]) < 0.00001,
            "Legacy financial model changed: $id/$column.");
    }
}
$changed = $engine->evaluate($definition, $profile, ['roofs_allocation' => 0]);
expect($changed['values']['roofs_cost'] === 0.0, 'Explicit zero was discarded.');
expect($changed['origins']['roofs_allocation'] === 'Draft', 'Missing draft origin.');
$without = $engine->evaluate($definition, ['budget_annual' => 220000, 'assn_type' => 'Homeowners Association'], []);
expect($without['values']['roofs_cost'] === 0.0, 'Absent buildings should not get funding.');
expect(abs($without['values']['total_pct'] - 100) < 0.00001, 'Absent amenities break reconciliation.');
fails(fn() => $engine->evaluate($definition, $profile, ['roofs_remaining' => 30]), 'remaining life');
fails(fn() => $engine->evaluate($definition, $profile, ['roofs_life' => '']), 'finite number');
fails(fn() => $engine->evaluate($definition, $profile, ['roofs_life' => null]), 'finite number');
fails(fn() => $engine->evaluate($definition, ['budget_annual' => null], []), 'finite number');
fails(fn() => $engine->evaluate($definition, $profile, ['roofs_life' => -1]), 'permitted range');
fails(fn() => $engine->evaluate($definition, $profile, ['annual_transfer' => 1]), 'calculated draft');
fails(fn() => $engine->evaluate($definition, $profile, ['not_a_field' => 1]), 'Unknown');
$bad = $definition;
$bad['sections'][0]['fields'][] = 'missing_field';
fails(fn() => $engine->validateDefinition($bad), 'Unknown layout field');
$bad = $definition;
$bad['sections'][0]['fields'][] = 'budget_base';
fails(fn() => $engine->validateDefinition($bad), 'Duplicate layout field');
$bad = $definition;
array_pop($bad['sections'][0]['fields']);
fails(fn() => $engine->validateDefinition($bad), 'every field and table');
$bad = $definition;
$bad['sections'][7]['table'] = 'missing_table';
fails(fn() => $engine->validateDefinition($bad), 'Unknown layout table');
$bad = $definition;
$bad['sections'][] = ['id' => 'more_components', 'label' => 'More components', 'table' => 'components'];
fails(fn() => $engine->validateDefinition($bad), 'Duplicate layout table');
$bad = $definition;
$bad['sections'][1]['id'] = 'budget';
fails(fn() => $engine->validateDefinition($bad), 'Duplicate layout section');
$bad = $definition;
$bad['sections'][0]['table'] = 'components';
fails(fn() => $engine->validateDefinition($bad), 'either fields or a table');
$bad = $definition;
$bad['sections'] = 'not_a_list';
fails(fn() => $engine->validateDefinition($bad), 'layout sections');
$bad = $definition;
$bad['version'] = 999;
fails(fn() => $engine->evaluate($bad, $profile, []), 'version');
$bad = $definition;
$bad['fields'][1]['hlpMsg'] = 'Use the author-selected percentage.';
expect($engine->evaluate($bad, $profile, [])['definition']['fields'][1]['hlpMsg'] === 'Use the author-selected percentage.',
    'Plain help text must survive evaluation.');
$bad['fields'][1]['hlpMsg'] = 'For {num_homes} homes: {operating_pct}%.';
expect($engine->evaluate($bad, $profile, [], true)['help']['operating_pct'] === 'For 150 homes: 67%.',
    'Help must use the profile and resolved setting snapshot.');
expect($engine->evaluate($bad, $profile, ['operating_pct' => 68, 'reserves_pct' => 32], true)['help']['operating_pct'] === 'For 150 homes: 68%.',
    'Help must use recalculated draft values.');
$bad['fields'][1]['hlpMsg'] = 'Unknown {not_a_setting}';
fails(fn() => $engine->evaluate($bad, $profile, [], true), 'operating_pct help');
expect(!isset($engine->evaluate($bad, $profile, [])['help']), 'Document calculation must not evaluate form help.');
$bad['fields'][1]['hlpMsg'] = 'Incomplete {num_homes';
fails(fn() => $engine->evaluate($bad, $profile, [], true), 'incomplete expression');
$bad['fields'][1]['hlpMsg'] = 42;
fails(fn() => $engine->evaluate($bad, $profile, []), 'help must be text');
$bad = $definition;
$bad['fields'][1]['help'] = 'Legacy help';
fails(fn() => $engine->evaluate($bad, $profile, []), 'obsolete default/help');
$bad = $definition;
$bad['fields'][1]['default'] = 10;
fails(fn() => $engine->evaluate($bad, $profile, []), 'obsolete default/help');
$bad = $definition;
$bad['inputs']['num_homes']['default'] = 5;
fails(fn() => $engine->validateDefinition($bad), 'obsolete default/help');
$bad = $definition;
$bad['tables'][0]['columns'][0]['help'] = 'Legacy table help';
fails(fn() => $engine->validateDefinition($bad), 'obsolete default/help');
$bad = $definition;
$bad['tables'][0]['columns'][0]['hlpMsg'] = 'Value: {ROW_cost}';
fails(fn() => $engine->validateDefinition($bad), 'only supported on top-level fields');
$bad = $definition;
$bad['fields'][1]['errCheck'] = '{requireFieldMin(operating_pct, 0)}';
fails(fn() => $engine->validateDefinition($bad), 'errCheck validation is not yet supported');
$bad = $definition;
$bad['fields'][0]['expression'] = 'include("secret")';
fails(fn() => $engine->evaluate($bad, $profile, []), 'not permitted');
$bad['fields'][0]['expression'] = 'unknown_field + 1';
fails(fn() => $engine->evaluate($bad, $profile, []), 'unknown field');
$bad['fields'][0]['expression'] = 'monthly_transfer';
fails(fn() => $engine->evaluate($bad, $profile, []), 'Circular');
$bad['fields'][0]['expression'] = '1 / 0';
fails(fn() => $engine->evaluate($bad, $profile, []), 'budget_base');
$bad['fields'][0]['expression'] = 'budget_annual.value';
fails(fn() => $engine->evaluate($bad, $profile, []), 'not permitted');
$bad['fields'][0]['expression'] = 'budget_annual matches "(a+)+"';
fails(fn() => $engine->evaluate($bad, $profile, []), 'not permitted');
$bad = $definition;
$bad['tables'][0]['rows'][0]['id'] = 'siding';
fails(fn() => $engine->evaluate($bad, $profile, []), 'Duplicate');
echo "PASS template draft baseline, absent amenities, zero values, origins, reconciliation, layout coverage and definition/calculation errors\n";
