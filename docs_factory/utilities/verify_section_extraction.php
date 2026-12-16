<?php

declare(strict_types=1);

/**
 * Verify cited-section extraction against the real source URLs on record.
 *
 * Purpose:
 *   The excerpt sent to the AI during synthesis must be the CITED SECTION, not the
 *   top of a whole-chapter page. This exercises fetchSourceExcerptForRecommendation()
 *   against live source pages and reports, per source, whether the cited section was
 *   actually located and whether the returned excerpt opens on that section.
 *
 *   Run it after ANY change to the extraction path (extractCitedSectionExcerpts,
 *   extractSectionExcerptsByDom, extractSectionExcerptsByTextScan,
 *   citedSectionHeadingRegex, extractCitedSectionTokens,
 *   normalizeLegalTextWhitespace) and before trusting a jurisdiction's generated
 *   entries. It makes live HTTP requests, so keep samples small and expect it to be
 *   slow; per-host pacing is handled inside the fetch function.
 *
 * Usage:
 *   php docs_factory/utilities/verify_section_extraction.php [options]
 *
 * Options:
 *   --jurisdiction=us/or   Limit to one jurisdiction key (repeatable via comma list).
 *   --limit=N              Max sources to test per jurisdiction (default 5, 0 = all).
 *   --verbose              Print the opening characters of every excerpt.
 *
 * Exit code is 0 when every tested source anchored, 1 otherwise, so this can gate a
 * batch run.
 */

require_once __DIR__ . '/legal_maint.php';

$options = [
    'jurisdiction' => '',
    'limit' => 5,
    'verbose' => false,
];
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--verbose') {
        $options['verbose'] = true;
    } elseif (str_starts_with($arg, '--jurisdiction=')) {
        $options['jurisdiction'] = strtolower(trim(substr($arg, 15)));
    } elseif (str_starts_with($arg, '--limit=')) {
        $options['limit'] = max(0, (int)substr($arg, 8));
    } else {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        exit(2);
    }
}

$wanted = [];
foreach (explode(',', $options['jurisdiction']) as $key) {
    $key = trim($key);
    if ($key !== '') $wanted[$key] = true;
}

$base = realpath(__DIR__ . '/../gendocs/legal_packages/jurisdictions');
if ($base === false) {
    fwrite(STDERR, "Jurisdictions directory not found.\n");
    exit(2);
}

$rulesFiles = glob($base . '/*/*/rules.json') ?: [];
sort($rulesFiles);

$totals = ['sources' => 0, 'anchored' => 0, 'unanchored' => 0, 'unreachable' => 0, 'no_tokens' => 0];
$failures = [];

foreach ($rulesFiles as $rulesPath) {
    $jKey = strtolower(implode('/', array_slice(explode('/', dirname($rulesPath)), -2)));
    if (!empty($wanted) && !isset($wanted[$jKey])) continue;

    $rules = json_decode((string)@file_get_contents($rulesPath), true);
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    if (empty($sources)) continue;

    $testable = [];
    foreach ($sources as $source) {
        if (!is_array($source)) continue;
        if ((string)($source['admission_status'] ?? '') === 'rejected') continue;
        $citation = trim((string)($source['citation'] ?? ''));
        $url = trim((string)($source['url'] ?? ''));
        if ($citation === '' || !preg_match('~^https?://~i', $url)) continue;
        $testable[] = $source;
        if ($options['limit'] > 0 && count($testable) >= $options['limit']) break;
    }
    if (empty($testable)) continue;

    echo "\n=== {$jKey} (" . count($testable) . " source" . (count($testable) === 1 ? '' : 's') . ") ===\n";

    foreach ($testable as $source) {
        $citation = trim((string)$source['citation']);
        $tokens = extractCitedSectionTokens($citation);

        $unreachable = [];
        $unanchored = [];
        $excerpt = fetchSourceExcerptForRecommendation($source, 4000, 8000, $unreachable, $unanchored);

        $totals['sources']++;
        $label = mb_strimwidth($citation, 0, 60, '…');

        if (empty($tokens)) {
            $totals['no_tokens']++;
            echo sprintf("  [no-section] %s\n", $label);
            echo "               citation carries no section number; page-start excerpt is expected\n";
            continue;
        }

        if (!empty($unreachable)) {
            $totals['unreachable']++;
            $failures[] = "{$jKey}: {$label} — unreachable: " . implode(', ', $unreachable);
            echo sprintf("  [UNREACHABLE] %s\n", $label);
            continue;
        }

        if (!empty($unanchored) || trim($excerpt) === '') {
            $totals['unanchored']++;
            $missing = !empty($unanchored) ? implode(', ', $unanchored) : implode(', ', $tokens);
            $failures[] = "{$jKey}: {$label} — section(s) not located: {$missing}";
            echo sprintf("  [UNANCHORED]  %s\n", $label);
            echo "                could not locate section(s): {$missing}\n";
            continue;
        }

        // The real assertion: an anchored excerpt must OPEN on the cited section, not
        // merely contain it somewhere. Content preceding the section number is the
        // page-start-filler failure this whole change exists to eliminate.
        $opening = normalizeLegalTextWhitespace(mb_substr(trim($excerpt), 0, 160));
        $opensOnSection = false;
        foreach ($tokens as $token) {
            if (preg_match(citedSectionHeadingRegex($token, false), ltrim($opening))) {
                $opensOnSection = true;
                break;
            }
        }

        if ($opensOnSection) {
            $totals['anchored']++;
            echo sprintf("  [ok]          %s\n", $label);
        } else {
            $totals['unanchored']++;
            $failures[] = "{$jKey}: {$label} — excerpt does not open on the cited section";
            echo sprintf("  [OFF-TARGET]  %s\n", $label);
            echo "                excerpt opens: " . mb_strimwidth($opening, 0, 100, '…') . "\n";
        }

        if ($options['verbose']) {
            echo "                " . mb_strimwidth($opening, 0, 140, '…') . "\n";
        }
    }
}

echo "\n--- Summary ---\n";
echo "sources tested : {$totals['sources']}\n";
echo "anchored ok    : {$totals['anchored']}\n";
echo "unanchored     : {$totals['unanchored']}\n";
echo "unreachable    : {$totals['unreachable']}\n";
echo "no section no. : {$totals['no_tokens']}\n";

if (!empty($failures)) {
    echo "\n--- Failures ---\n";
    foreach ($failures as $failure) {
        echo "  - {$failure}\n";
    }
}

exit(empty($failures) ? 0 : 1);
