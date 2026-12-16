<?php

/**
 * A declared act with no evidence used to block its state with no next step, because the
 * bootstrap only asks about association types (us/nc's Unit Ownership Act). The targeted search
 * may propose anything; these rules decide what is kept. Page checks are injected here.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/regime_evidence_search.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $actual = '') use (&$pass, &$fail): void {
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $actual === '' ? '' : "  ({$actual})") . "\n";
    $ok ? $pass++ : $fail++;
};

echo "A: which acts still owe a search\n";
$entry = [
    'regimes' => [
        ['key' => 'condominium', 'evidence' => [['url' => 'https://example.gov/47C-1-102', 'quote' => 'x']]],
        ['key' => 'unit_ownership'],
        ['key' => 'tried', 'evidence_search' => ['attempted_on' => '2026-09-24', 'found' => false, 'version' => REGIME_EVIDENCE_SEARCH_VERSION]],
        ['key' => 'tried_older', 'evidence_search' => ['attempted_on' => '2026-09-24', 'found' => false, 'version' => 1]],
        ['key' => 'incomplete', 'evidence' => [['authority' => '§ 1', 'url' => '', 'quote' => '']]],
    ],
    'overlays' => [['key' => 'nonprofit_corp']],
];
$owed = array_map(static fn($o) => $o['node']['key'], regimeEvidenceSearchOwed($entry));
$check('an act with no evidence and no attempt is owed', in_array('unit_ownership', $owed, true));
$check('an overlay with no evidence is owed too', in_array('nonprofit_corp', $owed, true));
$check('an act with evidence is not owed', !in_array('condominium', $owed, true));
$check('an act already searched is never searched again', !in_array('tried', $owed, true));
$check('an act searched by an older method is searched again', in_array('tried_older', $owed, true));
$check('an act whose only evidence has no quote is owed', in_array('incomplete', $owed, true));

$now = REGIME_EVIDENCE_SEARCH_VERSION;
$retryEntry = [
    'ratify_last' => ['acts' => ['unreadable_proof' => 'unreachable', 'unreadable_done' => 'unreadable', 'readable' => 'confirmed']],
    'regimes' => [
        ['key' => 'transient_once', 'evidence_search' => ['attempted_on' => '2026-09-27', 'found' => false, 'version' => $now, 'transient' => true, 'retries' => 0]],
        ['key' => 'transient_twice', 'evidence_search' => ['attempted_on' => '2026-09-27', 'found' => false, 'version' => $now, 'transient' => true, 'retries' => 1]],
        ['key' => 'unreadable_proof', 'evidence' => [['url' => 'https://publisher.example/1', 'quote' => 'x']], 'evidence_search' => ['attempted_on' => '2026-09-20', 'found' => true, 'version' => $now]],
        ['key' => 'unreadable_done', 'evidence' => [['url' => 'https://publisher.example/2', 'quote' => 'x']], 'evidence_search' => ['attempted_on' => '2026-09-27', 'found' => false, 'version' => $now, 'for_unreadable_proof' => true]],
        ['key' => 'readable', 'evidence' => [['url' => 'https://example.gov/3', 'quote' => 'x']]],
    ],
];
$owedRetry = [];
foreach (regimeEvidenceSearchOwed($retryEntry) as $o) $owedRetry[$o['node']['key']] = $o;
$check('a search that learned nothing gets one more try', isset($owedRetry['transient_once']));
$check('but only one', !isset($owedRetry['transient_twice']));
$check('proof whose page cannot be read owes a search for another page', !empty($owedRetry['unreadable_proof']['replace_unreadable']));
$check('once searched for that reason, it is settled', !isset($owedRetry['unreadable_done']));
$check('readable proof owes nothing', !isset($owedRetry['readable']));
$check('a confirmed state owes nothing for old unreadable results', !regimeEvidenceSearchOwed(['verified' => true] + $retryEntry) || !array_filter(regimeEvidenceSearchOwed(['verified' => true] + $retryEntry), static fn($o) => !empty($o['replace_unreadable'])));

echo "\nB: what a proposal must prove\n";
$node = ['key' => 'unit_ownership', 'label' => 'Unit Ownership Act'];
$proposal = ['section' => 'N.C. Gen. Stat. § 47A-2', 'url' => 'https://example.gov/47A-2', 'quote' => 'Unit ownership may be created by an owner'];
$belongs = static fn(string $j, string $c): array => str_contains($c, '47A') ? ['unit_ownership'] : ['condominium'];
$onPage = static fn(array $r): array => ['status' => 'ok', 'detail' => 'quote present in section text'];

$v = regimeEvidenceVerify('us/nc', $node, $proposal, $belongs, $onPage);
$check('a quote found on the page for a section of the act is kept', !empty($v['record']) && $v['record']['authority'] === 'N.C. Gen. Stat. § 47A-2');
$check('the record says who proposed it', str_contains((string)($v['record']['proposed_by'] ?? ''), 'AI proposed'));

$v = regimeEvidenceVerify('us/nc', $node, ['section' => 'N.C. Gen. Stat. § 47C-1-102'] + $proposal, $belongs, $onPage);
$check('a section of a different act is refused', empty($v['record']) && str_contains($v['reason'], 'does not belong'));

$notOnPage = static fn(array $r): array => ['status' => 'quote_missing', 'detail' => 'quote absent'];
$v = regimeEvidenceVerify('us/nc', $node, $proposal, $belongs, $notOnPage);
$check('a quote not on the page is refused', empty($v['record']) && str_contains($v['reason'], 'not found'));
$check('a page that was read is not a transient failure', empty($v['transient']));

$v = regimeEvidenceVerify('us/nc', $node, $proposal, $belongs, static fn(array $r): array => ['status' => 'unreachable', 'detail' => 'could not fetch']);
$check('a page that did not answer is a transient failure', !empty($v['transient']));

$onlyOfficial = static fn(array $r): array => str_contains($r['url'], 'ncleg.gov') ? ['status' => 'ok', 'detail' => 'ok'] : ['status' => 'quote_missing', 'detail' => 'absent'];
$v = regimeEvidenceVerify('us/nc', $node, $proposal, $belongs, $onlyOfficial);
$check('the official page for the section is tried when the proposed one fails', str_contains((string)($v['record']['url'] ?? ''), 'ncleg.gov/EnactedLegislation'));

$v = regimeEvidenceVerify('us/nc', $node, ['section' => '', 'url' => '', 'quote' => '', 'notes' => 'No such provision was found.'], $belongs, $onPage);
$check('an empty proposal keeps the reason given', empty($v['record']) && $v['reason'] === 'No such provision was found.');

echo "\nC: which opening sections are read\n";
$check('a dotted chapter reads its first sections', array_slice(regimeOpeningSectionCandidates(['match' => ['section_prefixes' => ['34.07']]]), 0, 2) === ['34.07.010', '34.07.005']);
$check('a bare chapter reads 1, 2, 3...', array_slice(regimeOpeningSectionCandidates(['match' => ['section_prefixes' => ['47A']]]), 0, 2) === ['47A-1', '47A-2']);
$check('a hyphenated range reads from its start', array_slice(regimeOpeningSectionCandidates(['citation_prefix' => 'Conn. Gen. Stat. §§ 47-200 to 47-295']), 0, 2) === ['47-200', '47-201']);

echo "\nD: a refusal is not a reason to try again later\n";
// Justia answers 403 to every automated read; reading it as "unreachable" kept New Jersey's step on offer forever (2026-10-02).
$check('403, 401 and 451 are refusals', regimeFetchStatusIsRefusal(403) && regimeFetchStatusIsRefusal(401) && regimeFetchStatusIsRefusal(451));
$check('a timeout, a server error and a missing page are not', !regimeFetchStatusIsRefusal(0) && !regimeFetchStatusIsRefusal(500) && !regimeFetchStatusIsRefusal(404) && !regimeFetchStatusIsRefusal(200));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
