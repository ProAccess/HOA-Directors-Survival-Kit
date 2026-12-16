<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\ProfilePreviewProofRequest;

function requestCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$request = new ProfilePreviewProofRequest();
$types = ['name' => 'text', 'count' => 'number', 'choices' => 'checkbox_h'];
$values = ['name' => '<unsafe>', 'count' => '2', 'choices' => ['Pool' => true, 'Deck' => false]];
$proof = '<em>{name}</em>: {conditionalPlural("count", 2, "home", "")}; {objJoined(choices)}';
$rendered = $request->render($proof, $types, $values);
requestCheck($rendered === '<em>&lt;unsafe&gt;</em>: two homes; Pool', 'Draft proof did not render safely.');
requestCheck($request->render($proof, $types, array_replace($values, ['count' => '1'])) ===
    '<em>&lt;unsafe&gt;</em>: one home; Pool', 'Draft values must be isolated between requests.');
requestCheck($request->render('plain', [], []) === 'plain', 'Plain proof without fields must be accepted.');
foreach ([
    [$proof, ['name' => 3], ['name' => 'x']],
    [$proof, ['bad-name' => 'text'], ['bad-name' => 'x']],
    [$proof, ['name' => ''], ['name' => 'x']],
    [$proof, $types, ['name' => 'x']],
    [$proof, $types, $values + ['extra' => 'x']],
    [$proof, $types, array_replace($values, ['choices' => ['Pool' => 'yes']])],
    ['{missing}', [], []],
    ['{let("name", "changed")}', $types, $values],
] as [$text, $invalidTypes, $invalidValues]) {
    try {
        $request->render($text, $invalidTypes, $invalidValues);
        throw new RuntimeException('Invalid preview proof request was accepted.');
    } catch (InvalidArgumentException $expected) {
        requestCheck($expected->getMessage() !== '', 'Invalid request must explain its failure.');
    }
}
echo "PASS draft proof request validates isolated types and values\n";
