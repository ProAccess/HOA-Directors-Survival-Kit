<?php

/**
 * Measures how often a single source record cites sections from MORE THAN ONE statutory
 * regime — the observable symptom of FM-4 (a jurisdiction governing the same topic through
 * different acts depending on association type, vintage, or incorporation status).
 *
 * The data model allows one source per topic per jurisdiction. Where a state actually has
 * several parallel regimes (FL: condominium / cooperative / HOA / nonprofit corp; TX: POA /
 * condominium / restrictive covenants), a model asked for "the" statute has nowhere to put
 * the alternatives, so it bundles them into one citation string. Regime-spanning citations
 * are therefore a proxy for schema pressure, not simply sloppy citation.
 *
 * This also matters for screening: section-containment screening requires the cited section
 * to appear on the page, and no single statute page displays sections from two different
 * acts. A regime-spanning citation is close to unscreenable by construction.
 *
 * Free to run — parses stored citations, fetches nothing.
 *
 * Usage:
 *   php docs_factory/utilities/analyze_citation_regimes.php --jurisdictions=all
 *   php docs_factory/utilities/analyze_citation_regimes.php --jurisdictions=us/fl,us/tx --verbose
 *   php docs_factory/utilities/analyze_citation_regimes.php --jurisdictions=all --out=report.json
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';

$options = ['jurisdictions' => '', 'out' => ''];
$flags = ['verbose' => false];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($options) as $key) {
        if (str_starts_with($arg, "--$key=")) $options[$key] = trim(substr($arg, strlen($key) + 3));
    }
    foreach (array_keys($flags) as $flag) {
        if ($arg === "--$flag") $flags[$flag] = true;
    }
}

if ($options['jurisdictions'] === '') {
    fwrite(STDERR, "--jurisdictions is required (comma-separated keys, or 'all').\n");
    exit(1);
}

$systemBase = systemBase();
if (strtolower($options['jurisdictions']) === 'all') {
    $jurisdictionKeys = [];
    foreach (glob($systemBase . '/jurisdictions/*/*/rules.json') as $path) {
        $jurisdictionKeys[] = dirname(substr($path, strlen($systemBase . '/jurisdictions/')));
    }
    sort($jurisdictionKeys);
} else {
    $jurisdictionKeys = array_values(array_filter(array_map('trim', explode(',', $options['jurisdictions']))));
}

$report = [];
$grand = ['sources' => 0, 'multi_section' => 0, 'multi_regime' => 0];

foreach ($jurisdictionKeys as $jKey) {
    $path = $systemBase . '/jurisdictions/' . $jKey . '/rules.json';
    if (!is_file($path)) continue;
    $rules = json_decode(file_get_contents($path), true) ?? [];
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];
    if (empty($sources)) continue;

    $labels = citationRegimeLabels($jKey);
    $multiSection = 0;
    $multiRegime = 0;
    $regimeCounts = [];
    $pairCounts = [];
    $examples = [];

    foreach ($sources as $source) {
        if (!is_array($source)) continue;
        $citation = (string)($source['citation'] ?? '');
        if (count(extractCitedSectionTokens($citation)) > 1) $multiSection++;

        $regimes = citationRegimeKeys($citation);
        foreach ($regimes as $r) $regimeCounts[$r] = ($regimeCounts[$r] ?? 0) + 1;

        if (count($regimes) > 1) {
            $multiRegime++;
            for ($i = 0; $i < count($regimes); $i++) {
                for ($j = $i + 1; $j < count($regimes); $j++) {
                    $pair = $regimes[$i] . ' + ' . $regimes[$j];
                    $pairCounts[$pair] = ($pairCounts[$pair] ?? 0) + 1;
                }
            }
            if (count($examples) < 3) {
                $examples[] = ['citation' => $citation, 'regimes' => $regimes];
            }
        }
    }

    $total = count($sources);
    arsort($regimeCounts);
    arsort($pairCounts);

    $report[$jKey] = [
        'sources' => $total,
        'multi_section' => $multiSection,
        'multi_regime' => $multiRegime,
        'regimes' => $regimeCounts,
        'regime_pairs' => $pairCounts,
        'examples' => $examples,
    ];
    $grand['sources'] += $total;
    $grand['multi_section'] += $multiSection;
    $grand['multi_regime'] += $multiRegime;

    printf(
        "%-10s %3d sources | multi-section %3d (%3d%%) | MULTI-REGIME %3d (%3d%%) | %d distinct regimes\n",
        $jKey,
        $total,
        $multiSection,
        $total ? round($multiSection / $total * 100) : 0,
        $multiRegime,
        $total ? round($multiRegime / $total * 100) : 0,
        count($regimeCounts)
    );

    if ($flags['verbose']) {
        foreach ($regimeCounts as $regime => $count) {
            printf("             %-16s %3d  %s\n", $regime, $count, $labels[$regime] ?? '');
        }
        if ($pairCounts) {
            echo "             -- bundled together --\n";
            foreach (array_slice($pairCounts, 0, 6, true) as $pair => $count) {
                printf("             %-34s %3d\n", $pair, $count);
            }
        }
        foreach ($examples as $ex) {
            printf("             e.g. %s\n", mb_strimwidth($ex['citation'], 0, 110, '...'));
        }
        echo "\n";
    }
}

printf(
    "\nTOTAL %d sources | multi-section %d (%d%%) | MULTI-REGIME %d (%d%%)\n",
    $grand['sources'],
    $grand['multi_section'],
    $grand['sources'] ? round($grand['multi_section'] / $grand['sources'] * 100) : 0,
    $grand['multi_regime'],
    $grand['sources'] ? round($grand['multi_regime'] / $grand['sources'] * 100) : 0
);

if ($options['out'] !== '') {
    file_put_contents($options['out'], json_encode(['totals' => $grand, 'jurisdictions' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "Report written to {$options['out']}\n";
}
