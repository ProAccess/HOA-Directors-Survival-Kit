<?php

/**
 * New Jersey's code is read from the Legislature's own plain-text file, which prints each section as a heading line
 * ("46:8B-15  Powers of association.") followed by its text and history. These pin how citations are read and how the file
 * is cut into sections, on a small fixture in that format; nothing is downloaded.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/statutes_nj.php';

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

echo "A: reading a citation\n";
$check('title, colon and section', statutesNjParseCitation('N.J.S.A. 46:8B-15(e) (New Jersey Condominium Act)') === ['46:8B-15'], json_encode(statutesNjParseCitation('N.J.S.A. 46:8B-15(e)')));
$check('a lettered title', statutesNjParseCitation('N.J.S.A. 2A:44-1') === ['2A:44-1']);
$check('a decimal section', statutesNjParseCitation('N.J.S.A. 2C:5-1.1') === ['2C:5-1.1']);
$check('two sections in order', statutesNjParseCitation('N.J.S.A. 46:8B-15; 45:22A-23') === ['46:8B-15', '45:22A-23']);
$check('a section passed on without its title is kept as it stands', statutesNjParseCitation('§ 8B-16') === ['8B-16']);
$check('a citation with no section gives none', statutesNjParseCitation('The Condominium Act') === []);

echo "\nB: cutting the file into sections\n";
$file = tempnam(sys_get_temp_dir(), 'njs');
file_put_contents($file, implode("\n", [
    'TITLE 46',
    '',
    '46:8B-1.  Short title',
    '  ',
    '        1.      This act shall be known as the "New Jersey Condominium Act."',
    'L.1969,c.257,s.1.',
    '',
    '46:8B-14  Powers of association.',
    '  ',
    '        14.     The association may do things.',
    'L.1969,c.257,s.13; amended 1995, c.313, s.1.',
    '',
    '46:8B-15  Powers of association.',
    '  ',
    '        15.     Subject to the master deed, the association shall have the following powers:',
    '        (e)     The association may levy and collect assessments.',
    'L.1969,c.257,s.14; amended 1995, c.313, s.1; 1996, c.79, s.2.',
    '',
    '46:8B-15  Cross-reference line that repeats the heading',
    '',
    '46:8B-16  Common elements.',
    '        16.     The common elements are held in common.',
]) . "\n");
$index = statutesNjBuildIndex($file);
$check('every section is indexed once', array_keys($index) === ['46:8B-1', '46:8B-14', '46:8B-15', '46:8B-16'], json_encode(array_keys($index)));
$text = statutesNjReadSection($file, $index['46:8B-15']);
$check('a section starts at its heading', str_starts_with($text, '46:8B-15 Powers of association.'), mb_substr($text, 0, 60));
$check('it carries its own text and its own history', str_contains($text, 'levy and collect assessments') && str_contains($text, '1996, c.79, s.2.'));
$check('it stops where the next section begins', !str_contains($text, 'Common elements') && !str_contains($text, 'common elements are held'));
$check('the section before it does not borrow its text', !str_contains(statutesNjReadSection($file, $index['46:8B-14']), 'levy and collect'));
$check('the last section runs to the end of the file', str_contains(statutesNjReadSection($file, $index['46:8B-16']), 'held in common'));
$check('a dotted heading ("46:8B-1.") is the section 46:8B-1', isset($index['46:8B-1']));
unlink($file);

echo "\nC: finding a section\n";
$check('a full citation resolves', statutesNjResolve($index, 'N.J.S.A. 46:8B-15(e)') === '46:8B-15');
$check('a section passed on without its title resolves when only one title has it', statutesNjResolve($index, '§ 8B-16') === '46:8B-16');
$check('a section the file lacks resolves to nothing', statutesNjResolve($index, 'N.J.S.A. 46:8B-999') === '');
$twice = $index + ['2A:8B-16' => [0, 1]];
$check('a bare number two titles share is not guessed', statutesNjResolve($twice, '§ 8B-16') === '');

echo "\nD: which pages are read this way\n";
require_once 'docs_factory/utilities/legal_maint.php';
foreach (['https://law.justia.com/codes/new-jersey/title-46/section-46-8b-15/', 'https://codes.findlaw.com/nj/title-46-property/nj-st-sect-46-8b-17/', 'https://pub.njleg.gov/statutes/STATUTES-TEXT.zip'] as $url) {
    $check("read through the official text: $url", sourceUrlUsesSpecializedContentFetcher($url, true));
}
$check('another state\'s Justia page is not', !sourceUrlUsesSpecializedContentFetcher('https://law.justia.com/codes/texas/property-code/title-7/chapter-82/', true));
$check('a New Jersey bill is not a code page', !sourceUrlUsesSpecializedContentFetcher('https://pub.njleg.gov/bills/2018/S3500/3414_I1.HTM', true));
$check('a bill is recognised from its address', urlPathLooksLikeBill('https://pub.njleg.gov/bills/2018/S3500/3414_I1.HTM') && urlPathLooksLikeBill('https://x.gov/sessionlaws/2003/law569.html'));
$check('a code page is not', !urlPathLooksLikeBill('https://law.justia.com/codes/new-jersey/title-46/section-46-8b-15/'));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
