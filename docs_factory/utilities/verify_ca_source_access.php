<?php

declare(strict_types=1);

/**
 * Verify California source-register row accessibility using official CA anchors.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/verify_ca_source_access.php
 *
 * Inputs:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/source_register_seed_ca.csv
 *
 * Outputs:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv
 */

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "Unable to resolve docs_factory root.\n");
    exit(1);
}

$seedPath = $root . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout/source_register_seed_ca.csv';
$outPath = $root . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv';

$civAnchor = 'https://leginfo.legislature.ca.gov/faces/codes_displayexpandedbranch.xhtml?tocCode=CIV&division=4.&title=&part=5.&chapter=&article=';
$corpAnchor = 'https://leginfo.legislature.ca.gov/faces/codes_displayexpandedbranch.xhtml?tocCode=CORP&division=2.&title=1.&part=3.&chapter=&article=';

if (!is_file($seedPath)) {
    fwrite(STDERR, "Seed file not found: {$seedPath}\n");
    exit(1);
}

/** @return string */
$get = static function (string $url): string {
    $ch = curl_init($url);
    if ($ch === false) {
        return '';
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return is_string($raw) ? $raw : '';
};

$civHtml = $get($civAnchor);
$corpHtml = $get($corpAnchor);

$articleRanges = [];
$pattern = '~<a href="([^"]*codes_displayText\.xhtml[^"]*)"[^>]*>\s*<div[^>]*>\s*([^<]+?)\s*</div>\s*<div[^>]*>\s*([0-9]+)\s*-\s*([0-9]+)\s*</div>~s';
if (preg_match_all($pattern, $civHtml, $m, PREG_SET_ORDER)) {
    foreach ($m as $row) {
        $articleRanges[] = [
            'href' => html_entity_decode($row[1], ENT_QUOTES | ENT_HTML5),
            'label' => trim((string)preg_replace('/\s+/', ' ', html_entity_decode($row[2], ENT_QUOTES | ENT_HTML5))),
            'start' => (int)$row[3],
            'end' => (int)$row[4],
        ];
    }
}

$h = fopen($seedPath, 'r');
if ($h === false) {
    fwrite(STDERR, "Unable to open seed file.\n");
    exit(1);
}
$header = fgetcsv($h, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($h);
    fwrite(STDERR, "Invalid CSV header in seed file.\n");
    exit(1);
}
$idx = array_flip($header);

$rows = [];
while (($line = fgetcsv($h, 0, ',', '"', '')) !== false) {
    $rec = array_combine($header, $line);
    if (!is_array($rec)) continue;
    if (($rec['jurisdiction_key'] ?? '') !== 'us/ca') continue;
    $rows[] = $rec;
}
fclose($h);

$out = fopen($outPath, 'w');
if ($out === false) {
    fwrite(STDERR, "Unable to write report file.\n");
    exit(1);
}

fputcsv($out, [
    'jurisdiction_key',
    'topic_key',
    'citation',
    'section_number',
    'section_page_ok',
    'found_in_davis_stirling_range',
    'article_label',
    'article_range',
    'article_url',
    'current_source_status',
    'confidence',
    'notes'
], ',', '"', '');

foreach ($rows as $rec) {
    $citation = (string)($rec['citation'] ?? '');
    $sectionNum = '';
    if (preg_match('/§\s*([0-9]{4,5})/u', $citation, $mSec)) {
        $sectionNum = (string)$mSec[1];
    }

    $sectionPageOk = 'no';
    if ($sectionNum !== '') {
        $sectionUrl = 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=' . $sectionNum . '.&article=1.';
        $body = $get($sectionUrl);
        if ($body !== '' && strpos($body, '<title>California Code,  CIV ' . $sectionNum . '.</title>') !== false) {
            $sectionPageOk = 'yes';
        }
    }

    $foundInRange = 'no';
    $articleLabel = '';
    $articleRange = '';
    $articleUrl = '';
    if ($sectionNum !== '') {
        $num = (int)$sectionNum;
        foreach ($articleRanges as $a) {
            if ($num >= $a['start'] && $num <= $a['end']) {
                $foundInRange = 'yes';
                $articleLabel = $a['label'];
                $articleRange = (string)$a['start'] . '-' . (string)$a['end'];
                $articleUrl = $a['href'];
                break;
            }
        }
    }

    fputcsv($out, [
        (string)($rec['jurisdiction_key'] ?? ''),
        (string)($rec['topic_key'] ?? ''),
        $citation,
        $sectionNum,
        $sectionPageOk,
        $foundInRange,
        $articleLabel,
        $articleRange,
        $articleUrl,
        (string)($rec['source_status'] ?? ''),
        (string)($rec['confidence'] ?? ''),
        (string)($rec['notes'] ?? ''),
    ], ',', '"', '');
}
fclose($out);

$corpReady = $corpHtml !== '' ? 'yes' : 'no';
echo "Wrote: {$outPath}\n";
echo "CIV anchor fetched: " . ($civHtml !== '' ? 'yes' : 'no') . "\n";
echo "CORP anchor fetched: {$corpReady}\n";
echo "Rows processed: " . count($rows) . "\n";
