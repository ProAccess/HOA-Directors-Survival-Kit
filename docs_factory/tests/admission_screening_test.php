<?php

/**
 * A source admitted by a search, split or repair has just passed the same containment test page
 * screening runs, so it must not read "never screened". us/al kept its Health column off green
 * on 2026-09-27 because four sources created minutes after screening had no link_status.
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

echo "Admission counts as a screening pass\n";

$url = 'https://example.gov/code?section=1-2-3';
$now = '2026-09-27T12:00:00-07:00';

$passedCheck = sourceRecordAdmissionScreening(['citation' => 'Code § 1-2-3', 'url' => $url], ['url' => $url, 'contains' => true, 'content_hash' => 'abc'], $now);
$check('status is ok', ($passedCheck['link_status'] ?? '') === 'ok', (string)($passedCheck['link_status'] ?? ''));
$check('checked_at recorded', ($passedCheck['link_checked_at'] ?? '') === $now);
$check('per-URL result recorded', (($passedCheck['link_url_status'][$url]['status'] ?? '') === 'ok'));
$check('content hash recorded', ($passedCheck['link_content_hash'] ?? '') === 'abc');

$noContainment = sourceRecordAdmissionScreening(['url' => $url], ['url' => $url, 'contains' => false], $now);
$check('no containment leaves it unscreened', !isset($noContainment['link_status']));

$noVerification = sourceRecordAdmissionScreening(['url' => $url], [], $now);
$check('no verification leaves it unscreened', !isset($noVerification['link_status']));

$alternate = 'https://mirror.example.com/1-2-3';
$kept = sourceRecordAdmissionScreening(
    ['url' => $url, 'link_url_status' => [$alternate => ['status' => 'not_found', 'detail' => 'gone', 'checked_at' => $now]]],
    ['url' => $url, 'contains' => true],
    $now
);
$check('other URLs\' results are kept', ($kept['link_url_status'][$alternate]['status'] ?? '') === 'not_found');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
