<?php

/**
 * A section printed in two dated versions (Virginia's "(Effective until January 1, 2027)" and "(Effective January 1,
 * 2027)"): the heading is recognised, the version in force today is the one read, and the two are never joined.
 * Before this, only the 29 undated sections of the Nonstock Act's full-text page were found, and § 13.1-870 (the
 * directors' standard of conduct) was not among them. Far-future dates keep the test true after 2027.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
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

echo "A: the heading\n";
foreach (
    [
        '§ 13.1-870. (Effective until January 1, 2099) General standards of conduct for directors.',
        '§ 13.1-870. (Effective January 1, 2099) General standards of conduct for directors.',
        '§ 13.1-870.1. (Effective until January 1, 2099) Limitation on liability of officers and directors; exception.',
    ] as $heading
) {
    $token = sectionHeadingTokenAt($heading, 'us/va');
    $check('opens a section: ' . substr($heading, 0, 40), str_starts_with($token, '13.1-870'), $token);
}
$check('the token is the number alone', sectionHeadingTokenAt('§ 13.1-870. (Effective until January 1, 2099) General standards.', 'us/va') === '13.1-870');
$check('an undated heading still opens its section', sectionHeadingTokenAt('§ 13.1-871. Liability for unlawful distributions.', 'us/va') === '13.1-871');
$check('a cross-reference in running text is still not a heading', sectionHeadingTokenAt('(Effective until January 1, 2099) see § 13.1-870 above', 'us/va') === '');

echo "\nB: which version is in force\n";
$now = strtotime('2026-10-11');
$check('"Effective until" a date ahead is in force', documentIngestHeadingVersion('§ 1. (Effective until January 1, 2027) Title', $now) === 'current');
$check('"Effective" a date ahead is coming', documentIngestHeadingVersion('§ 1. (Effective January 1, 2027) Title', $now) === 'future');
$check('"Effective" a date reached is in force', documentIngestHeadingVersion('§ 1. (Effective July 1, 2026) Title', $now) === 'current');
$check('"Effective until" a date passed has expired', documentIngestHeadingVersion('§ 1. (Effective until July 1, 2026) Title', $now) === 'expired');
$check('an undated heading has no version', documentIngestHeadingVersion('§ 1. Title', $now) === '');

echo "\nC: reading a page that prints both\n";
$body = static fn(string $what): string => "A. A director shall discharge his duties as a director in accordance with his good faith business judgment of the best interests of the corporation. $what";
$page = implode("\n", [
    '§ 13.1-869. Committees.',
    $body('Committee text of the undated section, long enough to be a section of its own.'),
    '§ 13.1-870. (Effective until January 1, 2099) General standards of conduct for directors.',
    $body('CURRENT version.'),
    '§ 13.1-870. (Effective January 1, 2099) General standards of conduct for directors.',
    $body('FUTURE version, with several more words added so that it is the longer of the two by a good margin indeed.'),
    '§ 13.1-871. Liability for unlawful distributions.',
    $body('Undated section after the pair.'),
]);
$sections = documentIngestSegment('us/va', $page, 'Va. Code');
$check('all three sections are found', array_keys($sections) === ['13.1-869', '13.1-870', '13.1-871'], json_encode(array_keys($sections)));
$check('the version in force is read, though the coming one is longer', str_contains($sections['13.1-870'] ?? '', 'CURRENT') && !str_contains($sections['13.1-870'] ?? '', 'FUTURE'), $sections['13.1-870'] ?? '');
$check('the text of the two is not joined', substr_count($sections['13.1-870'] ?? '', '§ 13.1-870') === 1);
$check('the section before is not given the pair', !str_contains($sections['13.1-869'] ?? '', 'CURRENT'));
$check('the section after keeps only its own text', str_contains($sections['13.1-871'] ?? '', 'Undated section after the pair') && !str_contains($sections['13.1-871'] ?? '', 'FUTURE'));

$reversed = implode("\n", [
    '§ 13.1-870. (Effective January 1, 2099) General standards of conduct for directors.',
    $body('FUTURE version, with several more words added so that it is the longer of the two by a good margin indeed.'),
    '§ 13.1-870. (Effective until January 1, 2099) General standards of conduct for directors.',
    $body('CURRENT version.'),
]);
$flipped = documentIngestSegment('us/va', $reversed, 'Va. Code');
$check('the order they are printed in does not matter', str_contains($flipped['13.1-870'] ?? '', 'CURRENT') && !str_contains($flipped['13.1-870'] ?? '', 'FUTURE'), $flipped['13.1-870'] ?? '');

$onlyComing = documentIngestSegment('us/va', implode("\n", ['§ 13.1-880. (Effective January 1, 2099) A new section.', $body('Only version there is.')]), 'Va. Code');
$check('a section that exists only in a coming version is still read', isset($onlyComing['13.1-880']));

$expired = documentIngestSegment('us/va', implode("\n", [
    '§ 13.1-881. (Effective until January 1, 2001) Old wording.', $body('EXPIRED version, longer by far, with many extra words so that length alone would have chosen it over the other one.'),
    '§ 13.1-881. (Effective January 1, 2001) Old wording.', $body('CURRENT version.'),
]), 'Va. Code');
$check('an expired version loses to the one in force', str_contains($expired['13.1-881'] ?? '', 'CURRENT') && !str_contains($expired['13.1-881'] ?? '', 'EXPIRED'), $expired['13.1-881'] ?? '');

$repeated = documentIngestSegment('us/va', implode("\n", [
    '§ 13.1-871. Liability.', 'Contents entry.',
    '§ 13.1-871. Liability.', $body('The real heading, with the long body.'),
]), 'Va. Code');
$check('undated repeats still keep the longest body', str_contains($repeated['13.1-871'] ?? '', 'real heading'));

echo "\nD: re-reading a recorded document\n";
$recorded = ['reread' => true, 'sections' => ['13.1-871' => ['heading' => 'x', 'text_hash' => sectionIndexTextHash('old'), 'words' => 1, 'examined' => ['quorum'], 'topics' => []]]];
$merged = sectionIndexMergeDocument($recorded, ['13.1-871' => 'old', '13.1-870' => 'new section'], 'Va. Code', date('c'));
$check('the re-read flag is cleared once the document is read', !isset($merged['reread']));
$check('what was judged is kept and the new section is added unexamined', ($merged['sections']['13.1-871']['examined'] ?? []) === ['quorum'] && ($merged['sections']['13.1-870']['examined'] ?? null) === []);
$check('so the document still owes the new section', sectionIndexOwesWork($merged, ['quorum'], []));

echo "\nE: the page check finds a dated heading, and an old refusal is made again\n";
$dated = "Chapter 10\n§ 13.1-870. (Effective until January 1, 2099) General standards of conduct for directors.\nA. A director shall discharge his duties.";
$check('the cited section\'s heading is found when a date note follows the number', (bool)preg_match(citedSectionHeadingRegex('13.1-870', true, 'us/va'), $dated));
$check('and still not a different number that shares its start', !preg_match(citedSectionHeadingRegex('13.1-87', true, 'us/va'), $dated));
$check('both heading tests share one tail', str_contains(citedSectionHeadingRegex('13.1-870', true, 'us/va'), sectionHeadingTailPattern()));
$check('an undated heading still matches', (bool)preg_match(citedSectionHeadingRegex('13.1-871', true, 'us/va'), "§ 13.1-871. Liability for unlawful distributions.\nText"));
$stamp = static fn(array $page): array => ['page' => $page + ['contains' => false, 'checked_at' => date('c')]];
$located = 'The cited section does not appear on this page as a locatable section heading.';
$check('a "not locatable" refusal by the current check stands', sectionIndexRefusalStands($stamp(['reason' => $located, 'v' => SECTION_INDEX_PAGE_CHECK_VERSION])));
$check('one made by an older check does not, so the section is looked for again', !sectionIndexRefusalStands($stamp(['reason' => $located])));
$check('a repealed section stays refused whatever made the verdict', sectionIndexRefusalStands($stamp(['reason' => 'The official page shows this section as repealed.'])));
$check('a heading-only refusal stays refused', sectionIndexRefusalStands($stamp(['reason' => PAGE_CHECK_HEADING_ONLY_REASON . ', so there is nothing to rely on.'])));
$check('an old refusal does not stand after its 30 days either', !sectionIndexRefusalStands(['page' => ['contains' => false, 'reason' => 'repealed', 'checked_at' => date('c', strtotime('-40 days'))]]));
$check('a section that verified is not a refusal', !sectionIndexRefusalStands(['page' => ['contains' => true, 'checked_at' => date('c')]]));
$oldRefused = ['sections' => ['13.1-870' => ['heading' => 'x', 'text_hash' => 'h', 'words' => 90, 'examined' => [], 'topics' => [], 'page' => ['contains' => false, 'reason' => $located, 'checked_at' => date('c')]]]];
$check('so a section refused by the old check is owed again', sectionIndexUnexamined($oldRefused, ['quorum']) !== []);
$oldRefused['sections']['13.1-870']['page']['v'] = SECTION_INDEX_PAGE_CHECK_VERSION;
$check('and not once the current check has refused it', sectionIndexUnexamined($oldRefused, ['quorum']) === []);

echo "\nF: a page that read as nothing is looked at again\n";
$empty = ['read_at' => date('c'), 'sections' => [], 'too_few' => 0];
$readSince = ['sections' => ['1' => ['examined' => ['quorum'], 'topics' => [], 'words' => 80, 'read_by' => 2]], 'too_few' => 0, 'read_at' => date('c')];
$check('a record that holds sections was read successfully, whatever "too_few" an earlier reading left in it', !sectionIndexOwesWork($readSince, ['quorum'], []));
$merged = sectionIndexMergeDocument(['too_few' => 0, 'sections' => []], ['13.1-871' => 'text of the section'], 'Va. Code', date('c'));
$check('reading it again clears the old marker', !array_key_exists('too_few', $merged));
$check('a record that found 0 sections, by the older reader, owes a reading', sectionIndexOwesWork($empty, ['quorum'], []));
$check('one that found 3 does too, as before', sectionIndexOwesWork(['too_few' => 3] + $empty, ['quorum'], []));
$check('read by the current reader and recently, it waits', !sectionIndexOwesWork(['reader' => SECTION_INDEX_READER_VERSION, 'contents_checked' => true] + $empty, ['quorum'], []));
$check('after a year it is looked at again', sectionIndexOwesWork(['reader' => SECTION_INDEX_READER_VERSION, 'contents_checked' => true, 'read_at' => date('c', strtotime('-400 days'))] + $empty, ['quorum'], []));
$allJudged = ['sections' => ['1' => ['examined' => ['quorum'], 'topics' => [], 'words' => 80, 'read_by' => 2]]];
$check('an ordinary fully-judged record is unaffected', !sectionIndexOwesWork($allJudged, ['quorum'], []));
$check('a heading list recorded with 0 does not owe within its year', !sectionIndexOwesWork(['heading_only' => true, 'reader' => SECTION_INDEX_READER_VERSION, 'contents_checked' => true] + $empty, ['quorum'], []));

echo "\nG: a code publisher's heading (onecle.com: \"Georgia Code § 44-3-76 - Title\")\n";
$onecle = 'Georgia Code § 44-3-76 - Compliance With Condominium Instruments, Rules, and Regulations; Means of Enforcement';
$check('the section it opens is read from the heading', sectionHeadingTokenAt($onecle, 'us/ga') === '44-3-76', sectionHeadingTokenAt($onecle, 'us/ga'));
$check('the page check finds the cited section by it', (bool)preg_match(citedSectionHeadingRegex('44-3-76', true, 'us/ga'), "Header\n" . $onecle . "\nText of the section."));
$check('a different number does not match it', !preg_match(citedSectionHeadingRegex('44-3-7', true, 'us/ga'), $onecle));
$check('a dash and a title without the publisher prefix is a heading too', sectionHeadingTokenAt('§ 44-3-76 - Compliance With Instruments', 'us/ga') === '44-3-76');
$check('a sentence citing the section is not a heading', sectionHeadingTokenAt('Georgia Code § 44-3-76 provides that the association shall act.', 'us/ga') === '');
$check('a dash then lowercase text is not a heading', sectionHeadingTokenAt('§ 44-3-76 - see also the rules above', 'us/ga') === '');
$check('three capitalised words before "Code" are not a publisher prefix', sectionHeadingTokenAt('The Georgia State Code § 44-3-76 - Compliance With', 'us/ga') === '');
$check('the shared tail and prefix are what both tests use', str_contains(citedSectionHeadingRegex('1-2', true, ''), sectionHeadingTailPattern()) && str_contains(citedSectionHeadingRegex('1-2', true, ''), sectionHeadingPublisherPrefixPattern()));
$check('the page-check version moved on so old "not locatable" refusals are made again', SECTION_INDEX_PAGE_CHECK_VERSION >= 3);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
