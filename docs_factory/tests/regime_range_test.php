<?php

/**
 * Hyphenated statute ranges ("47-200 to 47-295") and act identity. The old numeric parser read
 * Connecticut's range as 47-200 and South Carolina's as 27-31, so neither state's own citations
 * matched its declared act, and differently-decorated names wrote one act as two regimes.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/regime_registry.php';

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok) use (&$pass, &$fail): void {
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . "\n";
    $ok ? $pass++ : $fail++;
};

echo "A: parsing citation ranges\n";
$check('CT hyphenated "to" range', regimeParseCitationRange('Conn. Gen. Stat. §§ 47-200 to 47-295') === ['min' => '47-200', 'max' => '47-295']);
$check('SC three-part "through" range', regimeParseCitationRange('S.C. Code Ann. §§ 27-31-10 through 27-31-550 (Title 27, Chapter 31)') === ['min' => '27-31-10', 'max' => '27-31-550']);
$check('GA range', regimeParseCitationRange('O.C.G.A. §§ 44-3-70 through 44-3-117') === ['min' => '44-3-70', 'max' => '44-3-117']);
$check('et seq. is not a range', regimeParseCitationRange('Conn. Gen. Stat. § 47-200 et seq.') === null);
$check('flat numeric range unchanged', regimeParseCitationRange('California Civil Code §§ 4000–6150') === ['min' => 4000.0, 'max' => 6150.0]);
$check('dotted numeric range unchanged', regimeParseCitationRange('MCL 559.101 - 559.276') === ['min' => 559.101, 'max' => 559.276]);

echo "\nB: sections inside ranges\n";
$ct = ['min' => '47-200', 'max' => '47-295'];
$check('47-257 is in CIOA', regimeSectionInRange('47-257', $ct));
$check('47-261e is in CIOA', regimeSectionInRange('47-261e', $ct));
$check('47-222(c) is in CIOA', regimeSectionInRange('47-222(c)', $ct));
$check('47-20 is not in CIOA', !regimeSectionInRange('47-20', $ct));
$check('47-296 is not in CIOA', !regimeSectionInRange('47-296', $ct));
$nonstock = ['min' => '33-1000', 'max' => '33-1290'];
$check('33-1104 is in the Nonstock Act', regimeSectionInRange('33-1104', $nonstock));
$check('33-600 is not in the Nonstock Act', !regimeSectionInRange('33-600', $nonstock));
$check('a hyphenated section never falls in a numeric range', !regimeSectionInRange('47F-3-102', ['min' => 47, 'max' => 200]));
$check('a numeric section still falls in a numeric range', regimeSectionInRange('4765(a)(4)', ['min' => 4000, 'max' => 6150]));

echo "\nC: act identity\n";
$check('decorated CT act names match', regimeActNameKey('Common Interest Ownership Act (Connecticut General Statutes Chapter 828)', 'Connecticut') === regimeActNameKey('Common Interest Ownership Act', 'Connecticut'));
$check('a leading state name is ignored', regimeActNameKey('South Carolina Homeowners Association Act', 'South Carolina') === 'homeowners association act');
$check('CT probe ranges overlap', regimeRangesOverlap($ct, ['min' => '47-200', 'max' => '47-293']));
$check('GA condominium and POA ranges do not overlap', !regimeRangesOverlap(['min' => '44-3-70', 'max' => '44-3-117'], ['min' => '44-3-220', 'max' => '44-3-235']));
$check('ranges in different chapters do not overlap', !regimeRangesOverlap(['min' => '27-31-10', 'max' => '27-31-550'], ['min' => '27-30-110', 'max' => '27-30-170']));
$check('a malformed range is rejected', !regimeRangeIsValid(['min' => '47-295', 'max' => '47-200']));

echo "\nD: the declared registry\n";
$check('GA condominium section is filed under the Condominium Act only', matchDeclaredRegimes('us/ga', 'O.C.G.A. § 44-3-80') === ['condominium']);
$check('GA POA section is filed under the POA Act only', matchDeclaredRegimes('us/ga', 'O.C.G.A. § 44-3-225') === ['planned_community']);
$check('GA still declares two acts', count(declaredRegimes('us/ga')) === 2);
$check('CT declares one act', count(declaredRegimes('us/ct')) === 1);
$check('CT CIOA citation matches it', matchDeclaredRegimes('us/ct', 'Conn. Gen. Stat. § 47-257') === ['common_interest']);
$check('CT nonstock citation matches the overlay', matchDeclaredRegimes('us/ct', 'Conn. Gen. Stat. § 33-1104') === ['nonprofit_corp']);
$check('CT stock-corporation section matches nothing', matchDeclaredRegimes('us/ct', 'Conn. Gen. Stat. § 33-600') === []);
$check('SC condominium citation matches its act', matchDeclaredRegimes('us/sc', 'S.C. Code Ann. § 27-31-100') === ['condominium']);

echo "\nD2: codes that reuse section numbers\n";
$check('CA Civil Code section in the Davis-Stirling range is Davis-Stirling', matchDeclaredRegimes('us/ca', 'Cal. Civ. Code § 5002') === ['common_interest']);
$check('CA Corporations Code section with the same number is not', matchDeclaredRegimes('us/ca', 'Cal. Corp. Code § 5002') === []);
$check('a section citing no code is still read by its number', matchDeclaredRegimes('us/ca', '§ 4775') === ['common_interest']);
$check('CA Corporations Code 7231 is the standard-of-care overlay', matchDeclaredRegimes('us/ca', 'Cal. Corp. Code § 7231(a)') === ['nonprofit_corp_general_duties']);
$check('a section takes the code named nearest before it', matchDeclaredRegimes('us/ca', 'Cal. Civ. Code § 5350; Cal. Corp. Code §§ 7233, 7234') === ['common_interest', 'nonprofit_corp']);
$check('a Civil Code 7233 is not the Corporations Code overlay', matchDeclaredRegimes('us/ca', 'Cal. Civ. Code § 7233') === []);
$caEntry = ['regimes' => [['key' => 'a', 'match' => ['code' => 'Civ', 'section_ranges' => [['min' => 4000, 'max' => 6150]]]]], 'overlays' => []];
$check('the code rule also governs an entry not yet saved', matchRegimesInEntry($caEntry, 'Cal. Corp. Code § 5047', 'us/ca') === [] && matchRegimesInEntry($caEntry, 'Cal. Civ. Code § 4100', 'us/ca') === ['a']);
$check('chapter keys take the code named nearest before each section', citationRegimeKeys('Tex. Prop. Code § 82.102; Tex. Bus. Orgs. Code § 22.221', 'us/tx') === ['BusOrgs|22', 'Prop|82']);
$check('PA Title 15 section in the Planned Community range is the nonprofit act, not that act', matchDeclaredRegimes('us/pa', '15 Pa.C.S. § 5303') === ['nonprofit_corp'] && matchDeclaredRegimes('us/pa', '68 Pa.C.S. § 5303') === ['planned_community']);
$check('PA nonprofit act starts at chapter 51', matchDeclaredRegimes('us/pa', '15 Pa.C.S. § 5102') === ['nonprofit_corp'] && matchDeclaredRegimes('us/pa', '68 Pa.C.S. § 5102') === ['planned_community']);
$check('PA Title 15 nonprofit section is the nonprofit act', matchDeclaredRegimes('us/pa', '15 Pa.C.S. § 5712') === ['nonprofit_corp']);
$check('MD Corps. & Ass\'ns 11-101 is not the Condominium Act', matchDeclaredRegimes('us/md', "Md. Code, Corps. & Ass'ns § 11-101") === [] && matchDeclaredRegimes('us/md', 'Md. Code, Real Property § 11-101') === ['condominium']);
$check('MD another code\'s same number is not the Condominium Act', matchDeclaredRegimes('us/md', 'Md. Code, Health-Gen. § 11-101') === []);
$check('VT another title\'s same number is not the cooperative act', matchDeclaredRegimes('us/vt', '32 V.S.A. § 1600') === [] && matchDeclaredRegimes('us/vt', '11 V.S.A. § 1600') === ['cooperative']);
$check('VT an appendix citation takes the title named nearest the section', matchDeclaredRegimes('us/vt', '27 V.S.A. App. — 27A V.S.A. § 3-108(b)(1)') === ['common_interest']);

echo "\nE: search passes per act\n";
$condo = ['key' => 'condominium', 'qualifier' => 'This association is a CONDOMINIUM.'];
$hoa = ['key' => 'planned_community', 'qualifier' => 'This association is a PLANNED COMMUNITY.'];
$check('a confirmed state with instructions for every act gets a pass per act', count(regimeSearchPasses(['verified' => true, 'regimes' => [$condo, $hoa]])) === 2);
$check('one act without instructions means one ordinary pass', regimeSearchPasses(['verified' => true, 'regimes' => [$condo, ['key' => 'planned_community', 'qualifier' => '']]]) === [[]]);
$check('an unconfirmed state gets one ordinary pass', regimeSearchPasses(['verified' => false, 'regimes' => [$condo, $hoa]]) === [[]]);
$check('a single-act state gets one ordinary pass', regimeSearchPasses(['verified' => true, 'regimes' => [$condo]]) === [[]]);

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
