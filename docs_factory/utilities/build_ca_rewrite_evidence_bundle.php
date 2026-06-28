<?php

declare(strict_types=1);

/**
 * Build a rewrite-ready California evidence bundle from verified access report rows.
 *
 * Usage:
 *   /Applications/MAMP/bin/php/php8.4.17/bin/php docs_factory/utilities/build_ca_rewrite_evidence_bundle.php
 *
 * Input:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv
 *
 * Outputs:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Rewrite_Evidence_2026-05-28/
 *     - index.csv
 *     - SUMMARY.md
 *     - excerpts/section_XXXX.md
 */

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "Unable to resolve docs_factory root.\n");
    exit(1);
}

$reportPath = $root . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Access_Verification_Report.csv';
if (!is_file($reportPath)) {
    fwrite(STDERR, "Missing report file: {$reportPath}\n");
    exit(1);
}

$dateTag = date('Y-m-d');
$bundleDir = $root . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout/CA_Rewrite_Evidence_' . $dateTag;
$excerptsDir = $bundleDir . '/excerpts';
if (!is_dir($excerptsDir) && !mkdir($excerptsDir, 0775, true) && !is_dir($excerptsDir)) {
    fwrite(STDERR, "Unable to create bundle directory: {$excerptsDir}\n");
    exit(1);
}

/** @return string */
$get = static function (string $url): string {
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'HOA-Directors-Survival-Kit/1.0',
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return is_string($raw) ? $raw : '';
};

/** @return array{0:string,1:bool} */
$extractSectionText = static function (string $html, string $section): array {
    if ($html === '' || $section === '') {
        return ['', false];
    }

    $matches = [];
    if (!preg_match_all("~submitCodesValues\\('([0-9]+)\\.'~", $html, $matches, PREG_OFFSET_CAPTURE)) {
        return ['', false];
    }

    $targetOffset = null;
    foreach ($matches[1] as $entry) {
        $num = (string)$entry[0];
        $off = (int)$entry[1];
        if ($num === $section) {
            $targetOffset = $off;
            break;
        }
    }
    if ($targetOffset === null) {
        return ['', false];
    }

    $prefix = substr($html, 0, $targetOffset);
    $sectionStart = strrpos($prefix, '<div align="left"><p><h6');
    if ($sectionStart === false) {
        $sectionStart = max(0, $targetOffset - 250);
    }

    $nextStart = strpos($html, '<div align="left"><p><h6', $targetOffset + 1);
    if ($nextStart === false) {
        $nextStart = strlen($html);
    }

    $chunk = substr($html, (int)$sectionStart, (int)($nextStart - $sectionStart));
    if ($chunk === false || $chunk === '') {
        return ['', false];
    }

    $normalized = str_replace(["\r\n", "\r"], "\n", $chunk);
    $normalized = preg_replace('~<br\\s*/?>~i', "\n", $normalized);
    $normalized = preg_replace('~</p>~i', "\n", $normalized);
    $normalized = preg_replace('~</div>~i', "\n", $normalized);
    $normalized = preg_replace('~</h6>~i', " ", $normalized);
    $normalized = html_entity_decode(strip_tags((string)$normalized), ENT_QUOTES | ENT_HTML5, 'UTF-8');

    $lines = preg_split('/\n+/', (string)$normalized) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $line = trim((string)preg_replace('/\s+/', ' ', $line));
        if ($line === '') continue;
        $clean[] = $line;
    }

    $text = trim(implode("\n", $clean));
    return [$text, $text !== ''];
};

$in = fopen($reportPath, 'r');
if ($in === false) {
    fwrite(STDERR, "Unable to open report CSV.\n");
    exit(1);
}
$header = fgetcsv($in, 0, ',', '"', '');
if (!is_array($header)) {
    fclose($in);
    fwrite(STDERR, "Invalid report header.\n");
    exit(1);
}

$rows = [];
while (($line = fgetcsv($in, 0, ',', '"', '')) !== false) {
    $rec = array_combine($header, $line);
    if (!is_array($rec)) continue;
    if (($rec['jurisdiction_key'] ?? '') !== 'us/ca') continue;
    $rows[] = $rec;
}
fclose($in);

$indexPath = $bundleDir . '/index.csv';
$out = fopen($indexPath, 'w');
if ($out === false) {
    fwrite(STDERR, "Unable to open index output.\n");
    exit(1);
}

fputcsv($out, [
    'topic_key',
    'citation',
    'section_number',
    'article_url',
    'section_url',
    'source_status',
    'excerpt_file',
    'excerpt_chars',
    'extraction_ok',
    'retrieved_at'
], ',', '"', '');

$summaryLines = [];
$summaryLines[] = '# California Rewrite Evidence Bundle';
$summaryLines[] = '';
$summaryLines[] = '- Generated: ' . date('c');
$summaryLines[] = '- Source report: CA_Access_Verification_Report.csv';
$summaryLines[] = '';
$summaryLines[] = '## Rows';
$summaryLines[] = '';

$okCount = 0;
foreach ($rows as $rec) {
    $topic = (string)($rec['topic_key'] ?? '');
    $citation = (string)($rec['citation'] ?? '');
    $section = (string)($rec['section_number'] ?? '');
    $articleUrl = (string)($rec['article_url'] ?? '');
    if (str_starts_with($articleUrl, '/')) {
        $articleUrl = 'https://leginfo.legislature.ca.gov' . $articleUrl;
    }

    $sectionUrl = 'https://leginfo.legislature.ca.gov/faces/codes_displaySection.xhtml?lawCode=CIV&sectionNum=' . $section . '.&article=1.';
    $articleHtml = $get($articleUrl);
    [$excerpt, $ok] = $extractSectionText($articleHtml, $section);

    $fileName = 'section_' . $section . '_' . preg_replace('/[^a-z0-9_]+/i', '_', $topic) . '.md';
    $excerptFileRel = 'excerpts/' . $fileName;
    $excerptFileAbs = $excerptsDir . '/' . $fileName;

    $md = [];
    $md[] = '# ' . $citation;
    $md[] = '';
    $md[] = '- Topic: ' . $topic;
    $md[] = '- Article URL: ' . $articleUrl;
    $md[] = '- Section URL: ' . $sectionUrl;
    $md[] = '- Retrieved at: ' . date('c');
    $md[] = '- Extraction OK: ' . ($ok ? 'yes' : 'no');
    $md[] = '';
    $md[] = '## Extracted Section Text';
    $md[] = '';
    $md[] = $ok ? $excerpt : 'Extraction failed for this row. Review article page manually.';
    $md[] = '';

    file_put_contents($excerptFileAbs, implode("\n", $md));

    fputcsv($out, [
        $topic,
        $citation,
        $section,
        $articleUrl,
        $sectionUrl,
        (string)($rec['current_source_status'] ?? ''),
        $excerptFileRel,
        (string)strlen($excerpt),
        $ok ? 'yes' : 'no',
        date('c')
    ], ',', '"', '');

    $summaryLines[] = '- ' . $topic . ': ' . ($ok ? 'ok' : 'needs manual check') . ' (' . $excerptFileRel . ')';
    if ($ok) $okCount++;
}

fclose($out);

$summaryLines[] = '';
$summaryLines[] = '## Coverage';
$summaryLines[] = '';
$summaryLines[] = '- Successful extractions: ' . $okCount . ' / ' . count($rows);
$summaryLines[] = '- Index: index.csv';

file_put_contents($bundleDir . '/SUMMARY.md', implode("\n", $summaryLines));

echo "Bundle written: {$bundleDir}\n";
echo "Rows processed: " . count($rows) . "\n";
echo "Successful extractions: {$okCount}\n";
