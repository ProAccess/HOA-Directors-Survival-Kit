<?php
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/source_integrity.php';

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
$hits = function (): array {
    $raw = (string)@file_get_contents(__DIR__ . '/.scratch_multisrv_hits');
    $out = [];
    foreach (array_filter(array_map('trim', explode("\n", $raw))) as $p) $out[$p] = ($out[$p] ?? 0) + 1;
    return $out;
};

$jKey = 'test/multiurl';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$source = [
    'citation' => 'Utah Code § 57-8a-109',
    'url' => 'http://127.0.0.1:8897/a | http://127.0.0.1:8897/b',
    'topic_keys' => ['architectural/approval_authority'],
    'topic_discovery' => ['architectural/approval_authority' => ['admission_status' => 'admitted']],
];

echo "1: first screen reaches BOTH pages, not just the one that passes\n";
@unlink(__DIR__ . '/.scratch_multisrv_hits');
$v = screenSourceLink($source, 20);
applySourceLinkVerdict($source, $v, date('c'), $jKey, 'system');
$h = $hits();
$check('verdict is ok (primary works)', $v['status'] === 'ok', $v['status']);
$check('primary fetched', ($h['/a'] ?? 0) >= 1, json_encode($h));
$check('alternate ALSO fetched', ($h['/b'] ?? 0) >= 1, json_encode($h));
$check('per-URL results recorded', count((array)($source['link_url_status'] ?? [])) === 2, json_encode(array_keys((array)($source['link_url_status'] ?? []))));
$check('alternate recorded as failing', ($source['link_url_status']['http://127.0.0.1:8897/b']['status'] ?? '') !== 'ok', json_encode($source['link_url_status'] ?? []));

echo "\n2: the dead alternate is reported, and the source is not called broken\n";
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Multi URL Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$codes = [];
$alt = null;
foreach (sourceIntegrityFindings($jKey, 'system') as $f) {
    $codes[] = $f['code'];
    if ($f['code'] === 'alternate_link_failed') $alt = $f;
}
$check('alternate_link_failed raised', $alt !== null, implode(',', $codes));
$check('not reported as a blocker', !in_array('link_check_failed', $codes, true), implode(',', $codes));
if ($alt) {
    $check('severity review', $alt['severity'] === 'review', $alt['severity']);
    echo "     detail: " . $alt['detail'] . "\n";
}

echo "\n3: screening again does NOT refetch the already-checked alternate\n";
@unlink(__DIR__ . '/.scratch_multisrv_hits');
$v2 = screenSourceLink($source, 20);
applySourceLinkVerdict($source, $v2, date('c'), $jKey, 'system');
$h = $hits();
$check('primary refetched', ($h['/a'] ?? 0) >= 1, json_encode($h));
$check('alternate NOT refetched', ($h['/b'] ?? 0) === 0, json_encode($h));
$check('its recorded result is kept', ($source['link_url_status']['http://127.0.0.1:8897/b']['status'] ?? '') !== '', json_encode($source['link_url_status'] ?? []));

echo "\n4: the per-URL record survives a rules.json read\n";
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Multi URL Test', 'sources' => [$source]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$reloaded = loadRulesJson($jKey, 'system');
$check('link_url_status preserved by the whitelist', count((array)($reloaded['sources'][0]['link_url_status'] ?? [])) === 2, json_encode($reloaded['sources'][0]['link_url_status'] ?? []));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
