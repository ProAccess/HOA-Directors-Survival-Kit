<?php

/**
 * Checks that a settled answer is not re-bought, and that a rejected citation is not
 * re-admitted on a loop.
 */

chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l  -> $got\n";
    }
};

$jKey = 'test/recheck';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$write = function (array $topicStatus, array $sources = []) use ($dir) {
    file_put_contents($dir . '/rules.json', json_encode([
        'jurisdiction_label' => 'Recheck Test',
        'sources' => $sources,
        'topic_status' => $topicStatus,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

$future = date('c', time() + 60 * 86400);
$past   = date('c', time() - 1 * 86400);
$asked  = date('c', time() - 5 * 86400);

echo "1: a settled answer inside its window is not re-bought\n";
$write(['fiduciary/standard_of_care' => [
    'reason_code' => 'no_verifiable_page',
    'checked_at' => $asked,
    'recheck_after' => $future,
    'acts_searched' => ['condominium'],
    'attempts' => 2,
]]);
$s = sourceDiscoverySettledAnswer($jKey, 'system', 'fiduciary/standard_of_care', 'condominium');
$check('settled, so skipped', $s !== null, 'null');
$check('explains what was concluded', str_contains((string)($s['explanation'] ?? ''), 'no page displayed it'), (string)($s['explanation'] ?? ''));
$check('names when it is due again', str_contains((string)($s['explanation'] ?? ''), 'Due to be re-checked'), '');
$check('names the override', str_contains((string)($s['explanation'] ?? ''), 'Also search subjects'), '');

echo "\n2: once the window passes, it is asked again\n";
$write(['fiduciary/standard_of_care' => [
    'reason_code' => 'no_verifiable_page',
    'checked_at' => $asked,
    'recheck_after' => $past,
    'acts_searched' => ['condominium'],
]]);
$check('window expired, so searched', sourceDiscoverySettledAnswer($jKey, 'system', 'fiduciary/standard_of_care', 'condominium') === null, 'not null');

echo "\n3: an act never searched for this subject is a new place to look\n";
$write(['fiduciary/standard_of_care' => [
    'reason_code' => 'no_authority_found',
    'checked_at' => $asked,
    'recheck_after' => $future,
    'acts_searched' => ['condominium'],
]]);
$check('same act stays settled', sourceDiscoverySettledAnswer($jKey, 'system', 'fiduciary/standard_of_care', 'condominium') !== null, '');
$check('an UNSEARCHED act is searched', sourceDiscoverySettledAnswer($jKey, 'system', 'fiduciary/standard_of_care', 'nonprofit_corp') === null, 'blocked');

echo "\n4: never blocks when nothing was recorded\n";
$write([]);
$check('no record means search', sourceDiscoverySettledAnswer($jKey, 'system', 'fiduciary/duty_of_loyalty', 'condominium') === null, 'blocked');

echo "\n5: a settled negative rests a year, a failed run only a day\n";
$write(['a/b' => ['reason_code' => 'topic_not_governed', 'checked_at' => $asked, 'recheck_after' => date('c', time() + 300 * 86400), 'acts_searched' => ['x']]]);
$s = sourceDiscoverySettledAnswer($jKey, 'system', 'a/b', 'x');
$check('settled negative is honoured', $s !== null, '');
$check('phrased as a finding, not an excuse', str_contains((string)($s['explanation'] ?? ''), 'imposes no requirement of this kind'), (string)($s['explanation'] ?? ''));
$write(['a/b' => ['reason_code' => 'search_failed', 'checked_at' => $asked, 'recheck_after' => $past, 'acts_searched' => ['x']]]);
$check('an incomplete run is retried', sourceDiscoverySettledAnswer($jKey, 'system', 'a/b', 'x') === null, 'blocked');

echo "\n6: a rejected citation is not re-admitted\n";
$write([], [
    ['citation' => 'Ark. Code Ann. § 4-33-830', 'url' => 'https://e.gov/a', 'admission_status' => 'rejected', 'topic_keys' => ['fiduciary/standard_of_care']],
    ['citation' => 'Ark. Code Ann. § 18-13-116', 'url' => 'https://e.gov/b', 'admission_status' => 'admitted', 'topic_keys' => ['assessments/general_and_notices']],
]);
$r = sourceDiscoveryRejectedCitations($jKey, 'system');
$check('the rejected citation is listed', isset($r[strtolower(preg_replace('/[^a-z0-9]+/i', '', 'Ark. Code Ann. § 4-33-830'))]), json_encode(array_values($r)));
$check('an admitted citation is not', !isset($r[strtolower(preg_replace('/[^a-z0-9]+/i', '', 'Ark. Code Ann. § 18-13-116'))]), json_encode(array_values($r)));
$check(
    'matching ignores punctuation/spacing',
    isset($r[strtolower(preg_replace('/[^a-z0-9]+/i', '', 'Ark Code Ann 4-33-830'))]),
    json_encode(array_keys($r))
);

@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));
$check('scratch jurisdiction removed', !is_dir($dir), $dir);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
