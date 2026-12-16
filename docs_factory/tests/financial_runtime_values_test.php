<?php
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\TemplateExpressionHandler;

function checkValue(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

// Model separate HTTP evaluations with type-preserving JSON transport.
$runtime = [];
foreach ([
    'let("roof_weight", 14)',
    'let("siding_weight", 10)',
    'let("total_weight", roof_weight + siding_weight)',
    'let("roof_annual", 64900 * roof_weight / total_weight)',
    'let("total_weight", total_weight + 6)',
    'let("postal_label", "00123")',
    'let("num_homes", "00123")',
    'let("runtime_label", num_homes)',
] as $expression) {
    $handler = new TemplateExpressionHandler();
    $handler->setAvailableVariables($runtime);
    $result = $handler->processTemplate('{' . $expression . '}', array_merge([], $runtime));
    checkValue(!$result['hasErrors'], 'Runtime dependency failed: ' . $expression);
    $runtime = array_merge($runtime, $handler->getAssignedRuntimeVariables());
    $runtime = json_decode(json_encode($runtime, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
}
checkValue((float)$runtime['total_weight'] === 30.0, 'Weights must add, not concatenate.');
checkValue($runtime['postal_label'] === '00123', 'Runtime text must retain leading zeroes.');
checkValue($runtime['runtime_label'] === '00123', 'Runtime text must override a profile numeric type.');
checkValue($handler->evaluate('num_homes', [])['result'] === '00123', 'Runtime text must stay text within one handler.');
$sameHandler = new TemplateExpressionHandler();
checkValue($sameHandler->evaluate('let("num_homes", "00123")', [])['success'], 'Runtime assignment failed.');
checkValue($sameHandler->evaluate('num_homes', [])['result'] === '00123', 'Same-handler runtime assignment must override profile type.');
checkValue(abs((float)$runtime['roof_annual'] - 64900 * 14 / 24) < 0.001, 'Annual allocation mismatch.');

$profile = json_decode(file_get_contents(dirname(__DIR__) . '/authorfiles/1/test_profiles/Profile_940437866123REDWOO.json'), true, 512, JSON_THROW_ON_ERROR);
$variables = [];
foreach ($profile as $key => $field) $variables[$key] = $field['value'] ?? '';
foreach (['pools', 'hot_tubs', 'tennis_courts', 'pickle_ball_courts', 'streets',
    'driveways', 'parking_lots', 'clubhouses', 'elevators', 'laundry_rooms'] as $key) {
    if ($variables[$key] === '') $variables[$key] = 0;
}
$handler = new TemplateExpressionHandler();
$source = file_get_contents(dirname(__DIR__) . '/authorfiles/1/templates/Directors_Handbook/reserve_example_values.md');
$variables['budget_base_example'] = 220000;
$settingsProfile = array_filter($variables, static fn($value) => $value !== '' && $value !== null);
$settingsProfile['budget_annual'] = 220000;
$resolved = (new \HOAKit\TemplateSettings())->resolve(dirname(__DIR__) . '/authorfiles/1/templates/Directors_Handbook', [], $settingsProfile);
foreach ($resolved['values'] as $id => $value) $variables['pub_setting_' . $id] = $value;
foreach (explode("\n", $source) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    $result = $handler->evaluate(substr($line, 1, -1), $variables);
    checkValue($result['success'], 'Reserve calculation failed: ' . $line . ' ' . ($result['error'] ?? ''));
}
$values = $handler->getAllVariablesWithValues();
$weight = 0;
$annual = 0;
$percent = 0;
foreach ($values as $key => $value) {
    if (preg_match('/^reserve_weight_(?!total_example$).+_example$/', $key)) $weight += $value;
    if (preg_match('/^reserve_(?!transfer_annual_example$).+_annual_example$/', $key)) $annual += $value;
    if (preg_match('/^reserve_.+_pct_example$/', $key)) $percent += $value;
}
checkValue(abs($values['reserve_weight_total_example'] - $weight) < 0.001, 'Component weights do not reconcile.');
checkValue(abs($annual - $values['reserve_transfer_annual_example']) < 0.001, 'Annual funding does not reconcile.');
checkValue(abs($percent - 100) < 0.001, 'Transfer allocations must total 100%.');
checkValue($values['reserve_roofs_replacement_cost_example'] > 100000, 'Roof replacement cost vanished.');
checkValue(abs($values['reserve_roofs_replacement_cost_example'] -
    $values['reserve_roofs_annual_example'] * $values['reserve_roofs_estimated_life_example']) < 0.001,
    'Replacement cost formula changed.');

$processor = file_get_contents(dirname(__DIR__) . '/utilities/symfony_expression_processor.php');
checkValue(str_contains($processor, 'processTemplate($symfonyContent, array_merge($variables, $runtimeVariables))'),
    'HTTP processing must retain runtime dependencies.');
checkValue(str_contains($processor, '$handler->getAssignedRuntimeVariables()'),
    'Reassignments must be returned to the client.');
checkValue(str_contains($processor, "'runtimeVariables_json'"),
    'HTTP processing must accept type-preserving runtime variables.');
echo "PASS sequential HTTP-style runtime values, reassignment, complete reserve model and financial reconciliation\n";
