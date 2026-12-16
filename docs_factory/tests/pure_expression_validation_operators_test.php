<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\PureExpressionValidator;
use HOAKit\TemplateExpressionHandler;
use Symfony\Component\ExpressionLanguage\SyntaxError;

function operatorCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$expression = 'ifThen(first && (second || third), "&& ||", "no")';
$functions = ['ifThen'];
foreach (['help', 'settings'] as $context) {
    try {
        PureExpressionValidator::dependencies($expression, $functions, $context);
        throw new RuntimeException("$context unexpectedly accepted symbolic operators.");
    } catch (InvalidArgumentException $expected) {
        operatorCheck(str_contains($expected->getMessage(), 'Operator not permitted'), 'Wrong guard error.');
    }
}
$dependencies = PureExpressionValidator::dependencies($expression, $functions, 'validation', true);
operatorCheck($dependencies === ['first', 'second', 'third'], 'Wrong dependencies or quoted operator interpretation.');
foreach ([
    [['first' => true, 'second' => false, 'third' => true], '&& ||'],
    [['first' => false, 'second' => true, 'third' => true], 'no'],
    [['first' => true, 'second' => false, 'third' => false], 'no'],
] as [$values, $expected]) {
    $result = (new TemplateExpressionHandler())->evaluate($expression, $values);
    operatorCheck($result['success'] && $result['result'] === $expected, 'Logical operator evaluation failed.');
}
foreach (['include("secret")', 'first.value', 'first[0]', 'first = true',
    'first ~ second', 'first ?? second', 'first ? second : third'] as $unsafe) {
    try {
        PureExpressionValidator::dependencies($unsafe, $functions, 'validation', true);
        throw new RuntimeException("Unsafe expression accepted: $unsafe");
    } catch (InvalidArgumentException | SyntaxError $expected) {
        operatorCheck($expected->getMessage() !== '', 'Missing unsafe expression error.');
    }
}
echo "PASS explicit validation logical operators, dependencies and safety boundaries\n";
