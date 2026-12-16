<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/config.php';

use HOAKit\TemplateExpressionHandler;

function lengthCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$handler = new TemplateExpressionHandler();
$property = new ReflectionProperty(TemplateExpressionHandler::class, 'expressionLanguage');
$language = $property->getValue($handler);
lengthCheck($language->compile('requireFieldLength(value, 2)', ['value']) ===
    '\\HOAKit\\TemplateExpressionHandler::requireFieldLength($value, 2, "This field is required.")',
    'Compiled default-message validation must call the shared implementation.');
lengthCheck($language->compile('requireFieldLength(value, 2, "short")', ['value']) ===
    '\\HOAKit\\TemplateExpressionHandler::requireFieldLength($value, 2, "short")',
    'Compiled custom-message validation must call the shared implementation.');
try {
    TemplateExpressionHandler::requireFieldLength("\xFF", 1, 'short');
    throw new RuntimeException('Invalid UTF-8 was accepted.');
} catch (InvalidArgumentException $expected) {
    lengthCheck(str_contains($expected->getMessage(), 'valid UTF-8'), 'Missing invalid text error.');
}
echo "PASS compiled length validation and invalid UTF-8 rejection\n";
