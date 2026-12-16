<?php

/**
 * A profile saved before a field existed is evaluated as if that field were blank.
 *
 * Symfony rejects an unknown variable outright, so a template testing a field added after a profile was saved
 * (valueExists(new_field)) used to fail for every older profile. TemplateExpressionHandler::withBlankProfileFields()
 * fills in every field formfields.json defines. Names it does not define must still fail, so a typo in a template is
 * still reported. No AI is called and nothing is written.
 */

chdir(dirname(__DIR__, 2));
require_once 'vendor/autoload.php';
require_once 'docs_factory/config.php';

use HOAKit\TemplateExpressionHandler;

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};
$eval = static function (string $expression, array $variables): array {
    return (new TemplateExpressionHandler())->evaluate($expression, $variables);
};

echo "A: filling in\n";
$filled = TemplateExpressionHandler::withBlankProfileFields(['assn_name' => 'Redwood Acres', 'yr_assn' => '2011']);
$check('a field the profile lacks is added, blank', array_key_exists('yr_built', $filled) && $filled['yr_built'] === '', json_encode(array_keys($filled)));
$check('a value the profile has is kept', $filled['assn_name'] === 'Redwood Acres' && $filled['yr_assn'] === '2011');
$check('a name formfields.json does not define is not invented', !array_key_exists('not_a_real_field', $filled));
$check('an empty profile gets every field', count(TemplateExpressionHandler::withBlankProfileFields([])) > 50);

echo "\nB: in a template\n";
$old = ['assn_name' => 'Redwood Acres'];
$r = $eval('ifThen(valueExists(yr_built), "has a year", "no year")', $old);
$check('testing a field the profile lacks works', !empty($r['success']) && $r['result'] === 'no year', json_encode($r));
$r = $eval('ifThen(valueExists(yr_built), "has a year", "no year")', $old + ['yr_built' => '1998']);
$check('the same test sees a value when there is one', !empty($r['success']) && $r['result'] === 'has a year', json_encode($r));
$r = $eval('valueExists(yr_biult)', $old);
$check('a misspelled field name is still an error', empty($r['success']), json_encode($r));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
