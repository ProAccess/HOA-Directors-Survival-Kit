<?php

/**
 * Act names without the model's remarks about retrieval (regimeCleanActLabel). Twenty names in fourteen states carried
 * remarks such as "The retrieved pages give no formal short title." (2026-10-12), which then appeared in the middle of
 * the integrity report's sentences and in the statutory framing of the AI search prompts.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/migrate_act_labels.php';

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
$clean = static fn(string $s): string => regimeCleanActLabel($s)['label'];

// The three shapes, with the names as they were stored.
$check('a sentence of remark after the name (Maine)',
    $clean('Cooperative affordable housing corporations (Title 13, Chapter 85, Subchapter 2). The retrieved pages give no formal short title.') === 'Cooperative affordable housing corporations (Title 13, Chapter 85, Subchapter 2)');
$check('a longer remark that goes on to name other sources (Indiana)',
    $clean('Condominiums (Indiana Code Title 32, Article 25). The Justia code page gives no formal short title; "Indiana Condominium Act" is only a label used by law-firm and other secondary sources.') === 'Condominiums (Indiana Code Title 32, Article 25)');
$check('a remark after a semicolon (Kentucky)',
    $clean('Planned communities (KRS 381.785 to 381.801); no formal short title found, so this is the chapter description') === 'Planned communities (KRS 381.785 to 381.801)');
$check('a ", which is" remark, keeping the semicolon that is part of the name (Wisconsin)',
    $clean('Homeowners\' associations; regulation (Wis. Stat. § 710.18), which is the section heading and not a formal short title') === 'Homeowners\' associations; regulation (Wis. Stat. § 710.18)');
$check('a remark clause inside the parenthesis, keeping the citation (D.C.)',
    $clean('Condominiums (D.C. Code Title 42, Chapter 19; the chapter heading, no formal short title retrieved)') === 'Condominiums (D.C. Code Title 42, Chapter 19)');
$check('a parenthesis that is all remark disappears (Rhode Island)',
    $clean('Cooperative Housing Corporations (chapter description from the chapter index; no formal short title seen)') === 'Cooperative Housing Corporations');
$check('a quoted heading in the remark is removed with it (Hawaii)',
    $clean('Chapter 514B, Condominiums (Hawaii Revised Statutes; the chapter has a section 514B-1 titled "Short title", but its wording was not retrieved)') === 'Chapter 514B, Condominiums (Hawaii Revised Statutes)');
$check('what was removed is returned as a note', str_contains(regimeCleanActLabel('Planned communities (KRS 381.785 to 381.801); no formal short title found')['note'], 'no formal short title'));

// Names with no remark come back exactly as they were, abbreviation periods and all.
foreach ([
    'MAINE CONDOMINIUM ACT',
    'Maine Nonprofit Corporation Act',
    'South Carolina Homeowners Association Act (Title 27, Chapter 30, Article 1 of the S.C. Code of Laws)',
    'Pennsylvania Nonprofit Corporation Law (15 Pa.C.S. Chapters 51-59)',
    'Pennsylvania Uniform Condominium Act (Title 68, Part II, Subpart B. Condominiums)',
    'Condominium Law (R.I. Gen. Laws Title 34, Chapter 36.1)',
    'Maryland Non-Stock Corporation Act (Corporations and Associations Article, Title 5, Subtitle 2, as labeled by the publisher)',
    'General Cooperative Associations (Title 29, Chapter 9; other D.C. Code sections call it the District of Columbia Cooperative Association Act)',
] as $good) {
    $check('a name without remarks is untouched: ' . mb_substr($good, 0, 46), regimeCleanActLabel($good) === ['label' => $good, 'note' => ''], json_encode(regimeCleanActLabel($good)));
}
$check('a name that would be left empty is kept', regimeCleanActLabel('(no formal short title)')['label'] === '(no formal short title)');

// Every stored name: none keeps a remark once cleaned, and cleaning is stable.
$remarks = 0;
$unstable = 0;
$names = 0;
foreach (loadRegimeRegistry() as $entry) {
    foreach (['regimes', 'overlays'] as $bucket) {
        foreach ((array)($entry[$bucket] ?? []) as $node) {
            $names++;
            $once = regimeCleanActLabel((string)($node['label'] ?? ''))['label'];
            if (preg_match(REGIME_LABEL_COMMENTARY, $once)) $remarks++;
            if (regimeCleanActLabel($once)['label'] !== $once) $unstable++;
        }
    }
}
$check('no stored name keeps a remark once cleaned (' . $names . ' names)', $remarks === 0, (string)$remarks);
$check('cleaning twice changes nothing more', $unstable === 0, (string)$unstable);

// Citation ranges, for display and prompts: the stored range is parsed, so it is never rewritten.
$range = static fn(string $s): string => regimeCleanCitationPrefix($s)['text'];
$check('a remark sentence after the range is dropped (Maine)',
    $range('Title 13, §1742 to §1764 (Chapter 85, Subchapter 2). I did not retrieve the subchapter\'s first section, so the start of the range is unconfirmed.') === 'Title 13, §1742 to §1764 (Chapter 85, Subchapter 2)');
$check('a remark parenthesis is dropped and "et seq." keeps its period (Delaware)',
    $range('25 Del. C. § 81-101 et seq. (the last section number was not shown on the pages I retrieved)') === '25 Del. C. § 81-101 et seq.');
$check('a remark clause inside a parenthesis is dropped, the rest kept (Hawaii)',
    $range('HRS §414D-1 et seq. (chapter 414D; I did not retrieve the last section number)') === 'HRS §414D-1 et seq. (chapter 414D)');
$check('a remark after a semicolon is dropped (New York)',
    $range('N-PCL § 101 et seq. (Chapter 35); the last section number was not in the pages I retrieved') === 'N-PCL § 101 et seq. (Chapter 35)');
$check('a bracketed remark ends an open range (North Dakota)',
    $range('N.D.C.C. 47-04.1-01 to 47-04.1-[last section not retrieved]') === 'N.D.C.C. 47-04.1-01 et seq.');
$check('a remark sentence after a word is dropped, the sentence before it kept (Louisiana)',
    $range('R.S. 12:499.4 is confirmed as part of the act. The first and last section numbers were not retrieved.') === 'R.S. 12:499.4 is confirmed as part of the act');
foreach (['G.L. c. 157B, § 1 through the chapter\'s last section', '765 ILCS 605/1 to 605/35', 'K.S.A. 58-4601 et seq.', 'Title 33, chapter 10 (33 M.R.S. § 560 et seq.)', '33 M.R.S. §1601-101 to §1604-118'] as $good) {
    $check('a range with no remark is untouched: ' . $good, $range($good) === $good, $range($good));
}
$check('the note says what was dropped', str_contains(regimeCleanCitationPrefix('SDCL 43-15A-1 to 43-15A-29 (first section not seen directly)')['note'], 'not seen'));
$unclean = 0;
foreach (loadRegimeRegistry() as $entry) foreach (['regimes', 'overlays'] as $bucket) foreach ((array)($entry[$bucket] ?? []) as $node) {
    $t = regimeCleanCitationPrefix((string)($node['citation_prefix'] ?? ''))['text'];
    if (preg_match(REGIME_LABEL_COMMENTARY, $t) && !str_contains($t, 'confirmed as part')) $unclean++;
}
$check('no stored range keeps a remark once cleaned for display', $unclean === 0, (string)$unclean);
$check('the stored ranges themselves are not rewritten by the migration', regimeMigrateActLabels(['regimes' => [['key' => 'k', 'label' => 'Act', 'citation_prefix' => 'X § 1 et seq. (the last section was not retrieved)']]])['entry']['regimes'][0]['citation_prefix'] === 'X § 1 et seq. (the last section was not retrieved)');

// The migration keeps the original and changes only the name.
$entry = ['regimes' => [['key' => 'cooperative', 'label' => 'Cooperative housing corporations (Title 12). The retrieved pages did not show a formal short title.', 'match' => ['prefixes' => ['12:']]]], 'overlays' => []];
$result = regimeMigrateActLabels($entry);
$node = $result['entry']['regimes'][0];
$check('the migration cleans the name', $node['label'] === 'Cooperative housing corporations (Title 12)' && count($result['changed']) === 1);
$check('it keeps the original', str_contains($node['label_original'], 'The retrieved pages did not show'));
$check('it leaves the key and the match rule alone', $node['key'] === 'cooperative' && $node['match'] === ['prefixes' => ['12:']]);
$check('running it again changes nothing', regimeMigrateActLabels($result['entry'])['changed'] === []);

// A bootstrap finding whose name still carries remarks matches the act whose name is clean.
$check('a finding matches a node by name across the cleanup',
    regimeFindingMatchesNode(['type' => 'x', 'act_name' => 'Cooperative housing corporations (Title 12). The retrieved pages did not show a formal short title.'], ['key' => 'coop', 'label' => 'Cooperative housing corporations (Title 12)'], 'regimes'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
