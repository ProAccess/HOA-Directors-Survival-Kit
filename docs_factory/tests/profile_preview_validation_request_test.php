<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\ProfilePreviewValidationRequest;

function assertPreviewValidation(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$request = new ProfilePreviewValidationRequest();
$fields = [
    'name' => ['type' => 'text', 'errCheck' => '{ifThen(name == "", "Enter a name.", "")}'],
    'enabled' => ['type' => 'checkbox_h'],
    'count' => ['type' => 'number'],
];
$values = ['name' => '', 'enabled' => ['pool' => true, 'clubhouse' => false], 'count' => '3'];
$results = $request->evaluate($fields, $values);
assertPreviewValidation($results['name'] === ['status' => 'invalid', 'message' => 'Enter a name.'],
    'Draft check must determine the result.');
assertPreviewValidation($results['enabled']['status'] === 'valid', 'Draft checkbox type must accept its map.');
$changed = $fields;
$changed['name']['errCheck'] = '{ifThen(count < 5, "Draft minimum is five.", "")}';
$result = $request->evaluate($changed, $values);
assertPreviewValidation($result['name'] === ['status' => 'invalid', 'message' => 'Draft minimum is five.'],
    'Changed cross-field checks must use the draft, not a saved definition.');
assertPreviewValidation($request->evaluate($fields, $values) === $results, 'Drafts must remain independent.');

$bad = $fields;
$bad['name']['errCheck'] = '{unknown(name)}';
assertPreviewValidation($request->evaluate($bad, $values)['name']['status'] === 'error',
    'Unsafe or unknown draft expressions must not pass.');
$bad['name']['errCheck'] = null;
assertPreviewValidation($request->evaluate($bad, $values)['name']['status'] === 'error',
    'Invalid checks must surface an error.');
$missing = $values;
unset($missing['count']);
assertPreviewValidation($request->evaluate($changed, $missing)['name']['status'] === 'error',
    'Missing cross-field values must surface an error.');

foreach ([
    [[], []],
    [['bad-name' => ['type' => 'text']], ['bad-name' => '']],
    [['name' => ['type' => 42]], ['name' => '']],
    [['name' => ['type' => 'text'], 'missing' => ['type' => null]], ['name' => '']],
    [['name' => ['type' => 'text', 'label' => 'Unexpected']], ['name' => '']],
    [['name' => ['errCheck' => '']], ['name' => '']],
    [['name' => 'text'], ['name' => '']],
    [$fields, $values + ['unknown' => 'value']],
    [$fields, ['name' => '', 'enabled' => ['pool' => 'yes'], 'count' => '3']],
] as [$invalidFields, $invalidValues]) {
    try {
        $request->evaluate($invalidFields, $invalidValues);
        throw new RuntimeException('Invalid preview request was accepted.');
    } catch (InvalidArgumentException $expected) {
        assertPreviewValidation($expected->getMessage() !== '', 'Invalid request must explain its failure.');
    }
}
echo "PASS draft validation uses independent checks, types and values without saved definitions\n";
