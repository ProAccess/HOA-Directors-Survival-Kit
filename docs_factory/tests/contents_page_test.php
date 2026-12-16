<?php
/**
 * The contents-page check judges what a PERSON clicking the stored link gets, not what a
 * server returns. A fragment can be resolved by the site's own script, so it counts.
 */
chdir(dirname(__DIR__, 2));   // repo root, so the suite runs from any checkout
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0; $fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l -> $got\n"; }
};

$cases = [
    ['https://www.akleg.gov/basis/statutes.asp#34.08.590', 'Alaska Stat. § 34.08.590', false,
        'Alaska: the hash IS the deep link, resolved by the page own statutes.js'],
    ['https://www.akleg.gov/basis/statutes.asp', 'Alaska Stat. § 34.08.190', true,
        'Alaska: bare statutes.asp leaves a reader on an empty shell'],
    ['https://www.leg.state.nv.us/NRS/NRS-116.html#NRS116Sec3115', 'Nev. Rev. Stat. § 116.3115', false,
        'Nevada: anchor into a chapter page that carries the text'],
    ['https://california.public.law/codes/civil_code_section_5300', 'Cal. Civ. Code § 5300', false,
        'a section in the path is a real deep link'],
    ['https://law.justia.com/codes/alabama/title-35/chapter-8a/', 'Ala. Code § 35-8A-409', false,
        'a title/chapter path is left alone rather than risk condemning a good link'],
    ['https://alison.legislature.state.al.us/code-of-alabama', 'Ala. Code § 35-8A-409', true,
        'Alabama: the bare viewer names no section, which is why a specializer exists for it'],
];

foreach ($cases as [$url, $citation, $expected, $note]) {
    $got = sourceUrlIsContentsPage($url, $citation);
    $check($note, $got === $expected, var_export($got, true) . ' expected ' . var_export($expected, true));
}
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
