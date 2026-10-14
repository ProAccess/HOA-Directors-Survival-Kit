<?php

/**
 * Deciding what to upgrade to an official page, and when to look again. No network and no writes.
 *
 * A secondary source is a fallback until the state's own page is proven. The free check repeats only when the
 * state's pattern changes; the paid search repeats at most yearly, and is spread across chapters so the proofs it
 * yields can teach the state's pattern, which then finishes every other source for nothing.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/official_upgrade.php';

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

$now = strtotime('2026-10-01T12:00:00-07:00');
$sources = [
    0 => ['citation' => 'Tenn. Code Ann. § 66-27-401', 'url' => 'https://communityassociations.law/tennessee-condominium-act/'],
    1 => ['citation' => 'Tenn. Code Ann. § 66-27-402', 'url' => 'https://www.tn.gov/x|https://communityassociations.law/y'],
    2 => ['citation' => 'Tenn. Code Ann. § 66-27-403', 'url' => 'https://communityassociations.law/z', 'admission_status' => 'rejected'],
    3 => ['citation' => 'Condominium Act generally', 'url' => 'https://communityassociations.law/w'],
    4 => ['citation' => 'Tenn. Code Ann. § 66-27-502', 'url' => 'https://law.justia.com/codes/tennessee/66-27-502'],
    5 => ['citation' => 'Tenn. Code Ann. § 48-58-301', 'url' => 'https://law.justia.com/codes/tennessee/48-58-301'],
];

echo "A: only admitted sources on a secondary site with a section are candidates\n";
$candidates = officialUpgradeCandidates($sources);
$check('secondary sources are candidates', array_keys($candidates) === [0, 4, 5], json_encode(array_keys($candidates)));
$check('one already on an official page is not', !isset($candidates[1]));
$check('a rejected source is not', !isset($candidates[2]));
$check('a citation naming no section is not', !isset($candidates[3]));

echo "\nB: a free check repeats only when the pattern changes\n";
$fresh = $sources[0];
$check('no pattern, nothing owed', officialUpgradeFreeDue($fresh, '', $now) === false);
$check('a pattern never tried against this source is owed', officialUpgradeFreeDue($fresh, 'learned-1', $now) === true);
$tried = $fresh + ['official_upgrade' => ['pattern_on' => 'learned-1', 'free_checked_at' => '2026-09-01T00:00:00-07:00']];
$check('the same pattern is not tried again', officialUpgradeFreeDue($tried, 'learned-1', $now) === false);
$check('a new pattern is tried', officialUpgradeFreeDue($tried, 'learned-2', $now) === true);
$old = $fresh + ['official_upgrade' => ['pattern_on' => 'learned-1', 'free_checked_at' => '2025-01-01T00:00:00-07:00']];
$check('and the same pattern again after a year', officialUpgradeFreeDue($old, 'learned-1', $now) === true);

echo "\nC: a paid search is owed once, then yearly\n";
$check('never searched is owed', officialUpgradeProbeDue($fresh, $now) === true);
$check('searched recently is not', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['probe_checked_at' => '2026-06-01T00:00:00-07:00']], $now) === false);
$check('searched over a year ago is owed again', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['probe_checked_at' => '2025-06-01T00:00:00-07:00']], $now) === true);
$check('a free check does not count as a search', officialUpgradeProbeDue($fresh + ['official_upgrade' => ['free_checked_at' => '2026-09-30T00:00:00-07:00']], $now) === true);

echo "\nD: searches are spread across chapters and capped\n";
$many = [];
foreach (['66-27-401', '66-27-402', '66-27-403', '66-27-404', '48-58-301', '48-58-302', '35-5-101'] as $i => $section) {
    $many[$i] = ['citation' => 'Tenn. Code Ann. § ' . $section, 'url' => 'https://x.example/' . $i];
}
$order = officialUpgradeProbeOrder($many, 4);
$chapters = array_map(static fn(int $i): string => sourceSectionChapter(sourceExtractPrimarySectionToken($many[$i]['citation'])), $order);
$check('at most the limit', count($order) === 4, json_encode($order));
$check('each of the first three picks is from a different chapter', count(array_unique(array_slice($chapters, 0, 3))) === 3, json_encode($chapters));
$check('every source is eventually reachable', count(officialUpgradeProbeOrder($many, 99)) === 7);
$check('no duplicates', count(array_unique(officialUpgradeProbeOrder($many, 99))) === 7);

echo "\nE: a page the AI excerpt reader disputes is repaired like a secondary one\n";
$anchor = static fn(string $status, array $extra = []): array => ['status' => $status, 'version' => AI_EXCERPT_VERSION] + $extra;
$bill = 'https://alison.legislature.state.al.us/files/pdf/SB283-Int.pdf';
$disputed = ['citation' => 'Ala. Code § 35-8A-302', 'url' => $bill . '|https://law.example.com/35-8A-302',
    'excerpt_anchors' => [$bill => ['35-8A-302' => $anchor('not_found', ['disputes_code' => true, 'notes' => 'A bill, not the code.'])]]];
$kept = $disputed;
$kept['excerpt_anchors'][$bill]['35-8A-302']['dispute_kept'] = ['by' => 'a person', 'at' => '2026-10-13'];
$cands = officialUpgradeCandidates([0 => $disputed, 1 => $kept]);
$check('an official page the AI reader disputes is a candidate', isset($cands[0]));
$check('one a person said to keep is not', !isset($cands[1]));
$moved = officialUpgradeWithOfficialFirst($disputed, 'https://alison.legislature.state.al.us/code-of-alabama?section=35-8A-302');
$check('the official page goes first and the disputed page is dropped', $moved['url'] === 'https://alison.legislature.state.al.us/code-of-alabama?section=35-8A-302|https://law.example.com/35-8A-302', $moved['url']);
$check('what was dropped, and why, is recorded', ($moved['replaced_urls'][0]['url'] ?? '') === $bill && str_contains((string)($moved['replaced_urls'][0]['reason'] ?? ''), 'A bill, not the code.'));
$check('and its dispute no longer shows', aiExcerptOpenDisputes($moved) === []);
$plain = officialUpgradeWithOfficialFirst($sources[0], 'https://www.tn.gov/66-27-401');
$check('an undisputed secondary page is kept as an alternate', $plain['url'] === 'https://www.tn.gov/66-27-401|' . $sources[0]['url'] && empty($plain['replaced_urls']));
$check('the same page is recognised however it is written', officialUpgradeSameUrl('HTTPS://Example.gov/a/', 'https://example.gov/a|https://other'));

echo "\nF: replacing a disputed page needs the AI reader's confirmation\n";
aiExcerptEnabled(true);
$official = 'https://legislature.maine.gov/statutes/13-B/title13-Bsec602.html';
$after = static fn(string $status, array $anchors): array => ['citation' => '13-B M.R.S. § 602', 'link_status' => $status, 'excerpt_anchors' => [$official => $anchors]];
$r = officialUpgradeRepairConfirmed($after('ok', ['602' => $anchor('located')]), $official);
$check('found by the AI reader on the official page: confirmed', $r['ok']);
$r = officialUpgradeRepairConfirmed($after('ok', ['602' => $anchor('not_found')]), $official);
$check('not found there either: refused and remembered', !$r['ok'] && $r['settled']);
$r = officialUpgradeRepairConfirmed($after('ok', []), $official);
$check('no answer from the AI reader (budget, failed call): refused and tried again next time', !$r['ok'] && !$r['settled']);
$r = officialUpgradeRepairConfirmed($after('ok', ['602' => $anchor('unverified')]), $official);
$check('found by the AI reader with quotes that did not line up: confirmed, not retried forever', $r['ok'] && $r['settled']);
$r = officialUpgradeRepairConfirmed($after('section_missing', ['602' => $anchor('located')]), $official);
$check('a page that did not screen ok: refused', !$r['ok'] && $r['settled']);
$r = officialUpgradeRepairConfirmed(['citation' => 'Ala. Code § 35-8A-302', 'link_status' => 'ok'], 'https://alison.legislature.state.al.us/code-of-alabama?section=35-8A-302');
$check('a page read by its site\'s own reader needs no AI confirmation', $r['ok']);
aiExcerptEnabled(false);

echo "\nG: a learned link pattern stays within the title it was learned from\n";
$check('Maine nonprofit title', sourceCitationTitle('Me. Rev. Stat. Tit. 13-B, §602(1)') === '13-B');
$check('Maine M.R.S. form', sourceCitationTitle('33 M.R.S. § 1603-102') === '33');
$check('Delaware', sourceCitationTitle('25 Del. C. § 81-302') === '25');
$check('no title named', sourceCitationTitle('Va. Code § 55.1-1800') === '');
$t33 = 'https://legislature.maine.gov/statutes/33/title33sec{section}.html';
$check('a Title 33 pattern does not build Title 13-B links', !sourceLearnedTemplateFitsTitle($t33, '13-B M.R.S. § 602', '602'));
$check('but does build Title 33 ones', sourceLearnedTemplateFitsTitle($t33, '33 M.R.S. § 1603-102', '1603-102'));
$check('a pattern with no fixed number carries no title', sourceLearnedTemplateFitsTitle('https://alison.legislature.state.al.us/code-of-alabama?section={section}', 'Ala. Code § 35-20-4; Title 10A', '35-20-4'));
$check('a title heading the section number is in the link anyway', sourceLearnedTemplateFitsTitle('https://x.gov/t1/{section}', 'Title 10A, § 10A-3-2.06', '10A-3-2.06'));
$tTitle = 'https://legislature.maine.gov/statutes/{title}/title{title}sec{section}.html';
$check('a {title} pattern builds each title\'s own page', sourceRenderOfficialUrlTemplate($tTitle, '13-B M.R.S. § 602') === 'https://legislature.maine.gov/statutes/13-B/title13-Bsec602.html');
$check('and builds nothing for a citation that names no title', sourceRenderOfficialUrlTemplate($tTitle, 'Maine Condominium Act § 1603-102') === '');
$learned = sourceInferUrlTemplateFromPairs([
    ['citation' => '33 M.R.S. § 1603-101', 'url' => 'https://legislature.maine.gov/statutes/33/title33sec1603-101.html'],
    ['citation' => '33 M.R.S. § 1603-115', 'url' => 'https://legislature.maine.gov/statutes/33/title33sec1603-115.html'],
    ['citation' => '13-B M.R.S. § 604', 'url' => 'https://legislature.maine.gov/statutes/13-B/title13-Bsec604.html'],
]);
$check('the learner finds the title in links', $learned['template'] === $tTitle && $learned['support'] === 3, json_encode($learned));

echo "\nH: a pattern's proof can imitate any test's section number\n";
require_once 'docs_factory/utilities/url_pattern_learning.php';
$proof = urlPatternProve(['template' => $tTitle], [
    ['citation' => '13-B M.R.S. § 605'],
    ['citation' => '33 M.R.S. § 1603-102'],
], static fn(string $url, string $c): bool => !str_contains($url, '99999'), static fn(string $u): string => '');
$check('a first test with no shape to imitate does not sink the proof', $proof['passed'], json_encode($proof['reasons']));

echo "\nG: the health check searches for the official page of a disputed source only\n";
$now = time();
$dispute = static fn(string $url, string $token): array => [$url => [$token => $anchor('not_found', ['disputes_code' => true, 'page_kind' => 'summary', 'token' => $token])]];
$disputedSrc = ['citation' => 'Tenn. Code Ann. § 66-27-402', 'url' => 'https://www.tn.gov/a.pdf', 'admission_status' => 'admitted', 'excerpt_anchors' => $dispute('https://www.tn.gov/a.pdf', '66-27-402')];
$plainSecondary = ['citation' => 'Tenn. Code Ann. § 66-27-403', 'url' => 'https://law.justia.com/66-27-403', 'admission_status' => 'admitted'];
$due = officialUpgradeSearchDue([$disputedSrc, $plainSecondary], '', $now, true);
$check('a disputed source is searched for', isset($due[0]));
$check('an undisputed secondary source is left to the full search', !isset($due[1]) && isset(officialUpgradeSearchDue([$disputedSrc, $plainSecondary], '', $now)[1]));
$searched = $disputedSrc + ['official_upgrade' => ['probe_checked_at' => date('c', $now - 86400), 'probe_result' => 'none_found']];
$check('a source searched in the past year is not searched again', officialUpgradeSearchDue([$searched], '', $now, true) === []);
$miss = static fn(string $sec): array => ['citation' => 'Tenn. Code Ann. § ' . $sec, 'url' => 'https://law.justia.com/' . $sec, 'admission_status' => 'admitted', 'official_upgrade' => ['probe_checked_at' => date('c', $now - 86400), 'probe_result' => 'none_found']];
$settled = [$disputedSrc, $miss('66-27-404'), $miss('66-27-405'), $miss('66-27-406')];
$check('a state where three searches found nothing is settled for the year', officialUpgradeSearchDue($settled, '', $now, true) === []);
$check('unless a pattern builds its pages', isset(officialUpgradeSearchDue($settled, 'builder', $now, true)[0]));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
