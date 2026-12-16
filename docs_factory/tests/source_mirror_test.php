<?php

/**
 * Readable copies (source_mirror.php): a source whose own pages the app cannot read gets the same section on a page it can,
 * built from the state's proven copies (us/ca: leginfo refused the app, california.public.law read fine, 2026-10-14).
 * Offline: page checks and screening are stubbed.
 */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_mirror.php';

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

$copy = static fn(string $section): string => 'https://california.public.law/codes/civil_code_section_' . $section;
$official = static fn(string $section): string => 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=' . $section . '.';
$now = date('c');
$proven = static function (string $section, array $extraUrls = []) use ($copy, $now): array {
    $url = $copy($section);
    return ['citation' => 'Cal. Civ. Code § ' . $section, 'url' => implode('|', array_merge([$url], $extraUrls)), 'admission_status' => 'admitted', 'link_status' => 'ok',
        'link_url_status' => [$url => ['status' => 'ok', 'checked_at' => $now]],
        'excerpt_anchors' => [$url => [$section => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => $section]]]];
};
$blocked = static function (string $section, string $citation = '') use ($official): array {
    $url = $official($section);
    return ['citation' => $citation !== '' ? $citation : 'Cal. Civ. Code § ' . $section, 'url' => $url, 'admission_status' => 'admitted', 'link_status' => 'ok',
        'link_url_status' => [$url => ['status' => 'ok', 'checked_at' => '2026-09-21T14:09:27-07:00']],
        'link_suspect' => ['status' => 'blocked', 'at' => date('c'), 'incident' => 'x'],
        'excerpt_anchors' => [$url => [$section => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => $section]]]];
};
$incident = ['leginfo.legislature.ca.gov' => strtotime('2026-10-13T10:32:58-07:00')];

echo "A: the copy's address is learned from proven copies\n";
$sources = [$proven('5300'), $proven('4525'), $blocked('5600')];
$templates = readableCopyTemplates('us/ca', $sources, $incident);
$check('one pattern per publisher and code', $templates === ['Civ' => ['california.public.law' => 'https://california.public.law/codes/civil_code_section_{section}']], json_encode($templates));
$check('a page read only before its site\'s reading problem teaches nothing', readableCopyTemplates('us/ca', [$blocked('5600')], $incident) === []);
$neighbour = $proven('5300');
$neighbour['citation'] = 'Cal. Civ. Code § 5915';
$neighbour['excerpt_anchors'] = [$copy('5300') => ['5915' => ['status' => 'located', 'version' => AI_EXCERPT_VERSION, 'token' => '5915']]];
$check('a copy of another section (the number is not in its address) teaches nothing', readableCopyTemplates('us/ca', [$neighbour], []) === []);
$stalePublisher = $proven('5300');
$check('a page that read after its own site\'s problem opened does teach', readableCopyTemplates('us/ca', [$stalePublisher], ['california.public.law' => strtotime('2026-10-13')]) !== []);

echo "\nB: which sources need one\n";
$candidates = readableCopyCandidates('us/ca', $sources, $incident);
$check('a source held by its site\'s reading problem needs one', array_keys($candidates) === [2], json_encode(array_keys($candidates)));
$check('its copy is built from the pattern', readableCopyUrlFor('us/ca', $sources[2], $templates, $incident) === $copy('5600'));
$check('a source that reads fine does not', !isset($candidates[0]) && !isset($candidates[1]));
$check('a multi-section citation is left alone', readableCopyCandidates('us/ca', [$blocked('5600', 'Cal. Civ. Code §§ 5600, 5605')], $incident) === []);
$corp = $blocked('7231', 'Cal. Corp. Code § 7231');
$check('a code with no proven copy gets none', readableCopyUrlFor('us/ca', $corp, $templates, $incident) === '');
$failedOnce = $sources[2] + ['readable_copy_failed' => ['url' => $copy('5600'), 'at' => date('c')]];
$check('an address that failed recently is not fetched again', readableCopyUrlFor('us/ca', $failedOnce, $templates, $incident) === '');

echo "\nC: adding it\n";
$jKey = 'test/readable-copy-' . getmypid();
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);
file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Copy Test', 'sources' => [$proven('5300'), $proven('4525'), $blocked('5600'), $blocked('5605')]]));
$screened = static function (array $source): array {
    $source['link_status'] = 'ok';
    unset($source['link_suspect']);
    return $source;
};
$contains = static fn(string $url, string $citation): array => str_contains($url, '5605') ? ['contains' => false, 'reason' => 'not on the page'] : ['contains' => true];
$r = readableCopyAdd($jKey, 'system', true, $contains, $screened);
$after = loadRulesJson($jKey, 'system')['sources'];
$check('a copy shown to hold the section is added after the official link', $after[2]['url'] === $official('5600') . ' | ' . $copy('5600') && count($r['added']) === 1, $after[2]['url']);
$check('the source is screened again from it', $after[2]['link_status'] === 'ok' && !isset($after[2]['link_suspect']));
$check('and says why the copy is there', str_contains((string)($after[2]['readable_copy']['reason'] ?? ''), 'could not be read'));
$check('a copy that does not show the section is not added, and is remembered', $after[3]['url'] === $official('5605') && ($after[3]['readable_copy_failed']['url'] ?? '') === $copy('5605') && count($r['failed']) === 1);
$check('so nothing is owed for it until it may be tried again', readableCopyOwed($jKey, 'system') === 0);
array_map('unlink', glob($dir . '/*') ?: []);
@rmdir($dir);
@rmdir(dirname($dir));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
