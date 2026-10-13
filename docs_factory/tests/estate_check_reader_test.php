<?php

/**
 * The daily check also looks for reader problems that can be seen from the rules alone (a site losing pages, a setting
 * that contradicts the sources, a burst of additions-only changes), so they surface without a save of a state's rules.
 * A report-only run counts them and writes nothing.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/estate_check.php';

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

$incidents = sys_get_temp_dir() . '/estate_check_reader_test_' . getmypid() . '.json';
@unlink($incidents);
readerIncidentsPath($incidents);

$report = estateCheckRun(false);
$check('the report says how many reader problems were seen', isset($report['reader_findings']) && is_int($report['reader_findings']), json_encode(array_keys($report)));
$check('and which were newly opened', isset($report['reader_opened']) && $report['reader_opened'] === []);
$check('a report-only run writes no incident', !is_file($incidents));
$check('the report is not marked applied', $report['applied'] === false);

@unlink($incidents);
@unlink($incidents . '.lock');
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
