<?php

declare(strict_types=1);

/**
 * Generic jurisdiction source-access verifier.
 *
 * Verifies, per seed row:
 * - section_page_ok: section endpoint resolves with matching page title pattern
 * - found_in_anchor_range: section number appears within an article/chapter range
 *   discovered from an expanded-branch/TOC HTML page
 *
 * Usage example (California):
 * /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_jurisdiction_source_access.php \
 *   --seed=docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/source_register_seed_ca.csv \
 *   --jurisdiction=us/ca \
 *   --anchor-url='https://leginfo.legislature.ca.gov/faces/codes_displayexpandedbranch.xhtml?tocCode=CIV&division=4.&title=&part=5.&chapter=&article=' \
 *   --section-url-template='https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum={section}.&article=1.' \
 *   --title-pattern='California Code,  CIV {section}.' \
 *   --output=docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report_Generic.csv
 */

$options = getopt('', [
    'seed:',
    'jurisdiction:',
    'anchor-url:',
    'section-url-template:',
    'title-pattern:',
    'output:',
    'section-regex::',
]);

$required = ['seed', 'jurisdiction', 'anchor-url', 'section-url-template', 'title-pattern', 'output'];
foreach ($required as $key) {
    if (!isset($options[$key]) || trim((string)$options[$key]) === '') {
        fwrite(STDERR, "Missing required option --{$key}\n");
        exit(1);
    }
}

$seedPath = (string)$options['seed'];
$jurisdiction = (string)$options['jurisdiction'];
$anchorUrl = (string)$options['anchor-url'];
$sectionUrlTemplate = (string)$options['section-url-template'];
$titlePattern = (string)$options['title-pattern'];
$outPath = (string)$options['output'];
$sectionRegex = (string)($options['section-regex'] ?? '/§\\s*([0-9]{1,6})/u');

if (!is_file($seedPath)) {
    fwrite(STDERR, "Seed file not found: {$seedPath}\n");
    exit(1);
}

$get = static function (string $url): string {
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return is_string($raw) ? $raw : '';
};

$anchorHtml = $get($anchorUrl);
$ranges = [];
$rangePattern = '~<a href="([^\"]*codes_displayText\.xhtml[^\"]*)"[^>]*>\s*<div[^>]*>\s*([^<]+?)\s*</div>\s*<div[^>]*>\s*([0-9]+)\s*-\s*([0-9]+)\s*</div>~s';
if ($anchorHtml !== '' && preg_match_all($rangePattern, $anchorHtml, $m, PREG_SET_ORDER)) {
    foreach ($m as $row) {
        $ranges[] = [
            'href' => html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5),
            'label' => trim((string)preg_replace('/\s+/', ' ', html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5))),
            'start' => (int)$row[3],
            'end' => (int)$row[4],
        ];
    }
}

$h = fopen($seedPath, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to open seed file: {$seedPath}\n");
    exit(1);
}
$header = fgetcsv($h, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Invalid CSV header in seed file.\n");
    exit(1);
}

$rows = [];
while (($line = fgetcsv($h, 0, ',', '"', '')) !== false) {
    $rec = array_combine($header, $line);
    if (!is_array($rec)) continue;
    if (($rec['jurisdiction_key'] ?? '') !== $jurisdiction) continue;
    $rows[] = $rec;
}
fclose($h);

$out = fopen($outPath, 'w');
if ($out === false) {
    fwrite(STDERR, "Unable to write output: {$outPath}\n");
    exit(1);
}

fputcsv($out, [
    'jurisdiction_key',
    'topic_key',
    'citation',
    'section_number',
    'section_page_ok',
    'found_in_anchor_range',
    'range_label',
    'range_start',
    'range_end',
    'range_url',
    'current_source_status',
    'confidence',
    'notes'
], ',', '"', '');

foreach ($rows as $rec) {
    $citation = (string)($rec['citation'] ?? '');
    $section = '';
    if (@preg_match($sectionRegex, $citation, $match) === 1) {
        $section = (string)($match[1] ?? '');
    }

    $sectionPageOk = 'no';
    if ($section !== '') {
        $sectionUrl = str_replace('{section}', rawurlencode($section), $sectionUrlTemplate);
        $sectionBody = $get($sectionUrl);
        $expectTitle = str_replace('{section}', $section, $titlePattern);
        if ($sectionBody !== '' && strpos($sectionBody, $expectTitle) !== false) {
            $sectionPageOk = 'yes';
        }
    }

    $foundInRange = 'no';
    $rangeLabel = '';
    $rangeStart = '';
    $rangeEnd = '';
    $rangeUrl = '';
    if ($section !== '' && ctype_digit($section)) {
        $num = (int)$section;
        foreach ($ranges as $r) {
            if ($num >= $r['start'] && $num <= $r['end']) {
                $foundInRange = 'yes';
                $rangeLabel = $r['label'];
                $rangeStart = (string)$r['start'];
                $rangeEnd = (string)$r['end'];
                $rangeUrl = $r['href'];
                break;
            }
        }
    }

    fputcsv($out, [
        (string)($rec['jurisdiction_key'] ?? ''),
        (string)($rec['topic_key'] ?? ''),
        $citation,
        $section,
        $sectionPageOk,
        $foundInRange,
        $rangeLabel,
        $rangeStart,
        $rangeEnd,
        $rangeUrl,
        (string)($rec['source_status'] ?? ''),
        (string)($rec['confidence'] ?? ''),
        (string)($rec['notes'] ?? ''),
    ], ',', '"', '');
}

fclose($out);

echo "Wrote: {$outPath}\n";
echo "Anchor fetched: " . ($anchorHtml !== '' ? 'yes' : 'no') . "\n";
echo "Rows processed: " . count($rows) . "\n";
