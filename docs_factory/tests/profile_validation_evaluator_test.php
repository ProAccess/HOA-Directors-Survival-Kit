<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\ProfileValidationEvaluator;

function validationCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$evaluator = new ProfileValidationEvaluator();
$checks = [
    'optional' => '',
    'phone' => '{ifThen(hasText(mg_type, "self") != true && digitCount(phone) < 7, "Need seven digits.", "")}',
    'name' => '{ifThen(hasText(mg_type, "self") != true && textCharacterCount(name) < 5, "Need a name.", "")}',
    'amount' => '{requireFieldMin(amount, 0, "Enter a number.")}',
    'bad_syntax' => '{1 +}',
    'unknown' => '{missing_field}',
    'null_result' => '{ifThen(true, null, "")}',
    'bool_result' => '{true}',
    'number_result' => '{0}',
    'unsafe' => '{include("secret")}',
    'property' => '{phone.value}',
    'incomplete' => '{phone',
    'extra_text' => '{phone} trailing',
    'not_text' => null,
    'missing_field' => '',
];
$values = array_fill_keys(array_keys($checks), '');
unset($values['missing_field']);
$values['mg_type'] = 'professionally-managed';
$values['phone'] = '(123) 456';
$values['name'] = 'Jane';
$values['amount'] = 0;
$expectedValues = $values;
$results = $evaluator->evaluate($checks, $values);
validationCheck(array_keys($results) === array_keys($checks), 'Every requested field must have a result in order.');
validationCheck($results['optional'] === ['status' => 'valid', 'message' => ''], 'Empty check must be valid.');
validationCheck($results['phone'] === ['status' => 'invalid', 'message' => 'Need seven digits.'], 'Phone condition failed.');
validationCheck($results['name'] === ['status' => 'invalid', 'message' => 'Need a name.'], 'Name condition failed.');
validationCheck($results['amount'] === ['status' => 'valid', 'message' => ''], 'Numeric zero must be valid.');
foreach (['bad_syntax', 'unknown', 'null_result', 'bool_result', 'number_result', 'unsafe',
    'property', 'incomplete', 'extra_text', 'not_text', 'missing_field'] as $name) {
    validationCheck($results[$name]['status'] === 'error' && $results[$name]['message'] !== '',
        "$name must return an explicit evaluation error.");
}
validationCheck(str_contains($results['unknown']['message'], 'missing_field'), 'Unknown reference must be identified.');
validationCheck($values === $expectedValues, 'Validation must not modify the snapshot.');
$values['mg_type'] = 'self-managed';
$self = $evaluator->evaluate(['phone' => $checks['phone'], 'name' => $checks['name']], $values);
validationCheck($self['phone']['status'] === 'valid' && $self['name']['status'] === 'valid',
    'Cross-field self-management condition must bypass contact requirements.');
$values['mg_type'] = 'professionally-managed';
$values['phone'] = '(123) 456-7';
$values['name'] = 'Janet';
$professional = $evaluator->evaluate(['phone' => $checks['phone'], 'name' => $checks['name']], $values);
validationCheck($professional['phone']['status'] === 'valid' && $professional['name']['status'] === 'valid',
    'Professional management boundaries must pass.');
$separate = $evaluator->evaluate(['unknown' => '{missing_field}', 'amount' => '{requireFieldMin(amount, 1, "low")}'], $values);
validationCheck($separate['unknown']['status'] === 'error' && $separate['amount']['status'] === 'invalid',
    'One failed check must not stop another.');
foreach ([
    [['bad-name' => ''], []],
    [['field' => []], []],
    [['field' => ['a' => 'true']], ['field' => 'checkbox']],
    [['field' => INF], []],
] as [$invalidValues, $types]) {
    try {
        $evaluator->evaluate([], $invalidValues, $types);
        throw new RuntimeException('Invalid validation snapshot was accepted.');
    } catch (InvalidArgumentException $expected) {
        validationCheck(str_contains($expected->getMessage(), 'Validation values'), 'Missing snapshot error.');
    }
}
$checkbox = $evaluator->evaluate(['flag' => '{ifThen(flag, "", "unchecked")}'],
    ['flag' => false, 'options' => ['pool' => true, 'club' => false]], ['options' => 'checkbox_h']);
validationCheck($checkbox['flag']['status'] === 'invalid', 'Declared checkbox snapshots must be accepted.');
foreach (['text', 'textarea'] as $type) {
    $result = $evaluator->evaluate(['note' => '{ifThen(hasText(note, "Second"), "", "missing")}'],
        ['note' => "First\nSecond"], ['note' => $type]);
    validationCheck($result['note']['status'] === 'valid', "$type validation should see the stored newline value.");
}
$flagCheck = ['flag' => '{ifThen(flag, "", "unchecked")}'];
$singleCheckbox = $evaluator->evaluate($flagCheck, ['flag' => false], ['flag' => 'checkbox']);
$singleHorizontal = $evaluator->evaluate($flagCheck, ['flag' => false], ['flag' => 'checkbox_h']);
validationCheck($singleCheckbox['flag']['status'] === 'invalid', 'An unchecked single checkbox must be false.');
validationCheck($singleHorizontal['flag'] === $singleCheckbox['flag'],
    'An unchecked single checkbox must validate equally in either layout.');
$profile = json_decode(file_get_contents(dirname(__DIR__) . '/formfields.json'), true, 512, JSON_THROW_ON_ERROR);
$profileChecks = $profileValues = $profileTypes = [];
foreach ($profile as $section) {
    if (!is_array($section)) continue;
    foreach ($section as $name => $field) {
        if (!is_array($field) || !isset($field['type'])) continue;
        $profileChecks[$name] = $field['errCheck'] ?? '';
        $profileTypes[$name] = $field['type'];
        if (in_array($field['type'], ['checkbox', 'checkbox_h'], true)) {
            $options = array_map(static fn() => false, $field['options'] ?? []);
            $profileValues[$name] = count($options) === 1 ? false : $options;
        } else {
            $profileValues[$name] = $field['default_value'] ?? '';
        }
    }
}
$profileResults = $evaluator->evaluate($profileChecks, $profileValues, $profileTypes);
validationCheck(count($profileResults) === count($profileChecks), 'Full profile must return every field.');
foreach ($profileResults as $name => $result) {
    validationCheck($result['status'] !== 'error', "Current profile check failed for $name: {$result['message']}");
}
try {
    $evaluator->evaluate(['bad-name' => ''], []);
    throw new RuntimeException('Invalid check field identifier was accepted.');
} catch (InvalidArgumentException $expected) {
    validationCheck(str_contains($expected->getMessage(), 'field identifiers'), 'Missing check identifier error.');
}
echo "PASS isolated profile validation result shapes, dependencies, errors and snapshot safety\n";
