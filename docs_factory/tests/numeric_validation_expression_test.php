<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\TemplateExpressionHandler;

function numericCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$handler = new TemplateExpressionHandler();
$language = (new ReflectionProperty(TemplateExpressionHandler::class, 'expressionLanguage'))->getValue($handler);
foreach ([
    'requireFieldMin(value, 0)' => '\\HOAKit\\TemplateExpressionHandler::requireFieldMin($value, 0)',
    'requireFieldMin(value, 0, "invalid")' => '\\HOAKit\\TemplateExpressionHandler::requireFieldMin($value, 0, "invalid")',
    'requireFieldRange(value, 0, 10)' => '\\HOAKit\\TemplateExpressionHandler::requireFieldRange($value, 0, 10)',
    'requireFieldRange(value, 0, 10, "invalid")' => '\\HOAKit\\TemplateExpressionHandler::requireFieldRange($value, 0, 10, "invalid")',
] as $expression => $expected) {
    numericCheck($language->compile($expression, ['value']) === $expected, "Incorrect compilation: $expression");
}
foreach ([INF, -INF, NAN, null, '', '  ', 'invalid', true, []] as $value) {
    numericCheck(TemplateExpressionHandler::requireFieldMin($value, 0, 'invalid') === 'invalid',
        'Invalid minimum input must fail.');
    numericCheck(TemplateExpressionHandler::requireFieldRange($value, 0, 10, 'invalid') === 'invalid',
        'Invalid range input must fail.');
}
foreach ([0, 0.0, '0', '-0', ' .5 ', '1e1'] as $value) {
    numericCheck(TemplateExpressionHandler::requireFieldMin($value, 0, 'invalid') === '',
        'Allowed number must pass minimum.');
    numericCheck(TemplateExpressionHandler::requireFieldRange($value, 0, 10, 'invalid') === '',
        'Allowed number must pass range.');
}
numericCheck(TemplateExpressionHandler::requireFieldMin(0, 1) === 'This value must be at least 1.',
    'Minimum default error must match JavaScript.');
numericCheck(TemplateExpressionHandler::requireFieldRange(11, 0, 10) === 'This value must be between 0 and 10.',
    'Range default error must match JavaScript.');
echo "PASS compiled numeric checks, finite values, zero and default errors\n";
