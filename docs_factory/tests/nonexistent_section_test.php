<?php

/**
 * A citation can name a section the official code does not contain; us/nc cited 47F-4-109 and
 * 47F-3-107.2, neither of which exists. Removing one is editing law, so it needs two signals
 * and must never touch the section a citation rests on. Existence is injected here, so these
 * checks make no network requests.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $actual = '') use (&$pass, &$fail): void {
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $actual === '' ? '' : "  ({$actual})") . "\n";
    $ok ? $pass++ : $fail++;
};

echo "A: reading an official chapter index\n";
$index = sourceParseChapterIndexSections(
    '47F-3-106. Bylaws. 47F-3-107. Upkeep of planned community. 47F-3-107.1. Procedures for fines. '
        . '47F-3-108. Meetings. 47F-3-109. Quorums. 47F-3-121. Repealed by Session Laws 2005-422.',
    '47F'
);
$check('lists the sections it names', isset($index['47f-3-107.1'], $index['47f-3-108']));
$check('marks a repealed entry', ($index['47f-3-121'] ?? null) === true);
$check('does not mark a live entry', ($index['47f-3-108'] ?? null) === false);
$check('too few entries is not trusted', sourceParseChapterIndexSections('47F-3-101. A. 47F-3-102. B.', '47F') === []);

echo "\nB: deciding whether a section exists\n";
$check('a listed section exists', sourceSectionExistenceInIndex($index, '47F-3-108') === 'exists');
$check('an unlisted section is absent', sourceSectionExistenceInIndex($index, '47F-3-107.2') === 'absent');
$check('a repealed section is repealed', sourceSectionExistenceInIndex($index, '47F-3-121') === 'repealed');
$check('a subsection marker is ignored', sourceSectionExistenceInIndex($index, '47F-3-108(a)') === 'exists');
$check('an unreadable index is unknown, never absent', sourceSectionExistenceInIndex([], '47F-3-107.2') === 'unknown');

echo "\nC: removing a section from a citation\n";
$check('from the middle', sourceCitationWithoutSection('N.C. Gen. Stat. §§ 47F-3-118, 47F-4-109, 47C-3-118', '47F-4-109') === 'N.C. Gen. Stat. §§ 47F-3-118, 47C-3-118');
$check('from the end, leaving one section singular', sourceCitationWithoutSection('N.C. Gen. Stat. §§ 47F-3-107.1, 47F-3-107.2', '47F-3-107.2') === 'N.C. Gen. Stat. § 47F-3-107.1');
$check('a longer section sharing the prefix is kept', sourceCitationWithoutSection('N.C. Gen. Stat. §§ 47F-3-107.1, 47F-3-108', '47F-3-107') === 'N.C. Gen. Stat. §§ 47F-3-107.1, 47F-3-108');

echo "\nD: correcting a screened source\n";
$url = static fn(string $s): string => sourceOfficialUrlForSection('us/nc', 'N.C. Gen. Stat. § ' . $s, $s);
$fixture = static function (array $statuses) use ($url): array {
    $urls = array_map($url, array_keys($statuses));
    return [
        'citation' => 'N.C. Gen. Stat. §§ ' . implode(', ', array_keys($statuses)),
        'url' => implode('|', $urls),
        'link_url_status' => array_combine($urls, array_map(static fn($st) => ['status' => $st], array_values($statuses))),
    ];
};
$absent = static fn(string $j, string $s): string => $s === '47F-4-109' || $s === '47F-3-118' ? 'absent' : 'exists';

$s = $fixture(['47F-3-118' => 'ok', '47F-4-109' => 'not_found', '47C-3-118' => 'ok']);
$removed = sourceCorrectNonexistentCitedSections($s, 'us/nc', '2026-09-24T00:00:00-07:00', $absent);
$check('a missing secondary section is removed', array_column($removed, 'section') === ['47F-4-109']);
$check('its citation no longer names it', $s['citation'] === 'N.C. Gen. Stat. §§ 47F-3-118, 47C-3-118', $s['citation']);
$check('its page is removed from the source', !str_contains($s['url'], 'GS_47F-4-109'));
$check('the original citation is kept in the history', ($s['citation_corrections'][0]['before'] ?? '') === 'N.C. Gen. Stat. §§ 47F-3-118, 47F-4-109, 47C-3-118');

$s = $fixture(['47F-3-118' => 'ok', '47F-4-109' => 'not_found', '47C-3-118' => 'ok']);
$unknown = static fn(string $j, string $s): string => 'unknown';
$check('a 404 with an unreadable index changes nothing', sourceCorrectNonexistentCitedSections($s, 'us/nc', 'x', $unknown) === [] && str_contains($s['citation'], '47F-4-109'));

$s = $fixture(['47F-3-118' => 'not_found', '47F-4-109' => 'not_found']);
$check('with no page on that site passing, nothing is removed', sourceCorrectNonexistentCitedSections($s, 'us/nc', 'x', $absent) === []);

$s = $fixture(['47F-3-118' => 'not_found', '47C-3-118' => 'ok']);
$check('a missing primary section is never removed', sourceCorrectNonexistentCitedSections($s, 'us/nc', 'x', $absent) === [] && str_contains($s['citation'], '47F-3-118'));
$check('it is flagged for repair instead', ($s['nonexistent_sections'] ?? []) === ['47F-3-118']);

$s = $fixture(['47F-3-118' => 'ok', '47F-4-109' => 'not_found']);
$repealed = static fn(string $j, string $s): string => $s === '47F-4-109' ? 'repealed' : 'exists';
sourceCorrectNonexistentCitedSections($s, 'us/nc', 'x', $repealed);
$check('a repealed section is removed and said to be repealed', str_contains((string)($s['citation_corrections'][0]['reason'] ?? ''), 'repealed'));

$s = $fixture(['47F-3-118' => 'ok', '47F-4-109' => 'not_found']);
$exists = static fn(string $j, string $s): string => 'exists';
$check('a 404 for a section the index lists changes nothing', sourceCorrectNonexistentCitedSections($s, 'us/nc', 'x', $exists) === []);

echo "\nE: a whole-chapter page is its own index\n";
$nvPage = sourceOfficialUrlForSection('us/nv', 'NRS 116.3102', '116.3102');
$check('a Nevada chapter page is recognised as chapter-wide', sourceOfficialUrlIsChapterWide($nvPage, '116.3102'));
$check('a North Carolina section page is not', !sourceOfficialUrlIsChapterWide(sourceOfficialUrlForSection('us/nc', 'N.C. Gen. Stat. § 47F-3-118', '47F-3-118'), '47F-3-118'));
$check('the chapter of a dotted section is found', sourceSectionChapter('116.3102') === '116');
$prose = str_repeat('NRS 116.310 Rights. NRS 116.311 Duties. ', 3) . 'NRS 116.3102 Powers. The former section 116.3103 was repealed. NRS 116.3104 Transfer.';
$check('on full text, "repealed" near a number is not a repeal', sourceSectionExistenceInIndex(sourceParseChapterIndexSections($prose, '116', false), '116.3103') === 'exists');

$s = [
    'citation' => 'NRS 116.3102, 116.9999',
    'url' => $nvPage,
    'link_url_status' => [$nvPage => ['status' => 'ok']],
];
$nvAbsent = static fn(string $j, string $sec): string => $sec === '116.9999' ? 'absent' : 'exists';
sourceCorrectNonexistentCitedSections($s, 'us/nv', 'x', $nvAbsent);
$check('a section missing from a full chapter page is removed without a 404', $s['citation'] === 'NRS 116.3102', $s['citation']);
$check('the shared chapter page and its result are kept', $s['url'] === $nvPage && isset($s['link_url_status'][$nvPage]));
$check('a learned pattern is never read as an index', sourceCitedSectionExistence('us/mi', '559.999', 'MCL 559.999') === 'unknown');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
