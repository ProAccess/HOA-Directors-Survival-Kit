<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\FormHelpExpressionEvaluator;

function helpCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$engine = new FormHelpExpressionEvaluator();
$snapshot = ['assn_name' => 'Redwood Acres', 'formal_name' => 'Redwood Acres HOA', 'assn_type' => 'homeowners',
    'amount' => 12, 'zero' => 0, 'disabled' => false];
$rendered = $engine->render(['first' => 'Hello {assn_name}: {amount}.', 'plain' => 'No expressions.',
    'quoted' => '{ifThen(true, "a}b", "no")}'], $snapshot);
helpCheck($rendered === ['first' => 'Hello Redwood Acres: 12.', 'plain' => 'No expressions.', 'quoted' => 'a}b'],
    'Help interpolation lost text, expressions or quoted braces.');
helpCheck($engine->render(['many' => str_repeat('{zero}', 201)], $snapshot)['many'] === str_repeat('0', 201),
    'Help interpolation must handle multiple evaluator batches.');
foreach (['Broken {amount', 'Nested {{amount}}', 'Unknown {not_found}'] as $invalidHelp) {
    try {
        $engine->render(['field' => $invalidHelp], $snapshot);
        throw new RuntimeException('Invalid help was accepted.');
    } catch (InvalidArgumentException $expected) {
        helpCheck(str_contains($expected->getMessage(), 'field'), 'Help error must identify its field.');
    }
}
$expressions = [
    'ifThen(valueExists(assn_name), assn_name, "your association")',
    'ifThen(lengthOf(assn_name) > 2, assn_name + " ", "your association")',
    'ifThen(hasText(assn_type, "homeowners"), "garages", "carports")',
    'amount * 2', 'zero', 'disabled', '3 + 2',
    'missing_name', 'let("amount", 99)', 'amount', 'amount +',
];
$results = $engine->evaluate($expressions, $snapshot);
helpCheck(count($results) === count($expressions), 'Batch result count changed.');
foreach (['Redwood Acres', 'Redwood Acres ', 'garages', 24, 0, false, 5] as $index => $expected) {
    helpCheck($results[$index]['success'] && $results[$index]['result'] === $expected, "Wrong result at $index.");
}
helpCheck(!$results[7]['success'] && str_contains($results[7]['error'], 'missing_name'), 'Missing names must fail explicitly.');
helpCheck(!$results[8]['success'] && str_contains($results[8]['error'], 'not permitted'), 'Assignments must be rejected.');
helpCheck($results[9]['success'] && $results[9]['result'] === 12, 'One expression changed another expression.');
helpCheck(!$results[10]['success'] && $results[10]['error'] !== '', 'Invalid expressions must return an error.');
helpCheck($snapshot['amount'] === 12, 'Input snapshot was changed.');
$typedText = $engine->evaluate(['num_homes'], ['num_homes' => '00123'], ['num_homes' => 'text']);
helpCheck($typedText[0]['success'] && $typedText[0]['result'] === '00123',
    'Explicit special-form text types must override profile numeric field types.');
$typedNumber = $engine->evaluate(['example_amount + 1'], ['example_amount' => '1,200'], ['example_amount' => 'number']);
helpCheck($typedNumber[0]['success'] && $typedNumber[0]['result'] === 1201,
    'Explicit special-form numeric types must normalize numeric text.');
$unsafeNumber = $engine->evaluate(['example_amount'], ['example_amount' => '9007199254740992'], ['example_amount' => 'number']);
helpCheck(!$unsafeNumber[0]['success'] && str_contains($unsafeNumber[0]['error'], 'represented safely'),
    'Unsafe numeric strings must produce a visible error.');
$checkboxValues = ['restricted_commons' => ['patios' => true, 'garages' => false, 'decks' => true],
    'incorporated' => false];
$checkboxTypes = ['restricted_commons' => 'checkbox_h', 'incorporated' => 'checkbox'];
$checkboxHelp = $engine->render(['options' => '{objJoined(restricted_commons, " / ")}',
    'single' => '{ifThen(incorporated, "yes", "no")}'], $checkboxValues, $checkboxTypes);
helpCheck($checkboxHelp === ['options' => 'patios / decks', 'single' => 'no'], 'Checkbox help did not use the snapshot.');
foreach ([false, true] as $selected) {
    foreach (['checkbox', 'checkbox_h'] as $type) {
        $single = $engine->render(['single' => '{ifThen(flag, "yes", "no")}'],
            ['flag' => $selected], ['flag' => $type]);
        helpCheck($single['single'] === ($selected ? 'yes' : 'no'), 'Single checkbox help differs by layout.');
    }
}
$checkboxValues['restricted_commons'] = ['patios' => false];
helpCheck($engine->render(['options' => '{objJoined(restricted_commons)}'], $checkboxValues, $checkboxTypes)['options']
    === '[Nothing selected from list of items]', 'Empty checkbox selection changed.');
foreach ([['a' => 'true'], ['a' => ['nested' => true]], array_fill(0, 201, false)] as $invalidMap) {
    try {
        $engine->evaluate(['objJoined(restricted_commons)'], ['restricted_commons' => $invalidMap], $checkboxTypes);
        throw new RuntimeException('Invalid checkbox snapshot was accepted.');
    } catch (InvalidArgumentException $expected) {
        helpCheck(str_contains($expected->getMessage(), 'checkbox maps'), 'Missing invalid checkbox map error.');
    }
}
$blank = $engine->evaluate([$expressions[0]], ['assn_name' => '']);
helpCheck($blank[0]['success'] && $blank[0]['result'] === 'your association', 'Blank profile fallback changed.');
$second = $engine->evaluate(['amount'], ['amount' => 7]);
helpCheck($second[0]['result'] === 7, 'Values leaked between batches.');
$bad = $engine->evaluate(['include("private.md")', 'assn_name.value', 'assn_name[0]',
    'true && false', 'true || false'], $snapshot);
foreach ($bad as $result) helpCheck(!$result['success'], 'Unsafe help expression was accepted.');
foreach ([['not_a_list' => 'amount'], array_fill(0, 201, 'amount'), [123]] as $invalid) {
    try {
        $engine->evaluate($invalid, $snapshot);
        throw new RuntimeException('Invalid batch was accepted.');
    } catch (InvalidArgumentException $expected) {
        helpCheck($expected->getMessage() !== '', 'Missing invalid batch error.');
    }
}
try {
    $engine->evaluate(['amount'], ['amount' => ['value' => 12]]);
    throw new RuntimeException('Nested snapshot was accepted.');
} catch (InvalidArgumentException $expected) {
    helpCheck($expected->getMessage() !== '', 'Missing invalid snapshot error.');
}

$profile = json_decode(file_get_contents(dirname(__DIR__) . '/formfields.json'), true, 512, JSON_THROW_ON_ERROR);
$values = [];
$types = [];
$messages = [];
$profileExpressions = [];
foreach ($profile as $sectionName => $section) {
    if (!is_array($section)) continue;
    foreach ($section as $name => $field) {
        if (!is_array($field) || !isset($field['type'])) continue;
        $types[$name] = $field['type'];
        if (in_array($field['type'], ['checkbox', 'checkbox_h'], true)) {
            $options = $field['options'] ?? [];
            $values[$name] = count($options) === 1
                ? reset($options) : $options;
        } else {
            $values[$name] = $field['default_value'] ?? '';
        }
        if (isset($field['hlpMsg'])) {
            $messages[$sectionName . '.' . $name] = $field['hlpMsg'];
            preg_match_all('/\{([^{}]+)\}/', $field['hlpMsg'], $matches);
            array_push($profileExpressions, ...$matches[1]);
        }
    }
}
$values['assn_name'] = 'Redwood Acres';
$values['formal_name'] = 'Redwood Acres HOA';
$values['assn_type'] = 'homeowners';
helpCheck(count($profileExpressions) >= 12, 'Expected existing profile help expressions.');
$engine->validateMessages($messages, array_keys($types));
$blankValues = array_fill_keys(array_keys($values), '');
foreach ([
    'populated' => $values,
    'blank' => $blankValues,
    'null names' => array_replace($values, ['assn_name' => null, 'formal_name' => null, 'assn_type' => null]),
    'zero names' => array_replace($values, ['assn_name' => '0', 'formal_name' => '0']),
    'Unicode' => array_replace($values, ['assn_name' => 'é😀', 'formal_name' => 'Élan HOA', 'assn_type' => 'HOMEOWNERS']),
    'quoted names' => array_replace($values, ['assn_name' => 'O\'Brien "Acres"', 'formal_name' => 'O\'Brien HOA']),
    'short name' => array_replace($values, ['assn_name' => 'AB', 'assn_type' => 'Condominium']),
] as $scenario => $profileValues) {
    $actual = $engine->evaluate($profileExpressions, $profileValues, $types);
    foreach ($actual as $index => $result) {
        helpCheck($result['success'], "$scenario profile help failed: " . $profileExpressions[$index] . ' - ' . $result['error']);
        helpCheck($result['result'] !== null, "$scenario profile help returned unavailable null.");
    }
    $renderedHelp = $engine->render($messages, $profileValues, $types);
    helpCheck(count($renderedHelp) === count($messages), "$scenario lost a help message.");
    foreach ($messages as $id => $message) {
        if (!str_contains($message, '{')) {
            helpCheck($renderedHelp[$id] === $message, "$scenario changed plain help for $id.");
        }
    }
}
$incorporatedHelp = $profile['ar_Ownership_fields']['incorporated']['hlpMsg'];
helpCheck($engine->render(['incorporated' => $incorporatedHelp], $values, $types)['incorporated'] ===
    'This box should be checked if Redwood Acres is incorporated.', 'Incorporation help must use the association name.');
helpCheck($engine->render(['incorporated' => $incorporatedHelp], $blankValues, $types)['incorporated'] ===
    'This box should be checked if your association is incorporated.', 'Incorporation help must use the blank-name fallback.');
echo "PASS isolated help batch, existing profile expressions, error handling and pure-function restrictions\n";
