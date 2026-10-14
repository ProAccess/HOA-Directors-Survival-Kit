<?php

/**
 * Exercises automatic settling end to end on a scratch jurisdiction.
 *
 * Covers what the design promises: only a READ page that lacks the section condemns a source,
 * every subject must be searched out, transient failures never reject, rejection clears the
 * finding, and a page that starts working again brings the source back by itself.
 */

chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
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

$jKey = 'test/settle';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$exhausted = ['reason_code' => 'no_verifiable_page', 'checked_at' => '2026-09-20T16:48:00-07:00', 'attempts' => 2];
$transient = ['reason_code' => 'search_failed', 'checked_at' => '2026-09-20T16:48:00-07:00', 'attempts' => 1];

$write = function (array $sources, array $topicStatus) use ($dir) {
    file_put_contents($dir . '/rules.json', json_encode([
        'jurisdiction_label' => 'Settle Test',
        'sources' => $sources,
        'topic_status' => $topicStatus,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};

$src = function (string $citation, string $linkStatus, array $topics): array {
    return [
        'citation' => $citation,
        'url' => 'https://example.gov/' . md5($citation),
        'topic_keys' => $topics,
        'link_status' => $linkStatus,
        'link_checked_at' => '2026-09-20T16:41:00-07:00',
        'admission_status' => 'admitted',
        'topic_discovery' => array_fill_keys($topics, ['admission_status' => 'admitted']),
    ];
};

echo "1: only a page that was READ and lacks the section is settled\n";
$write([
    $src('Ark. Code Ann. § 4-33-830', 'section_missing', ['fiduciary/standard_of_care']),
    $src('Ark. Code Ann. § 9-9-9', 'unreachable', ['fiduciary/duty_of_loyalty']),
    $src('Ark. Code Ann. § 8-8-8', 'unreadable_content', ['fiduciary/business_judgment']),
    $src('Ark. Code Ann. § 7-7-7', 'ok', ['assessments/general_and_notices']),
], [
    'fiduciary/standard_of_care' => $exhausted,
    'fiduciary/duty_of_loyalty' => $exhausted,
    'fiduciary/business_judgment' => $exhausted,
    'assessments/general_and_notices' => $exhausted,
]);
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$got = array_column($r['rejected'], 'citation');
$check('the section_missing source is settled', in_array('Ark. Code Ann. § 4-33-830', $got, true), json_encode($got));
$check('an UNREACHABLE site is never settled', !in_array('Ark. Code Ann. § 9-9-9', $got, true), json_encode($got));
$check('an UNREADABLE page is never settled', !in_array('Ark. Code Ann. § 8-8-8', $got, true), json_encode($got));
$check('a working source is untouched', !in_array('Ark. Code Ann. § 7-7-7', $got, true), json_encode($got));
$check('exactly one settled', count($r['rejected']) === 1, (string)count($r['rejected']));

echo "\n2: the reason records what was tried, and the finding clears\n";
$after = json_decode((string)file_get_contents($dir . '/rules.json'), true);
$reason = (string)($after['sources'][0]['admission_rejected_reason'] ?? '');
$check('says the page does not show the section', str_contains($reason, 'does not show the cited section'), $reason);
$check('says the citation is kept', str_contains($reason, 'citation is kept'), '');
$check('marked as automatic', ($after['sources'][0]['admission_rejected_by'] ?? '') === 'auto_exhausted', (string)($after['sources'][0]['admission_rejected_by'] ?? ''));
// The other two failures (unreachable, unreadable) are NOT settled, so they must still report.
$findings = sourceIntegrityFindings($jKey);
$forRejected = array_filter($findings, static fn($f) => (int)$f['source_index'] === 0);
$check('the settled source reports nothing', !$forRejected, json_encode(array_column($forRejected, 'code')));
$stillFailing = array_filter($findings, static fn($f) => $f['code'] === 'link_check_failed');
$check('the unsettled failures still report', count($stillFailing) === 2, (string)count($stillFailing));

echo "\n3: a page read without the section is set aside at once, without waiting for a search (us/sc, 2026-10-14)\n";
$write([$src('Ark. Code Ann. § 4-33-831', 'section_missing', ['fiduciary/duty_of_loyalty', 'fiduciary/business_judgment'])], [
    'fiduciary/duty_of_loyalty' => $exhausted,
    'fiduciary/business_judgment' => $transient,   // search never completed
]);
$check('before the check, Next step leaves it to the check, not a person', !array_filter(sourceReadinessSummary($jKey, 'system')['next_steps'], static fn($s) => $s['key'] === 'look'));
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$check('settled although one subject was never searched', count($r['rejected']) === 1, json_encode(array_column($r['rejected'], 'citation')));
$check('and no longer reported', !array_filter(sourceIntegrityFindings($jKey), static fn($f) => (int)$f['source_index'] === 0));

echo "\n4: settled even when no search has run at all\n";
$write([$src('Ark. Code Ann. § 4-33-832', 'section_missing', ['fiduciary/standard_of_care'])], []);
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$check('no attempt record is needed', count($r['rejected']) === 1, json_encode(array_column($r['rejected'], 'citation')));
$back = json_decode((string)file_get_contents($dir . '/rules.json'), true);
$check('it is set aside so a search may propose the same citation on a page that shows it', ($back['sources'][0]['admission_rejected_by'] ?? '') === 'auto_exhausted');
$heading = $src('Ark. Code Ann. § 4-33-833', 'heading_only', ['fiduciary/standard_of_care']);
$write([$heading], []);
$check('a page showing only the heading is set aside too', count(sourceIntegritySettleExhaustedSources($jKey, 'system', true)['rejected']) === 1);

echo "\n5: a page that works again brings the source back by itself\n";
$settled = $src('Ark. Code Ann. § 4-33-833', 'ok', ['fiduciary/standard_of_care']);
$settled['admission_status'] = 'rejected';
$settled['admission_rejected_by'] = 'auto_exhausted';
$write([$settled], ['fiduciary/standard_of_care' => $exhausted]);
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$check('restored automatically', count($r['restored']) === 1, json_encode($r));
$back = json_decode((string)file_get_contents($dir . '/rules.json'), true);
$check('no longer rejected', ($back['sources'][0]['admission_status'] ?? '') === '', (string)($back['sources'][0]['admission_status'] ?? ''));
$check('records why it came back', str_contains((string)($back['sources'][0]['admission_restored_reason'] ?? ''), 'displays the cited section again'), '');

echo "\n6: a person's rejection is NEVER overturned automatically\n";
$manual = $src('Ark. Code Ann. § 4-33-834', 'ok', ['fiduciary/standard_of_care']);
$manual['admission_status'] = 'rejected';   // no admission_rejected_by: a human did this
$write([$manual], ['fiduciary/standard_of_care' => $exhausted]);
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$check('manual rejection left alone', count($r['restored']) === 0, json_encode($r['restored']));

echo "\n7: a source whose only link is a bill is set aside at once, with no search first\n";
$bill = $src('Miss. Code Ann. § 79-11-301', 'bill_not_statute', ['governance/board_powers']);
$write([$bill], []);
$f = array_values(array_filter(sourceIntegrityFindings($jKey), static fn($x) => $x['code'] === 'bill_only_source'));
$check('reported as a bill the check sets aside, not as a page to look at', count($f) === 1 && str_contains($f[0]['repair'], 'sets it aside by itself') && !in_array('link_check_failed', array_column(sourceIntegrityFindings($jKey), 'code'), true), json_encode($f));
$steps = sourceReadinessSummary($jKey, 'system')['next_steps'];
$check('Next step asks a person nothing about it', !array_filter($steps, static fn($s) => $s['key'] === 'look') && (bool)array_filter($steps, static fn($s) => $s['key'] === 'check' && str_contains($s['why'], 'is a bill or does not show the cited section')), json_encode($steps));
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$back = json_decode((string)file_get_contents($dir . '/rules.json'), true);
$check('set aside without any search having run', count($r['rejected']) === 1 && $r['rejected'][0]['link_status'] === 'bill_not_statute' && ($back['sources'][0]['admission_rejected_by'] ?? '') === 'auto_bill', json_encode($r));
$check('and the finding is gone', !array_filter(sourceIntegrityFindings($jKey), static fn($x) => $x['code'] === 'bill_only_source'));
$r = sourceIntegritySettleExhaustedSources($jKey, 'system', true);
$check('a later run does not restore it', count($r['restored']) === 0 && (json_decode((string)file_get_contents($dir . '/rules.json'), true)['sources'][0]['admission_status'] ?? '') === 'rejected');

// Removes itself: a scratch jurisdiction left behind shows up in the admin list and in
// git status as if it were real data.
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));
$check('scratch jurisdiction removed', !is_dir($dir), $dir);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
