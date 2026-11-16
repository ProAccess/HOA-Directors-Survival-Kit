<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\FormHelpExpressionEvaluator;
use HOAKit\ProfilePreviewProofEvaluator;
use HOAKit\TemplateExpressionHandler;

function proofCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$definition = json_decode(file_get_contents(dirname(__DIR__) . '/formfields.json'), true, 512, JSON_THROW_ON_ERROR);
$values = [];
$types = [];
foreach ($definition as $section) {
    foreach ($section as $name => $field) {
        if (!is_array($field) || !isset($field['type'])) continue;
        $types[$name] = $field['type'];
        if (in_array($field['type'], ['checkbox', 'checkbox_h'], true)) {
            $options = array_fill_keys(array_keys($field['options'] ?? []), false);
            $values[$name] = count($options) === 1 ? false : $options;
        } else {
            $values[$name] = $field['default_value'] ?? '';
        }
    }
}
$values['clubhouses'] = '2';
$values['clubhouse_ref'] = 'clubhouse';
$values['pools'] = '1';
$values['assn_name'] = 'Sample Association';
$values['formal_name'] = 'Sample Association Inc.';
$values['restricted_commons'] = ['Patios' => true, 'Decks' => false];

$engine = new FormHelpExpressionEvaluator();
$proofEngine = new ProfilePreviewProofEvaluator();
$unsupported = [];
$count = 0;
foreach ($definition as $sectionName => $section) {
    if (!isset($section['section_proof'])) continue;
    proofCheck(is_string($section['section_proof']), "$sectionName proof must be text.");
    preg_match_all('/\{([^{}]+)\}/', $section['section_proof'], $matches);
    $results = $engine->evaluate($matches[1], $values, $types);
    $proofResults = $proofEngine->evaluate($matches[1], $values, $types);
    proofCheck(count($results) === count($matches[1]), "$sectionName result count differs.");
    proofCheck(count($proofResults) === count($matches[1]), "$sectionName proof result count differs.");
    foreach ($results as $index => $result) {
        $count++;
        proofCheck($proofResults[$index]['success'],
            "$sectionName proof evaluation failed: " . $matches[1][$index] . ' ' . ($proofResults[$index]['error'] ?? ''));
        if (!$result['success']) {
            $unsupported[] = [$sectionName, $matches[1][$index], strip_tags($result['error'])];
        }
    }
}
proofCheck($count > 20, 'The full current proof expression inventory must be included.');
proofCheck(count($unsupported) === 10, 'Review proof compatibility: the current unsupported-expression count changed.');
foreach ($unsupported as [$sectionName, $expression, $error]) {
    proofCheck($sectionName === 'ar_Assets_fields' && str_starts_with($expression, 'conditionalPlural(') &&
        str_contains($error, 'Function not permitted'), 'Unexpected help-evaluator proof failure: ' . $expression);
}

$handler = new TemplateExpressionHandler();
$handler->setVariableTypes($types);
$plural = $handler->evaluate("conditionalPlural('clubhouses', 2, clubhouse_ref, ', ')", $values);
proofCheck($plural['success'] && $plural['result'] === 'two clubhouses, ',
    'Proof evaluation needs populated named-field conditionalPlural behavior.');
$handler = new TemplateExpressionHandler();
$handler->setVariableTypes($types);
$singular = $handler->evaluate("conditionalPlural('pools', 2, 'swimming pool', ', ')", $values);
proofCheck($singular['success'] && $singular['result'] === 'one swimming pool, ',
    'Proof evaluation needs singular conditionalPlural behavior.');

$pluralValues = [
    'count' => '2',
    'blank' => '',
    'zero' => '0',
    'one' => '1',
    'invalid' => 'not a number',
    'decimal' => '2.7',
    'negative' => '-1',
    'five' => '5',
];
$pluralCases = [
    ["conditionalPlural('count', 2, 'home', ', ')", 'two homes, '],
    ["conditionalPlural('blank', 2, 'home', ', ')", ''],
    ["conditionalPlural('zero', 2, 'home', ', ')", ''],
    ["conditionalPlural('one', 2, 'home', ', ')", 'one home, '],
    ["conditionalPlural('invalid', 2, 'home', ', ')", ''],
    ["conditionalPlural('decimal', 1, 'home', ', ')", '2 homes, '],
    ["conditionalPlural('negative', 1, 'home', ', ')", '-1 home, '],
    ["conditionalPlural('unknown', 1, 'home', ', ')", ''],
    ["conditionalPlural(2, 1, 'home', ', ')", '2 homes, '],
    ["conditionalPlural('2', 1, 'home', ', ')", '2 homes, '],
    ["conditionalPlural(count, 1, 'home', ', ')", '2 homes, '],
    ["conditionalPlural('five', 0, 'home', ', ')", 'homes'],
    ["conditionalPlural('five', '2', 'home', ', ')", 'five homes, '],
];
foreach ($pluralCases as [$expression, $expected]) {
    $handler = new TemplateExpressionHandler();
    $result = $handler->evaluate($expression, $pluralValues);
    proofCheck($result['success'] && $result['result'] === $expected,
        "Unexpected Symfony conditionalPlural result for $expression: " . json_encode($result));
}
$previewCases = [
    "conditionalPlural('count', 2, 'home', ', ')",
    "conditionalPlural('blank', 2, 'home', ', ')",
    "conditionalPlural('invalid', 2, 'home', ', ')",
    "conditionalPlural('decimal', 1, 'home', ', ')",
    "conditionalPlural('negative', 1, 'home', ', ')",
    "ifThen(true, conditionalPlural('five', 2, 'home', ', '), '')",
    "conditionalPlural('unknown', 1, 'home', ', ')",
    "conditionalPlural(2, 1, 'home', ', ')",
    "conditionalPlural(count, 1, 'home', ', ')",
    "conditionalPlural('co' + 'unt', 1, 'home', ', ')",
    'let("count", 99)',
    'count.value',
    'count',
    'missing',
    '3 + 2',
];
$preview = $proofEngine->evaluate($previewCases, $pluralValues);
foreach (['two homes, ', '', '', '2 homes, ', '-1 home, ', 'five homes, '] as $index => $expected) {
    proofCheck($preview[$index]['success'] && $preview[$index]['result'] === $expected,
        "Unexpected preview proof result at $index.");
}
foreach (range(6, 11) as $index) {
    proofCheck(!$preview[$index]['success'] && $preview[$index]['error'] !== '',
        "Unsupported proof expression at $index must fail explicitly.");
}
proofCheck($preview[12]['success'] && $preview[12]['result'] === '2', 'Proof expression changed the snapshot.');
proofCheck(!$preview[13]['success'] && str_contains($preview[13]['error'], 'missing'),
    'Unknown proof variable must fail explicitly.');
proofCheck($preview[14]['success'] && $preview[14]['result'] === 5, 'Proof math changed.');
$mapResult = $proofEngine->evaluate(["conditionalPlural('selections', 1, 'home', ', ')"],
    ['selections' => ['a' => true]], ['selections' => 'checkbox']);
proofCheck(!$mapResult[0]['success'] && str_contains($mapResult[0]['error'], 'scalar'),
    'Checkbox maps must not be used as plural counts.');
proofCheck($proofEngine->evaluate(["conditionalPlural('count', 1, 'home', ', ')"],
    ['count' => '1'])[0]['result'] === '1 home, ', 'Proof snapshots must be isolated between batches.');
foreach ([['not_a_list' => 'count'], array_fill(0, 201, 'count'), [42]] as $badBatch) {
    try {
        $proofEngine->evaluate($badBatch, $pluralValues);
        throw new RuntimeException('Invalid proof batch was accepted.');
    } catch (InvalidArgumentException $expected) {
        proofCheck($expected->getMessage() !== '', 'Invalid proof batch must produce an error.');
    }
}
try {
    $proofEngine->evaluate(['count'], ['count' => ['value' => 2]]);
    throw new RuntimeException('Invalid proof snapshot was accepted.');
} catch (InvalidArgumentException $expected) {
    proofCheck($expected->getMessage() !== '', 'Invalid proof snapshot must produce an error.');
}
proofCheck(str_contains($definition['ar_GovDocs_fields']['section_proof'], '<em>') &&
    str_contains($definition['ar_GovDocs_fields']['section_proof'], '<br>'),
    'Proof display must account for existing markup and untrusted interpolated values.');

echo "PASS $count proof expressions and restricted preview evaluation; Symfony conditionalPlural edge cases characterized\n";
