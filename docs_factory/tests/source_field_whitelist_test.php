<?php

/**
 * Every field written onto a source must survive being read back.
 *
 * loadRulesJsonFromBase() rebuilds each source from a fixed list of fields. Anything written
 * but not on that list is silently discarded on the next read, and permanently deleted by the
 * next save. The write succeeds, the caller reports success, and the data is gone.
 *
 * This has happened at least six times: link_status, link_url_status, admission_rejected_reason,
 * admission_rejected_by, baseline_rebased_reason, and the consolidated_* merge history - the
 * last of which was discarding which citations had been folded together during a duplicate
 * merge, on 8 live records, while the app reported the merge as successful.
 *
 * The rule is documented twice in the Technical Guide and was still missed, which is the
 * argument for checking it mechanically rather than by memory.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$passed = 0;
$failed = 0;
$check = function (string $label, bool $ok, string $actual = '') use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
        printf("  PASS  %s\n", $label);
        return;
    }
    $failed++;
    printf("  FAIL  %s%s\n", $label, $actual === '' ? '' : "  ({$actual})");
};

echo "Source field whitelist\n";

// ---------------------------------------------------------------------------
// 1. Round trip: a source carrying every whitelisted field must come back intact.
// ---------------------------------------------------------------------------
$jKey = 'test/fieldwhitelist';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$source = [
    'citation' => 'Test Code § 1-2-3',
    'url' => 'https://example.invalid/statutes/1-2-3',
    'topic_keys' => ['meetings/notice_requirement'],
    'admission_status' => 'admitted',
    'link_status' => 'ok',
    'link_status_detail' => 'Cited section is still displayed on this page.',
    'link_screen_version' => 2,
    'link_url_status' => ['https://example.invalid/statutes/1-2-3' => ['status' => 'ok']],
    'admission_rejected_reason' => 'scratch',
    'admission_rejected_by' => 'automatic',
    'baseline_rebased_at' => '2026-09-21T00:00:00-07:00',
    'baseline_rebased_reason' => 'scratch rebaseline note',
    'consolidated_citations' => ['Test Code § 1-2-3', 'Test Code § 1-2-4'],
    'consolidated_at' => '2026-09-21T00:00:00-07:00',
    'official_upgrade' => ['pattern_on' => 'builder', 'free_checked_at' => '2026-10-01T00:00:00-07:00'],
    'replaced_urls' => [['url' => 'https://example.invalid/bill.pdf', 'replaced_by' => 'https://example.invalid/statutes/1-2-3', 'at' => '2026-10-13T00:00:00-07:00', 'reason' => 'scratch']],
];
file_put_contents($dir . '/rules.json', json_encode([
    'jurisdiction' => $jKey,
    'sources' => [$source],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

$loaded = (array)(loadRulesJson($jKey, 'system')['sources'][0] ?? []);
foreach ($source as $field => $written) {
    $back = $loaded[$field] ?? null;
    $survived = is_array($written) ? (is_array($back) && $back == $written) : ((string)$back === (string)$written);
    $check(sprintf('%s survives a round trip', $field), $survived, $back === null ? 'discarded' : 'changed');
}

// ---------------------------------------------------------------------------
// 2. Static check: every field any writer assigns must be on the whitelist.
//    This is the one that would have caught all six past occurrences, because it
//    does not depend on a scratch record happening to carry the new field.
// ---------------------------------------------------------------------------
$src = (string)file_get_contents('docs_factory/utilities/legal_maint.php');

$whitelist = [];
if (preg_match('/return \[\'citation\' => \'\', \'url\'.*?\];/s', $src, $m)) {
    preg_match_all("/'([a-z_]+)' =>/", $m[0], $k);
    $whitelist = array_flip($k[1]);
}
$check('the whitelist was located in the loader', count($whitelist) > 10, (string)count($whitelist));

// Fields assigned onto a source/keeper record anywhere in the maintenance code.
preg_match_all('/\$(?:source|keeper|sources\[[^\]]+\])\[\'([a-z_]+)\'\]\s*=/', $src, $writes);
$written = array_unique($writes[1] ?? []);

// Working keys that are deliberately not persisted on the source record itself.
$notPersisted = array_flip(['jurisdiction', 'layer', 'index']);

$unlisted = [];
foreach ($written as $field) {
    if (isset($notPersisted[$field]) || isset($whitelist[$field])) continue;
    $unlisted[] = $field;
}
sort($unlisted);
$check(
    'every field written by the maintenance code is on the whitelist',
    empty($unlisted),
    $unlisted ? 'missing: ' . implode(', ', $unlisted) : ''
);

// ---------------------------------------------------------------------------
// 3. Cleanup.
// ---------------------------------------------------------------------------
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));
$check('scratch jurisdiction removed', !is_dir($dir));

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
