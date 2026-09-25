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

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
