<?php

/**
 * Reading a whole statute document: segmentation, the address guard, and the read loop with the
 * AI replaced by stubs. No network and no writes.
 *
 * Indiana's homeowners act is one PDF whose text repeats each section number in a contents list
 * and a running header before the real heading, and its headings carry the "IC" designation that
 * section anchoring did not recognize until 2026-10-01 (it anchored the contents list instead).
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/document_ingest.php';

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

$text = implode("\n", [
    'Chapter 3. Homeowners Associations',
    '32-25.5-3-1',
    '32-25.5-3-2',
    'IC 32-25.5-3-1',
    'Roster of members',
    'Sec. 1. (a) A homeowners association shall maintain a current roster of all members of the association and the mailing address of each member, and shall make it available on request.',
    'IC 32-25.5-3-2',
    'Indiana Code 2017',
    'Special meetings',
    'Sec. 2. (a) A board shall hold a special meeting of the members if members holding at least ten percent of the votes request it in writing, and shall give notice of it.',
    'IC 32-25.5-3-2. (4) A violation of this section has occurred.',
    'IC 32-21-1-1',
    'Sec. 1. A conveyance of land must be in writing, signed by the person conveying it, and acknowledged before an officer authorized to take acknowledgments.',
]);

echo "A: segmentation keeps the real section text\n";
$sections = documentIngestSegment('us/in', $text, 'Ind. Code');
$check('both act sections found', array_keys($sections) === ['32-25.5-3-1', '32-25.5-3-2'], json_encode(array_keys($sections)));
$check('the contents entries are not taken as the section', str_contains($sections['32-25.5-3-1'] ?? '', 'current roster'), (string)($sections['32-25.5-3-1'] ?? ''));
$check('a wrapped cross-reference does not replace the real heading', str_contains($sections['32-25.5-3-2'] ?? '', 'special meeting'), (string)($sections['32-25.5-3-2'] ?? ''));
$check('a section outside every recorded act is skipped', !isset($sections['32-21-1-1']));
$check('anchoring recognizes the IC designation', sectionHeadingTokenAt('IC 32-25.5-3-3') === '32-25.5-3-3', sectionHeadingTokenAt('IC 32-25.5-3-3'));

echo "\nB: only public web addresses may be typed in\n";
foreach (['http://127.0.0.1/x.pdf', 'http://10.0.0.5/x.pdf', 'http://192.168.1.1/', 'file:///etc/passwd', 'ftp://example.com/x.pdf', 'http://localhost/'] as $url) {
    $check("refused: $url", !documentIngestUrlAllowed($url));
}
$check('allowed: a public address', documentIngestUrlAllowed('https://8.8.8.8/x.pdf'));

echo "\nC: only a confirmed pairing counts, and a section the page check refuses is not read\n";
$classify = static fn(string $citation, string $t, array $topics): array => ['topics' => ['meetings/notice_requirement' => 'notice of special meetings', 'records/member_access' => 'roster'], 'failed' => false];
$confirm = static fn(array $topic, string $citation, string $t): array => ['matches' => $topic['topic_key'] === 'meetings/notice_requirement' && str_contains($t, 'special meeting') ? 'yes' : 'no', 'reason' => 'stub'];
$contains = static fn(string $citation): array => ['contains' => true, 'excerpt' => ''];
$definitions = ['meetings/notice_requirement' => ['topic_key' => 'meetings/notice_requirement', 'description' => ''], 'records/member_access' => ['topic_key' => 'records/member_access', 'description' => '']];
$wanted = array_keys($definitions);
$fresh = sectionIndexMergeDocument([], $sections, 'Ind. Code', '2026-10-01T00:00:00-07:00');
$plan = documentIngestJudge($fresh, $sections, $definitions, $wanted, 'Ind. Code', $classify, $confirm, $contains);
$yes = array_keys(array_filter($plan['doc']['sections'], static fn(array $s): bool => ($s['topics']['meetings/notice_requirement']['verdict'] ?? '') === 'yes'));
$check('one pairing confirmed', $plan['confirmed'] === 1 && count($yes) === 1, json_encode($yes));
$check('it is the special-meetings section', $yes === ['32-25.5-3-2'], json_encode($yes));
$refused = documentIngestJudge($fresh, $sections, $definitions, $wanted, 'Ind. Code', $classify, $confirm, static fn(string $c): array => ['contains' => false, 'reason' => 'repealed']);
$check('refused sections are reported, not read', $refused['sections_read'] === 0 && count($refused['not_on_page']) === 2 && !$refused['confirmed'], json_encode($refused['not_on_page']));
$down = documentIngestJudge($fresh, $sections, $definitions, $wanted, 'Ind. Code', static fn(): array => ['topics' => [], 'failed' => true], $confirm, $contains);
$check('an unreachable AI stops at the first section', $down['unavailable'] === true && $down['sections_read'] === 0 && $down['ai_failures'] === 1, json_encode($down['ai_failures']));

echo "\nD: judgments are kept, so nothing is paid for twice\n";
$calls = ['classify' => 0, 'confirm' => 0];
$countingClassify = static function (string $c, string $t, array $topics) use (&$calls, $classify): array { $calls['classify']++; return $classify($c, $t, $topics); };
$countingConfirm = static function (array $topic, string $c, string $t) use (&$calls, $confirm): array { $calls['confirm']++; return $confirm($topic, $c, $t); };
$first = documentIngestJudge($fresh, $sections, $definitions, $wanted, 'Ind. Code', $countingClassify, $countingConfirm, $contains);
$check('first read: one reading per section, one confirmation per proposal', $calls === ['classify' => 2, 'confirm' => 4], json_encode($calls));
$calls = ['classify' => 0, 'confirm' => 0];
$again = documentIngestJudge($first['doc'], $sections, $definitions, $wanted, 'Ind. Code', $countingClassify, $countingConfirm, $contains);
$check('second read of the same text costs nothing', $calls === ['classify' => 0, 'confirm' => 0], json_encode($calls));
$check('a confirmed pairing awaiting admission still owes work', sectionIndexOwesWork($first['doc'], array_keys($definitions), $wanted) === true);
$admitted = $first['doc'];
$admitted['sections']['32-25.5-3-2']['topics']['meetings/notice_requirement']['admission'] = ['ok' => true, 'at' => date('c')];
$check('a document with nothing owed is not read again', sectionIndexOwesWork($admitted, array_keys($definitions), $wanted) === false);

$more = $definitions + ['finance/audit' => ['topic_key' => 'finance/audit', 'description' => '']];
$calls = ['classify' => 0, 'confirm' => 0];
$added = documentIngestJudge($first['doc'], $sections, $more, array_keys($more), 'Ind. Code', $countingClassify, $countingConfirm, $contains);
$check('a new subject costs one reading per section, and re-confirms nothing already answered', $calls['classify'] === 2 && $calls['confirm'] === 0, json_encode($calls));
$check('a new subject makes the document owe work', sectionIndexOwesWork($first['doc'], array_keys($more), array_keys($more)) === true);

$changed = $sections;
$changed['32-25.5-3-2'] .= ' The notice must also be posted.';
$merged = sectionIndexMergeDocument($first['doc'], $changed, 'Ind. Code', '2026-11-01T00:00:00-07:00');
$check('a section whose text changed loses its judgments', $merged['sections']['32-25.5-3-2']['examined'] === [] && isset($merged['sections']['32-25.5-3-2']['changed_at']));
$check('a section whose text did not change keeps them', $merged['sections']['32-25.5-3-1']['examined'] === $first['doc']['sections']['32-25.5-3-1']['examined'] && $merged['sections']['32-25.5-3-1']['examined'] !== []);
$gone = sectionIndexMergeDocument($first['doc'], ['32-25.5-3-1' => $sections['32-25.5-3-1']], 'Ind. Code', '2026-11-01T00:00:00-07:00');
$check('a section the document stops carrying is marked missing, not deleted', isset($gone['sections']['32-25.5-3-2']['missing_since']) && !isset(sectionIndexLiveSections($gone)['32-25.5-3-2']));

echo "\nE: the index answers what it knows\n";
$index = ['documents' => ['u' => $first['doc']]];
$coverage = sectionIndexCoverage($index, ['meetings/notice_requirement', 'records/member_access', 'finance/audit']);
$check('a confirmed subject is covered', $coverage['meetings/notice_requirement'] === 'covered', json_encode($coverage));
$check('a subject judged everywhere and found nowhere is not addressed', $coverage['records/member_access'] === 'not_addressed', json_encode($coverage));
$check('a subject never judged is unexamined', $coverage['finance/audit'] === 'unexamined', json_encode($coverage));
$check('the admission owed lists only confirmed, unsettled pairings', array_column(sectionIndexAdmissionOwed($first['doc'], $wanted), 'section') === ['32-25.5-3-2']);
$settled = $first['doc'];
$settled['sections']['32-25.5-3-2']['topics']['meetings/notice_requirement']['admission'] = ['ok' => true, 'at' => date('c')];
$check('an admitted pairing is no longer owed', sectionIndexAdmissionOwed($settled, $wanted) === []);
$failedNow = $first['doc'];
$failedNow['sections']['32-25.5-3-2']['topics']['meetings/notice_requirement']['admission'] = ['ok' => false, 'at' => date('c'), 'reason' => 'x'];
$check('a failed admission waits before it is tried again', sectionIndexAdmissionOwed($failedNow, $wanted) === []);
$failedOld = $first['doc'];
$failedOld['sections']['32-25.5-3-2']['topics']['meetings/notice_requirement']['admission'] = ['ok' => false, 'at' => date('c', time() - 40 * 86400), 'reason' => 'x'];
$check('and is tried again after the wait', count(sectionIndexAdmissionOwed($failedOld, $wanted)) === 1);

$small = ['read_at' => date('c'), 'designation' => 'RCW', 'sections' => [], 'too_few' => 1];
$check('a contents page with too few sections owes nothing at first', sectionIndexOwesWork($small, ['a/b'], ['a/b']) === false);
$check('and is looked at again after a year', sectionIndexOwesWork(['read_at' => date('c', time() - 400 * 86400)] + $small, ['a/b'], ['a/b']) === true);

echo "\nF2: a section already judged in another document is not judged again\n";
$mirror = sectionIndexMergeDocument([], $sections, 'Ind. Code', '2026-10-01T00:00:00-07:00');
$idx = ['documents' => ['official' => $first['doc'], 'mirror' => $mirror]];
$elsewhere = sectionIndexJudgedElsewhere($idx, 'mirror', array_keys($definitions));
$check('sections the official copy judged are known to the mirror', array_keys($elsewhere) === ['32-25.5-3-1', '32-25.5-3-2'], json_encode(array_keys($elsewhere)));
$check('a document is not its own other copy', sectionIndexJudgedElsewhere($idx, 'official', array_keys($definitions)) === []);
$check('a section judged against fewer subjects than now is not known', sectionIndexJudgedElsewhere($idx, 'mirror', array_keys($more)) === []);
$check('a citation names the act when the designation does', documentIngestCitation('765 ILCS 160/', '1-35') === '765 ILCS 160/1-35' && documentIngestCitation('Ind. Code', '32-25.5-3-3') === 'Ind. Code § 32-25.5-3-3');

echo "\nF5: adjacent confirmed sections are admitted as one run\n";
$all = ['14-3-850', '14-3-851', '14-3-852', '14-3-853', '14-3-854', '14-3-855', '14-3-856', '14-3-857', '14-3-858', '14-3-859', '14-3-861', '14-3-862', '14-3-863', '14-3-865', '14-3-870', '14-4-101', '14-4-102'];
$owed = array_fill_keys(['14-3-851', '14-3-852', '14-3-853', '14-3-854', '14-3-855', '14-3-856', '14-3-857', '14-3-858', '14-3-859', '14-3-861', '14-3-862', '14-3-863', '14-3-865', '14-3-870', '14-4-101'], true);
$units = sectionIndexRuns($all, $owed, 3);
$check('a run of nine is one unit', $units[0] === ['14-3-851', '14-3-852', '14-3-853', '14-3-854', '14-3-855', '14-3-856', '14-3-857', '14-3-858', '14-3-859'], json_encode($units[0]));
$check('a gap in numbering (860 absent) ends a run, so a range never names a section the document lacks', $units[1] === ['14-3-861', '14-3-862', '14-3-863'] && in_array(['14-3-865'], $units, true), json_encode($units));
$check('a section far from the rest stands alone', in_array(['14-3-870'], $units, true), json_encode($units));
$check('a different chapter does not join the run', in_array(['14-4-101'], $units, true), json_encode($units));
$broken = sectionIndexRuns(['1-1', '1-2', '1-3', '1-4', '1-5'], array_fill_keys(['1-1', '1-2', '1-4', '1-5'], true), 3);
$check('a section in between that is not owed breaks the run, and two are not a run', $broken === [['1-1'], ['1-2'], ['1-4'], ['1-5']], json_encode($broken));
$check('sections sort by number, not by text', sectionIndexRuns(['2-9', '2-10', '2-11'], array_fill_keys(['2-9', '2-10', '2-11'], true), 3) === [['2-9', '2-10', '2-11']]);
$check('a lettered section follows its number', sectionIndexRuns(['81-308', '81-308A', '81-309'], array_fill_keys(['81-308', '81-308A', '81-309'], true), 3) === [['81-308', '81-308A', '81-309']]);
$check('a range is a different source from its first section', sourceCitationSignature('O.C.G.A. §§ 14-3-851 to 14-3-859') !== sourceCitationSignature('O.C.G.A. § 14-3-851') && sourceDuplicateGroupKey(['citation' => 'O.C.G.A. §§ 14-3-851 to 14-3-859', 'url' => 'https://x.gov/a.pdf']) !== sourceDuplicateGroupKey(['citation' => 'O.C.G.A. § 14-3-851', 'url' => 'https://x.gov/a.pdf']));
$check('but the same range twice is the same source', sourceCitationSignature('O.C.G.A. §§ 14-3-851 to 14-3-859') === sourceCitationSignature('O.C.G.A. §§ 14-3-851 through 14-3-859'));
$check('a run is cited as a range', documentIngestRunCitation('O.C.G.A.', '14-3-851', '14-3-859') === 'O.C.G.A. §§ 14-3-851 to 14-3-859' && documentIngestRunCitation('765 ILCS 160/', '1-30', '1-35') === '765 ILCS 160/1-30 to 1-35');
$check('the range names its two end sections to the page check', extractCitedSectionTokens('O.C.G.A. §§ 14-3-851 to 14-3-859') === ['14-3-851', '14-3-859'], json_encode(extractCitedSectionTokens('O.C.G.A. §§ 14-3-851 to 14-3-859')));

echo "\nF3: a document that names its own act is filed under it\n";
$condo = "Sec. 9.1. Liability. (765 ILCS 605/9.1)\nText.\nSec. 18. Budget. (765 ILCS 605/18)\nText. See also (765 ILCS 605/4) and (765 ILCS 160/1-5).";
$check('the most-named act wins over what citing sources say', documentIngestDesignation('us/il', 'system', 'https://example.invalid/none', $condo) === '765 ILCS 605/', documentIngestDesignation('us/il', 'system', 'https://example.invalid/none', $condo));
$check('a tie is not decided from the text', documentIngestDesignation('us/il', 'system', 'https://example.invalid/none', "(765 ILCS 605/1) (765 ILCS 160/1-5)") !== '765 ILCS 605/');

echo "\nF4: where one state has several titles, the sections a document carries decide its designation\n";
$title33 = "§1603-108. Meetings\nBody text of the section goes here for the test.\n§1603-102. Powers\nMore body text of the section goes here.";
$check('Maine Title 33 sections are filed as 33 M.R.S., not Title 13-B', str_starts_with(documentIngestDesignation('us/me', 'system', 'https://example.invalid/none', $title33), '33 M.R.S'), documentIngestDesignation('us/me', 'system', 'https://example.invalid/none', $title33));

echo "\nF6: the classification request shares what stays the same\n";
$subjectsFixture = [['topic_key' => 'meetings/notice_requirement', 'description' => 'Notice of meetings'], ['topic_key' => 'election/quorum', 'description' => 'Quorum']];
$a = documentIngestClassifyMessages('Ind. Code § 32-25.5-3-1', 'First section text about a roster.', $subjectsFixture);
$b = documentIngestClassifyMessages('Ind. Code § 32-25.5-3-2', 'Second section text about special meetings.', $subjectsFixture);
$check('the subjects block carries the cache marker', ($a[0]['content'][0]['cache_control']['type'] ?? '') === 'ephemeral');
$check('it is word for word the same for two different sections', $a[0]['content'][0] === $b[0]['content'][0]);
$check('it holds no part of the section', !str_contains($a[0]['content'][0]['text'], 'roster') && !str_contains($a[0]['content'][0]['text'], '32-25.5-3-1'));
$check('the section block comes last and is not marked', str_contains($a[0]['content'][1]['text'], 'roster') && !isset($a[0]['content'][1]['cache_control']));
$check('a different set of subjects is a different prefix', documentIngestClassifyMessages('x', 'y', [$subjectsFixture[0]])[0]['content'][0]['text'] !== $a[0]['content'][0]['text']);
$usage = aiResultUsage(['response' => ['usage' => ['input_tokens' => 500, 'output_tokens' => 100, 'cache_read_input_tokens' => 1000, 'cache_creation_input_tokens' => 0]]]);
$check('cache reads cost a tenth of an input token in the billed total', $usage['input_tokens'] === 600 && $usage['cache_read_tokens'] === 1000, json_encode($usage));
$usage = aiResultUsage(['response' => ['usage' => ['input_tokens' => 500, 'output_tokens' => 100, 'cache_creation_input_tokens' => 1000]]]);
$check('cache writes cost a quarter more', $usage['input_tokens'] === 1750 && $usage['cache_write_tokens'] === 1000, json_encode($usage));
$check('a call that used no cache is unchanged', aiResultUsage(['response' => ['usage' => ['input_tokens' => 700, 'output_tokens' => 50]]])['input_tokens'] === 700);

echo "\nF: the index is stored beside the rules, atomically\n";
$jKey = 'test/section-index-' . getmypid();
documentIngestSaveIndex($jKey, 'system', 'https://example.gov/act.pdf', $first['doc']);
$loaded = sectionIndexLoad($jKey, 'system');
$check('a saved document loads back', ($loaded['documents']['https://example.gov/act.pdf']['sections']['32-25.5-3-2']['topics']['meetings/notice_requirement']['verdict'] ?? '') === 'yes');
$dir = dirname(sectionIndexPath($jKey, 'system'));
array_map('unlink', glob($dir . '/*') ?: []);
@rmdir($dir);
@rmdir(dirname($dir));
$check('nothing is left of the scratch index', !is_dir($dir));

echo "\nG: candidate documents are pages, not anchors, and never archives\n";
$jKey = 'test/ingest-candidates-' . getmypid();
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction' => $jKey, 'sources' => [
    ['citation' => 'NRS 116.3103', 'url' => 'https://x.gov/NRS-116.html#NRS116Sec3103'],
    ['citation' => 'NRS 116.3115', 'url' => 'https://x.gov/NRS-116.html#NRS116Sec3115|https://x.gov/NRS-116.html'],
    ['citation' => 'NRS 116.4109', 'url' => 'https://x.gov/NRS-116.html#NRS116Sec4109'],
    ['citation' => 'ORS 94.640', 'url' => 'https://x.gov/archive/2003ors094.pdf'],
    ['citation' => 'ORS 94.650', 'url' => 'https://x.gov/ors094.html'],
    ['citation' => 'CRS 7-121-101', 'url' => 'https://y.gov/olls/crs2015-title-07.pdf'],
    ['citation' => 'CRS 7-121-102', 'url' => 'https://y.gov/olls/crs2024-title-07.pdf'],
    ['citation' => 'NRS 116.5', 'url' => 'https://X.gov/NRS-116.html'],
]]));
$found = documentIngestCandidates($jKey, 'system');
$byUrl = array_column($found, 'sources', 'url');
$check('anchors on one page are one document, and a different letter case is the same page', isset($byUrl['https://x.gov/NRS-116.html']) && count(array_filter(array_keys($byUrl), static fn($u) => stripos($u, 'nrs-116') !== false)) === 1, json_encode($found));
$check('it is counted once per citing source, not once per link', ($byUrl['https://x.gov/NRS-116.html'] ?? 0) === 4, json_encode($found));
$check('of one page under several years, only the newest is read', isset($byUrl['https://y.gov/olls/crs2024-title-07.pdf']) && !isset($byUrl['https://y.gov/olls/crs2015-title-07.pdf']), json_encode($found));
$check('an archived PDF is not a candidate', !in_array('https://x.gov/archive/2003ors094.pdf', array_column($found, 'url'), true));
array_map('unlink', glob($dir . '/*') ?: []);
@rmdir($dir);
@rmdir(dirname($dir));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
