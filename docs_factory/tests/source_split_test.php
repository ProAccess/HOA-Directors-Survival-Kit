<?php

/**
 * Splitting a bundled citation: one piece per act, each section judged on its own text, and
 * no subject forced onto a section that does not address it. Page reads and AI verdicts are
 * stubbed, so this runs free and offline; act matching uses the us/tx registry entry.
 */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_split.php';

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l -> $got\n";
    }
};

// The AI's readings of citations are the test's own, and nothing is asked of a real AI service.
$citPath = sys_get_temp_dir() . '/split_citations_' . getmypid() . '.json';
@unlink($citPath);
aiCitationTokensPath($citPath);
aiExcerptEnabled(false);

final class ScriptedSplitClient
{
    public array $prompts = [];
    public function __construct(private array $replies) {}
    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        $this->prompts[] = (string)($messages[0]['content'] ?? '');
        $reply = array_shift($this->replies);
        if ($reply === null) return ['ok' => false, 'error' => 'no scripted reply'];
        return ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => json_encode($reply)]]]];
    }
    public function resolveEffectiveModel(): string { return 'scripted'; }
}

$bundle = 'Tex. Prop. Code § 82.109 (condominium association meetings/quorum); Tex. Bus. Orgs. Code § 22.153 (nonprofit corporation quorum); see also Tex. Prop. Code ch. 209 (§§ 209.0056, 209.0058, 209.00593) for POA meeting notice, ballots, and board election procedures';

echo "A: pieces\n";
$pieces = sourceSplitPieces('us/tx', $bundle);
$cites = array_column($pieces, 'citation');
$check('one piece per act', count($pieces) === 3, json_encode($cites));
$check('each piece keeps its own code', in_array('Tex. Bus. Orgs. Code § 22.153', $cites, true), json_encode($cites));
$check('a chapter reference is not a section', !in_array('209', array_merge(...array_column($pieces, 'sections')), true), json_encode($cites));
$check('a single-act citation is not bundled', sourceSplitPieces('us/tx', 'Tex. Prop. Code §§ 209.0056, 209.0058') === [], '');

echo "\nB: plan\n";
$contains = static fn(string $url, string $citation): array => ['contains' => true, 'excerpt' => 'Text of ' . $citation];
$verdicts = [
    '82.109' => ['election/quorum' => 'yes', 'election/timeline' => 'no'],
    '22.153' => ['election/quorum' => 'no', 'election/timeline' => 'no'],
    '209.0056' => ['election/quorum' => 'no', 'election/timeline' => 'yes'],
    '209.0058' => ['election/quorum' => 'no', 'election/timeline' => 'uncertain'],
    '209.00593' => ['election/quorum' => 'no', 'election/timeline' => 'no'],
];
$matches = static function (array $topic, string $citation, string $text) use ($verdicts): array {
    preg_match('/§\s*(\S+)$/u', $citation, $m);
    return ['matches' => $verdicts[$m[1]][$topic['topic_key']] ?? 'no', 'reason' => ''];
};
$source = ['citation' => $bundle, 'url' => 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm', 'topic_keys' => ['election/quorum', 'election/timeline', 'election/inspector']];
$plan = sourceSplitPlan(null, 'us/tx', $source, $contains, $matches);
$kept = [];
foreach ($plan['kept'] as $record) $kept[$record['citation']] = array_keys($record['topics']);

$check('quorum goes only to the section about quorum', ($kept['Tex. Prop. Code § 82.109'] ?? []) === ['election/quorum'], json_encode($kept));
$check('an inconclusive check keeps the section', in_array('election/timeline', $kept['Tex. Prop. Code § 209.0058'] ?? [], true), json_encode($kept));
$check('each kept section is its own record', isset($kept['Tex. Prop. Code § 209.0056'], $kept['Tex. Prop. Code § 209.0058']), json_encode(array_keys($kept)));
$check('a section addressing nothing is dropped', !array_filter(array_keys($kept), static fn($c) => str_contains($c, '22.153') || str_contains($c, '209.00593')), json_encode($kept));
$check('a subject no section addresses is not forced onto one', !in_array('election/inspector', array_merge(...array_values($kept)), true), json_encode($kept));
$check('that subject is reported as uncovered', $plan['uncovered'] === ['election/inspector'], json_encode($plan['uncovered']));

$unread = sourceSplitPlan(null, 'us/tx', $source, static fn(string $u, string $c): array => ['contains' => false], $matches);
$check('an unreadable page confirms nothing', !$unread['verified_any'] && !$unread['kept'], json_encode($unread['kept']));

echo "\nB2: a single-act source filed under several subjects\n";
$single = ['citation' => 'Tex. Prop. Code § 209.00505 (Architectural Review Authority)', 'url' => 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm', 'topic_keys' => ['architectural/approval_authority', 'assessments/general_and_notices']];
$check('it owes a check', sourceSplitNeedsCheck('us/tx', $single), '');
$check('a one-subject source does not', !sourceSplitNeedsCheck('us/tx', ['citation' => $single['citation'], 'topic_keys' => ['architectural/approval_authority']]), '');
$check('a checked source does not', !sourceSplitNeedsCheck('us/tx', $single + ['split_checked' => ['version' => SOURCE_SPLIT_VERSION]]), '');
$fitOnly = static fn(array $t, string $c, string $x): array => ['matches' => $t['topic_key'] === 'architectural/approval_authority' ? 'yes' : 'no', 'reason' => ''];
$trim = sourceSplitPlan(null, 'us/tx', $single, $contains, $fitOnly);
$check('a subject its text does not address is dropped', !$trim['unchanged'] && $trim['uncovered'] === ['assessments/general_and_notices'], json_encode($trim['uncovered']));
$allYes = sourceSplitPlan(null, 'us/tx', $single, $contains, static fn(array $t, string $c, string $x): array => ['matches' => 'yes', 'reason' => '']);
$check('when every subject holds, the record is left alone', $allYes['unchanged'], '');

echo "\nC: a piece never merges back into the original it replaces\n";
$jKey = 'test/split';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$page = 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm';
file_put_contents($dir . '/rules.json', json_encode(['sources' => [['citation' => $bundle, 'url' => $page, 'topic_keys' => ['election/quorum']]]]));
$piece = ['citation' => 'Tex. Prop. Code § 82.109', 'url' => $page, 'confidence' => 0.8, 'coverage' => 'full', 'reasons' => []];
addAdmittedDiscoveredSource($jKey, 'system', [], $piece, 'election/quorum', [], '', [], 0);
$after = (array)(loadRulesJson($jKey, 'system')['sources'] ?? []);
$check('the piece is written as a new record', count($after) === 2 && ($after[1]['citation'] ?? '') === 'Tex. Prop. Code § 82.109', json_encode(array_column($after, 'citation')));
addAdmittedDiscoveredSource($jKey, 'system', [], $piece, 'election/quorum');
$check('without the guard the same piece would merge into the original', count((array)(loadRulesJson($jKey, 'system')['sources'] ?? [])) === 2, '');
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\nD: replaced originals are deleted only when nothing can need them\n";
$jKey = 'test/splitpurge';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$old = date('c', time() - 40 * 86400);
$recent = date('c', time() - 5 * 86400);
file_put_contents($dir . '/rules.json', json_encode(['sources' => [
    ['citation' => 'Old Bundle', 'admission_status' => 'rejected', 'admission_rejected_by' => 'auto_split', 'admission_rejected_at' => $old],
    ['citation' => 'Piece A', 'topic_keys' => ['a/one']],
    ['citation' => 'Recent Bundle', 'admission_status' => 'rejected', 'admission_rejected_by' => 'auto_split', 'admission_rejected_at' => $recent],
    ['citation' => 'Orphaned Bundle', 'admission_status' => 'rejected', 'admission_rejected_by' => 'auto_split', 'admission_rejected_at' => $old],
    ['citation' => 'Person Rejected', 'admission_status' => 'rejected', 'admission_rejected_at' => $old],
    ['citation' => 'Piece B', 'topic_keys' => ['b/one']],
]]));
$auditFile = systemBase() . '/cache/audit/0000-test-splitpurge.jsonl';
file_put_contents($auditFile, implode("\n", array_map(static fn(array $d): string => json_encode(['event' => 'sourceSplit', 'details' => $d + ['jurisdiction' => $jKey]]), [
    ['citation' => 'Old Bundle', 'added' => ['Piece A', 'Piece B']],
    ['citation' => 'Recent Bundle', 'added' => ['Piece A']],
    ['citation' => 'Orphaned Bundle', 'added' => ['Piece Gone']],
])) . "\n");
$runPath = aiChecksFile($jKey, 'system');
file_put_contents($runPath, json_encode(['records' => [
    ['record_stage' => 'evidence', 'source_index' => 0],
    ['record_stage' => 'evidence', 'source_index' => 5],
    ['record_stage' => 'synthesis', 'source_index' => null, 'sources_consulted' => [['source_index' => 0], ['source_index' => 5]]],
]]));

$would = array_column(sourceSplitPurgeReplacedOriginals($jKey, 'system', false), 'citation');
$check('only the old original whose pieces are all active qualifies', $would === ['Old Bundle'], json_encode($would));
sourceSplitPurgeReplacedOriginals($jKey, 'system', true);
$left = array_column((array)(loadRulesJson($jKey, 'system')['sources'] ?? []), 'citation');
$check('a recent, orphaned or person-rejected record is kept', $left === ['Piece A', 'Recent Bundle', 'Orphaned Bundle', 'Person Rejected', 'Piece B'], json_encode($left));
$run = json_decode((string)file_get_contents($runPath), true);
$check('evidence about the deleted source is dropped', count($run['records']) === 2, (string)count($run['records']));
$check('later positions are renumbered', ($run['records'][0]['source_index'] ?? null) === 4, json_encode($run['records'][0] ?? []));
$check('consulted-source positions are renumbered', array_column($run['records'][1]['sources_consulted'], 'source_index') === [4], json_encode($run['records'][1]['sources_consulted'] ?? []));
@unlink($auditFile);
@unlink($runPath);
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\nE: duplicate detection\n";
$check('different subsections are different provisions', sourceCitationSignature('Fla. Stat. § 720.306(9) (elections)') !== sourceCitationSignature('Fla. Stat. § 720.306(8) (remote voting)'), '');
$check('the same subsection is the same provision', sourceCitationSignature('Fla. Stat. § 720.306(9) (elections)') === sourceCitationSignature('Fla. Stat. § 720.306(9) (director elections); see also § 718.112'), '');
$jKey = 'test/dupes';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$page = 'https://www.leg.state.fl.us/statutes/0720.306.html';
file_put_contents($dir . '/rules.json', json_encode(['sources' => [
    ['citation' => 'Fla. Stat. § 720.306(9) bundle', 'url' => $page, 'admission_status' => 'rejected'],
    ['citation' => 'Fla. Stat. § 720.306(9)', 'url' => $page],
    ['citation' => 'Fla. Stat. § 720.306(9) (elections)', 'url' => $page],
]]));
$groups = sourceDuplicateConsolidationPlan($jKey, 'system')['duplicate_groups'] ?? [];
$check('a rejected source is never offered as a duplicate', count($groups) === 1 && !in_array(0, array_map(static fn($r) => is_array($r) ? (int)($r['index'] ?? -1) : (int)$r, $groups[0]['records'] ?? $groups[0]['indices'] ?? []), true), json_encode($groups));
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

$jKey = 'test/dupe_urls';
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
$sameSectionOne = 'https://alison.legislature.state.al.us/code-of-alabama?section=35-8A-302';
$sameSectionTwo = 'https://law.onecle.com/alabama/title-35/35-8A-302.html';
file_put_contents($dir . '/rules.json', json_encode(['sources' => [
    ['citation' => 'Ala. Code § 35-8A-302', 'url' => $sameSectionOne, 'topic_keys' => ['corp_structure/quasi_government'], 'notes' => 'First note'],
    ['citation' => "Ala. Code § 35-8A-302 (Powers of unit owners' association)", 'url' => $sameSectionTwo, 'topic_keys' => ['assessments/regular_assessment_procedures'], 'notes' => 'Second note'],
    ['citation' => 'Ala. Code § 35-8A-302(a)(1)', 'url' => $sameSectionOne],
    ['citation' => 'Ala. Code § 35-8A-302(a)(11)', 'url' => $sameSectionOne],
    ['citation' => 'Another Code § 35-8A-302', 'url' => $sameSectionTwo],
]]));
$plan = sourceDuplicateConsolidationPlan($jKey, 'system');
$records = $plan['duplicate_groups'][0]['records'] ?? [];
$check('same primary section with different URLs is previewed for consolidation', count($plan['duplicate_groups']) === 1 && (int)$plan['records_to_remove'] === 1 && count($records) === 2, json_encode($plan['duplicate_groups']));
$check('the preview exposes each source URL', ($records[0]['urls'][0] ?? '') === $sameSectionOne && ($records[1]['urls'][0] ?? '') === $sameSectionTwo, json_encode($records));
$merged = applySourceDuplicateConsolidation($jKey, 'system');
$after = loadRulesJson($jKey, 'system')['sources'] ?? [];
$combined = $after[0] ?? [];
$check('consolidation keeps both URLs and source details', !empty($merged['ok']) && count($after) === 4
    && ($combined['url'] ?? '') === $sameSectionOne . '|' . $sameSectionTwo
    && count($combined['consolidated_citations'] ?? []) === 2
    && count($combined['consolidated_notes'] ?? []) === 2
    && ($combined['topic_keys'] ?? []) === ['assessments/regular_assessment_procedures', 'corp_structure/quasi_government'], json_encode($combined));
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));


echo "\nMichigan's own section number is not a second section\n";
$check('MCL 559.206 (Sec. 106) is one section', sourceSplitPieces('us/mi', 'Michigan Condominium Act, 1978 PA 59, MCL 559.206 (Sec. 106), Default by co-owner; relief') === []);
$check('two real sections still split', count(sourceSplitPieces('us/mi', 'MCL 559.205; MCL 450.2541')) === 2);

echo "\nA citation with no section sign is the same provision with or without its title\n";
$keyOf = static fn(string $citation): string => sourceDuplicateConsolidationKey(['citation' => $citation, 'url' => '']);
$check('"RCW § 64.90.405" and "RCW 64.90.405" are one provision', $keyOf('RCW § 64.90.405') === $keyOf('RCW 64.90.405'), $keyOf('RCW § 64.90.405') . ' / ' . $keyOf('RCW 64.90.405'));
$check('a title after the number does not make a new provision', $keyOf('C.R.S. 7-128-401') === $keyOf('C.R.S. 7-128-401 — General standards of conduct for directors and officers'));
$check('a different section is a different provision', $keyOf('RCW 64.90.405') !== $keyOf('RCW 64.90.505'));
$check('so is a different subsection', $keyOf('AS 34.08.330(a)') !== $keyOf('AS 34.08.330(b)'));
$check('and the same number under another code', $keyOf('RCW 64.90.405') !== $keyOf('NRS 64.90.405'));

echo "\nD: each split record cites its section the way the state writes it (us/nh '§ 356', 2026-10-01)\n";
$nh = 'N.H. Rev. Stat. Ann. (RSA) 356-B:40-c — Adoption of Budgets and Special Assessments (New Hampshire Condominium Act)';
$p = sourceSplitPieces('us/nh', $nh, true);
$check('a New Hampshire section keeps its chapter: 356-B:40-c, not 356', ($p[0]['sections'] ?? []) === ['356-B:40-c'] && ($p[0]['section_citations']['356-B:40-c'] ?? '') === 'N.H. Rev. Stat. Ann § 356-B:40-c', json_encode($p));
$p = sourceSplitPieces('us/nh', 'N.H. Rev. Stat. Ann. § 356-B:45 (Liabilities for Common Expenses), New Hampshire Condominium Act', true);
$check('and 356-B:45, not 356-B', ($p[0]['sections'] ?? []) === ['356-B:45'], json_encode($p));
$ma = 'M.G.L. c. 183A, § 6 (Meetings); M.G.L. c. 180, § 6C';
$p = sourceSplitPieces('us/ma', $ma, true);
$check('a Massachusetts section is the small number, never the chapter', array_merge(...array_column($p, 'sections')) === ['6', '6C'], json_encode($p));
$check('with no AI, a citation the code cannot write is left unwritten, not written wrong', array_merge(...array_column($p, 'unwritten')) === ['6', '6C'] && !array_filter(array_column($p, 'section_citations')), json_encode($p));
$planMa = sourceSplitPlan(null, 'us/ma', ['citation' => $ma, 'url' => 'https://malegislature.gov/x', 'topic_keys' => ['meetings/notice_requirement', 'fiduciary/standard_of_care']], $contains, $matches);
$check('and the source is then left whole, with nothing kept and nothing dropped', $planMa['kept'] === [] && $planMa['dropped'] === [] && $planMa['unwritten'] === ['6', '6C'], json_encode($planMa['reason']));

echo "\nE: a written citation is kept only if it reads back as the same section, chapter and act\n";
$check('the right chapter is kept', sourceSplitCitationKeepsSection('us/ma', $ma, 'M.G.L. c. 183A, § 6', '6'));
$check('the wrong chapter is refused', !sourceSplitCitationKeepsSection('us/ma', $ma, 'M.G.L. c. 180, § 6', '6'));
$check('a chapter lost is refused', !sourceSplitCitationKeepsSection('us/ma', $ma, 'M.G.L. § 6', '6'));
$il = '765 ILCS 160/1-35 (Common Interest Community Association Act)';
$check('an Illinois section under its own act is kept', sourceSplitCitationKeepsSection('us/il', $il, '765 ILCS 160/1-35', '1-35'));
$check('under another act it is refused', !sourceSplitCitationKeepsSection('us/il', $il, '765 ILCS 605/1-35', '1-35'));
$check('with its act lost it is refused', !sourceSplitCitationKeepsSection('us/il', $il, 'ILCS § 1-35', '1-35'));
$check('a citation naming another section is refused', !sourceSplitCitationKeepsSection('us/tx', 'Tex. Prop. Code § 82.109', 'Tex. Prop. Code § 82.110', '82.109'));

echo "\nF: the AI writes the citations the code cannot, and is held to the same test\n";
aiExcerptEnabled(true);
$ai = new ScriptedSplitClient([['sections' => [['section' => '6', 'citation' => 'M.G.L. c. 183A, § 6'], ['section' => '6C', 'citation' => 'M.G.L. c. 180, § 6C']]]]);
aiExcerptClient($ai, true);
$p = sourceSplitPieces('us/ma', $ma, true, true);
$written = array_replace(...array_column($p, 'section_citations'));
$check('each Massachusetts section gets its own chapter', $written == ['6' => 'M.G.L. c. 183A, § 6', '6C' => 'M.G.L. c. 180, § 6C'], json_encode($written));
sourceSplitPieces('us/ma', $ma, true, true);
$check('the AI is asked once per citation', count($ai->prompts) === 1);
$check('nothing is asked when no split is being made', sourceSplitPieces('us/ma', 'M.G.L. c. 183A, § 10; M.G.L. c. 180, § 6A', true)[0]['unwritten'] === ['10'] && count($ai->prompts) === 1);
$wrong = new ScriptedSplitClient([['sections' => [['section' => '10', 'citation' => 'M.G.L. c. 180, § 10'], ['section' => '6A', 'citation' => 'M.G.L. § 6A']]]]);
aiExcerptClient($wrong, true);
$p = sourceSplitPieces('us/ma', 'M.G.L. c. 183A, § 10; M.G.L. c. 180, § 6A', true, true);
$check('an AI citation under the wrong chapter, or with none, is not written', array_merge(...array_column($p, 'unwritten')) === ['10', '6A'], json_encode($p));
aiExcerptEnabled(false);
aiExcerptClient(null, true);
@unlink($citPath);
@unlink($citPath . '.lock');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
