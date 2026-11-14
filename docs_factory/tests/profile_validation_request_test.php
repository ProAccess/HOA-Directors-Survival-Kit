<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\ProfileValidationRequest;

function requestCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$definitions = ['details' => [
    'management' => ['type' => 'text'],
    'phone' => ['type' => 'tel', 'errCheck' =>
        '{ifThen(hasText(management, "self") != true && digitCount(phone) < 7, "Need a phone.", "")}'],
    'checkbox' => ['type' => 'checkbox_h'],
]];
$request = new ProfileValidationRequest();
$values = ['management' => 'professional', 'phone' => '123456', 'checkbox' => ['pool' => true]];
$results = $request->evaluate($definitions, $values);
requestCheck($results['phone'] === ['status' => 'invalid', 'message' => 'Need a phone.'], 'Server check must be authoritative.');
requestCheck($results['checkbox']['status'] === 'valid', 'Declared checkbox map must be accepted.');
$values['phone'] = '1234567';
requestCheck($request->evaluate($definitions, $values)['phone']['status'] === 'valid', 'Valid phone must pass.');
unset($values['management']);
requestCheck($request->evaluate($definitions, $values)['phone']['status'] === 'error', 'Missing cross-field value must be an error.');
requestCheck($request->evaluate($definitions, $values)['management']['status'] === 'error', 'Missing field must be an error.');
$badCheck = $definitions;
$badCheck['details']['phone']['errCheck'] = null;
requestCheck($request->evaluate($badCheck, $values)['phone']['status'] === 'error',
    'An explicitly invalid check must not be treated as an absent check.');
$values['unknown'] = 'x';
try {
    $request->evaluate($definitions, $values);
    throw new RuntimeException('Unknown field was accepted.');
} catch (InvalidArgumentException $expected) {
    requestCheck(str_contains($expected->getMessage(), 'unknown field'), 'Unknown-field error missing.');
}
foreach ([[], ['a' => ['field' => ['type' => 'text']], 'b' => ['field' => ['type' => 'text']]]] as $bad) {
    try {
        $request->evaluate($bad, []);
        throw new RuntimeException('Invalid definition was accepted.');
    } catch (UnexpectedValueException $expected) {
        requestCheck($expected->getMessage() !== '', 'Missing definition error.');
    }
}
$profile = json_decode(file_get_contents(dirname(__DIR__) . '/formfields.json'), true, 512, JSON_THROW_ON_ERROR);
$profileValues = [];
foreach ($profile as $section) {
    if (!is_array($section)) continue;
    foreach ($section as $name => $field) {
        if (!is_array($field) || !isset($field['type'])) continue;
        if (in_array($field['type'], ['checkbox', 'checkbox_h'], true)) {
            $options = array_map(static fn() => false, $field['options'] ?? []);
            $profileValues[$name] = $field['type'] === 'checkbox' && count($options) === 1 ? false : $options;
        } else {
            $profileValues[$name] = $field['default_value'] ?? '';
        }
    }
}
$profileResults = $request->evaluate($profile, $profileValues);
requestCheck(count($profileResults) === count($profileValues), 'Full profile must return every field.');
foreach ($profileResults as $name => $result) {
    requestCheck($result['status'] !== 'error', "Profile field $name failed: {$result['message']}");
}
echo "PASS authoritative profile definitions, cross-field errors and complete snapshots\n";
