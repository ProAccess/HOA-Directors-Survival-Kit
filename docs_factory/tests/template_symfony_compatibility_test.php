<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\TemplateExpressionHandler;

function compatibilityCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$variables = [
    'num_homes' => '200', 'dwelling_type' => 'home', 'pools' => '', 'hot_tubs' => '',
    'tennis_courts' => 1, 'pickle_ball_courts' => 2,
    'restricted_commons' => ['patios' => true, 'garages' => false],
    'a' => '14', 'b' => '10',
];
foreach ([
    ['3 + 2', 5],
    ['a + b', 24],
    ['"3" + "2"', '32'],
    ['0.135 + ifThen((pools + hot_tubs) > 0, 0.02, 0) + ifThen((tennis_courts + pickle_ball_courts) > 0, 0.005, 0)', 0.14],
    ['ifThen(true, "Address: ", "") + dwelling_type + " HOA"', 'Address: home HOA'],
    ['ifThen(dwelling_type == "home", "Hello " + dwelling_type + "!", "")', 'Hello home!'],
    ['ifThen(dwelling_type != "home", ifThen(pickle_ball_courts == 1, "One", "Many"), "California")', 'California'],
    ['ifThen(true, 2, 0) + ifThen(false, 5, 3)', 5],
    ['pools * 12', 0],
    ['requireFieldMin(pools, 0, "required")', 'required'],
    ['requireFieldRange(pools, 0, 10, "required")', 'required'],
    ['new Date().getFullYear() + 1', (int)date('Y') + 1],
    ['"3 + 2 = 5; new Date().getFullYear()"', '3 + 2 = 5; new Date().getFullYear()'],
    ['ifThen(num_homes >= 200, "An association with {num_homes} {dwelling_type}s.")', 'An association with 200 homes.'],
    ['ifThen(true, "Math: {3 + 2}; year: {new Date().getFullYear()}")', 'Math: 5; year: ' . date('Y')],
    ['conditionalPlural({pickle_ball_courts}, 2, "court", ", ")', 'two courts, '],
    ['objJoined(fields.restricted_commons.options, ", ")', 'patios'],
    ['objJoined(restricted_commons.options, ", ")', 'patios'],
] as [$expression, $expected]) {
    $result = (new TemplateExpressionHandler())->evaluate($expression, $variables);
    compatibilityCheck($result['success'], $expression . ': ' . ($result['error'] ?? ''));
    compatibilityCheck(is_float($expected) ? abs($result['result'] - $expected) < 1e-12 : $result['result'] === $expected,
        'Incorrect result: ' . $expression . ' => ' . json_encode($result['result']));
}

$handler = new TemplateExpressionHandler();
$rendered = $handler->processTemplate(
    '{ifThen(true, "An association with {num_homes} {dwelling_type}s.")}|{restricted_commons.options}',
    $variables
);
compatibilityCheck(!$rendered['hasErrors'], 'Balanced quoted interpolation must not be truncated.');
compatibilityCheck($rendered['processedContent'] === 'An association with 200 homes.|[object Object]',
    'Legacy checkbox-object output must not introduce evaluable JSON braces.');
foreach (["```{r example}\n{missing_field}\n```\n{3 + 2}", "~~~~\n{missing_field}\n~~~~\n{3 + 2}"] as $source) {
    $result = $handler->processTemplate($source);
    compatibilityCheck(!$result['hasErrors'] && str_ends_with($result['processedContent'], "\n5"),
        'Fenced examples must remain protected while real expressions evaluate.');
}
foreach (['unknown_field', '3 +', '1 / 0', 'ifThen(true, "Missing {unknown_field}")',
    'ifThen(true, "Unclosed {num_homes")'] as $expression) {
    $result = $handler->evaluate($expression, $variables);
    compatibilityCheck(!$result['success'] && $result['error'] !== '', 'Real errors must remain explicit: ' . $expression);
}
foreach (['num_homes + 1', 'ifThen(true, num_homes, 0) + 1'] as $expression) {
    $result = (new TemplateExpressionHandler())->evaluate($expression, array_replace($variables, ['num_homes' => 'invalid']));
    compatibilityCheck(!$result['success'] && str_contains($result['error'], 'not numeric'),
        'Malformed numeric fields must not become successful concatenation: ' . $expression);
}

echo "PASS Symfony numeric conditionals, string chains, interpolation, legacy aliases, fences and explicit failures\n";
