<?php

/**
 * A source the repair set aside only because its citation fell under no recorded act is deleted once an act covers it
 * and another source of that act carries its subjects; every other rejected record is kept. Runs on a scratch
 * jurisdiction, with the act registry backed up and restored around it.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_integrity.php';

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

$jKey = 'test/purge-' . getmypid();
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$registryPath = regimeRegistryPath();
$registryBackup = is_file($registryPath) ? (string)file_get_contents($registryPath) : null;

$topic = 'fiduciary/standard_of_care';
$rejected = static fn(string $citation, array $extra = []): array => $extra + [
    'citation' => $citation,
    'url' => 'https://example.gov/' . md5($citation),
    'topic_keys' => [$topic],
    'admission_status' => 'rejected',
    'admission_rejected_by' => 'auto_repair',
    'admission_rejected_code' => 'citation_unmatched',
    'admission_replaced' => true,
];
$active = static fn(string $citation, ?array $topics = null): array => [
    'citation' => $citation,
    'url' => 'https://example.gov/' . md5($citation),
    'topic_keys' => $topics ?? [$topic],
    'admission_status' => 'admitted',
];

try {
    $registry = json_decode((string)$registryBackup, true) ?: ['jurisdictions' => []];
    $registry['jurisdictions'][$jKey] = ['regimes' => [
        ['key' => 'np', 'label' => 'Nonprofit Law', 'match' => ['section_ranges' => [['min' => 1702.0, 'max' => 1702.99]]]],
    ]];
    file_put_contents($registryPath, json_encode($registry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    $write = static function (array $sources) use ($dir): void {
        file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Purge Test', 'sources' => $sources], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    };

    echo "A: a replaced, act-covered duplicate is deleted\n";
    $write([$active('Ohio Revised Code § 1702.30(B) (Authority of directors)'), $rejected('Ohio Revised Code § 1702.30(B) (Nonprofit Corporation Law)')]);
    $dry = sourceIntegrityPurgeSupersededRepairs($jKey, 'system', false);
    $check('a dry run reports it and changes nothing', count($dry) === 1 && count(loadRulesJson($jKey, 'system')['sources']) === 2);
    $done = sourceIntegrityPurgeSupersededRepairs($jKey, 'system', true);
    $left = loadRulesJson($jKey, 'system')['sources'];
    $check('the duplicate is deleted and the active source stays', count($done) === 1 && count($left) === 1 && $left[0]['admission_status'] === 'admitted', json_encode(array_column($left, 'citation')));

    echo "\nB: what must be kept\n";
    $cases = [
        'nothing replaced it' => [$active('Ohio Revised Code § 1702.30(B)'), $rejected('Ohio Revised Code § 1702.31', ['admission_replaced' => false])],
        'no active source of that act carries its subject' => [$active('Ohio Revised Code § 1702.30(B)', ['other/topic']), $rejected('Ohio Revised Code § 1702.31')],
        'its citation falls under no recorded act' => [$active('Ohio Revised Code § 1702.30(B)'), $rejected('Ohio Revised Code § 9999.01')],
        'it was rejected for another reason' => [$active('Ohio Revised Code § 1702.30(B)'), $rejected('Ohio Revised Code § 1702.31', ['admission_rejected_code' => 'section_missing'])],
        'a person rejected it' => [$active('Ohio Revised Code § 1702.30(B)'), $rejected('Ohio Revised Code § 1702.31', ['admission_rejected_by' => 'person:1'])],
    ];
    foreach ($cases as $label => $sources) {
        $write($sources);
        $r = sourceIntegrityPurgeSupersededRepairs($jKey, 'system', true);
        $check("kept when $label", !$r && count(loadRulesJson($jKey, 'system')['sources']) === 2, json_encode($r));
    }
} finally {
    array_map('unlink', glob($dir . '/*') ?: []);
    @rmdir($dir);
    @rmdir(dirname($dir));
    if ($registryBackup !== null) file_put_contents($registryPath, $registryBackup);
}

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
