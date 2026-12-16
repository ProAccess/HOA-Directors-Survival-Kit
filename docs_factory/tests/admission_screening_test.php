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

echo "\nA site that does not answer is not a bad source\n";
$unanswered = ['status' => 'unreachable', 'detail' => 'The page could not be reached.', 'url' => $url];
$source = ['citation' => 'AS § 34.08.330', 'url' => $url, 'link_status' => 'ok', 'link_checked_at' => $now, 'link_status_detail' => 'Cited section is still displayed on this page.', 'last_verified' => $now];
for ($miss = 1; $miss <= 5; $miss++) applySourceLinkVerdict($source, $unanswered, $now, 'test/outage');
$check('repeated silence soon after a good read keeps the result', ($source['link_status'] ?? '') === 'ok' && (int)($source['link_unanswered_count'] ?? 0) === 5);
$check('and keeps its verification date', ($source['last_verified'] ?? '') === $now);

$graceDays = sourceValidationPolicy()['unanswered_grace_days'];
$later = date('c', strtotime($now) + ($graceDays + 1) * 86400);
$stale = ['citation' => 'AS § 34.08.330', 'url' => $url, 'link_status' => 'ok', 'link_checked_at' => $now];
for ($miss = 1; $miss < SOURCE_LINK_UNANSWERED_TOLERANCE; $miss++) applySourceLinkVerdict($stale, $unanswered, $later, 'test/outage');
$check('long silence alone is not enough either', ($stale['link_status'] ?? '') === 'ok');
applySourceLinkVerdict($stale, $unanswered, $later, 'test/outage');
$check('long AND repeated silence is reported', ($stale['link_status'] ?? '') === 'unreachable' && !isset($stale['link_unanswered_count']));

$gone = ['citation' => 'AS § 34.08.330', 'url' => $url, 'link_status' => 'ok', 'link_checked_at' => $now];
applySourceLinkVerdict($gone, ['status' => 'not_found', 'detail' => 'HTTP 404 — the page is gone.', 'url' => $url], $now, 'test/outage');
$check('a page that answers "gone" is reported at once', ($gone['link_status'] ?? '') === 'not_found');

$neverOk = ['citation' => 'AS § 34.08.330', 'url' => $url, 'link_status' => 'section_missing'];
applySourceLinkVerdict($neverOk, $unanswered, $now, 'test/outage');
$check('a source that was not passing gets no grace', ($neverOk['link_status'] ?? '') === 'unreachable');

echo "\nA new search that proves the page restores what an outage rejected\n";
$jKey = 'test/admitmerge';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$pageUrl = 'https://www.example.gov/code#34.08.190';
$stale = [
    'citation' => 'Alaska Stat. § 34.08.190 (Alterations of Units)',
    'url' => $pageUrl,
    'topic_keys' => ['architectural/approval_authority'],
    'admission_status' => 'rejected',
    'admission_rejected_by' => 'auto_exhausted',
    'admission_rejected_reason' => 'page did not show it',
    'link_status' => 'section_missing',
    'link_checked_at' => '2026-09-27T17:56:13-07:00',
];
$byPerson = ['citation' => 'Alaska Stat. § 34.08.200', 'url' => 'https://www.example.gov/code#34.08.200', 'topic_keys' => ['a/b'], 'admission_status' => 'rejected', 'admission_rejected_by' => ''];
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction' => $jKey, 'sources' => [$stale, $byPerson]]));
$proof = ['url' => $pageUrl, 'contains' => true, 'content_hash' => 'h1', 'excerpt' => 'Sec. 34.08.190. Alterations of units.'];
$write = addAdmittedDiscoveredSource($jKey, 'system', [], ['citation' => 'Alaska Stat. § 34.08.190', 'url' => $pageUrl, 'confidence' => 0.8, 'reasons' => []], 'architectural/approval_authority', $proof);
$after = loadRulesJson($jKey, 'system')['sources'];
$check('it merges into the rejected record instead of duplicating it', !empty($write['merged']) && count($after) === 2);
$check('the stale failure is replaced by the fresh read', ($after[0]['link_status'] ?? '') === 'ok');
$check('the rejection is lifted and says why', ($after[0]['admission_status'] ?? '') === 'admitted' && ($after[0]['admission_rejected_by'] ?? '') === '' && ($after[0]['admission_restored_reason'] ?? '') !== '');

$write = addAdmittedDiscoveredSource($jKey, 'system', [], ['citation' => 'Alaska Stat. § 34.08.200 (Reworded)', 'url' => 'https://www.example.gov/code#34.08.200', 'confidence' => 0.8, 'reasons' => []], 'a/b', ['url' => 'https://www.example.gov/code#34.08.200', 'contains' => true]);
$after = loadRulesJson($jKey, 'system')['sources'];
$check('a person\'s rejection is never merged into and revived', ($after[1]['admission_status'] ?? '') === 'rejected');
@unlink($dir . '/rules.json');
@rmdir($dir);

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
