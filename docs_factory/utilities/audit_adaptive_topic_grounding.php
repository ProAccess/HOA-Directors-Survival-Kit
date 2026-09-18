<?php

/**
 * Audits whether each jurisdiction's Adaptive Topic files are genuinely grounded in that
 * jurisdiction's own legal sources, or are paraphrases of the parent-tier fallback text.
 *
 * Why this matters: LegalPackageResolver returns the FIRST tier that has a file, so the
 * moment a state file exists it permanently shadows us/default and global/default for that
 * topic. A state file written without any state authority therefore (a) blocks every future
 * improvement to the fallback text from ever reaching that state, and (b) presents generic
 * guidance as though it were state law. A jurisdiction with NO file is not a gap - the
 * resolver inherits the parent tier correctly, which is the cheaper and more honest outcome.
 *
 * Free: read-only, no network, no AI. Writes nothing unless --json is given, and deletes
 * nothing unless BOTH --remove-shadows and --apply are given.
 *
 * Usage:
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php --jurisdictions=us/al,us/ca
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php --details
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php --json=/tmp/grounding.json
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php --remove-shadows
 *   php docs_factory/utilities/audit_adaptive_topic_grounding.php --remove-shadows --apply
 */

require_once __DIR__ . '/legal_maint.php';

/** Template expressions and profile variables are authoring syntax, not prose. */
function acegNormalizeProse(string $text): string
{
    $text = preg_replace('/\{[^{}]*(?:\{[^{}]*\}[^{}]*)*\}/', ' ', $text) ?? $text;
    $text = strtolower($text);
    $text = preg_replace('/[^a-z0-9\s]/', ' ', $text) ?? $text;
    return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
}

/**
 * Jaccard overlap of word 3-grams. Chosen over similar_text() because paraphrase keeps
 * most phrasing while reordering sentences, which character-level similarity under-reports.
 */
function acegSimilarity(string $a, string $b): float
{
    $shingle = static function (string $text): array {
        $words = array_values(array_filter(explode(' ', acegNormalizeProse($text)), 'strlen'));
        $out = [];
        for ($i = 0; $i + 2 < count($words); $i++) {
            $out[$words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2]] = true;
        }
        return $out;
    };
    $sa = $shingle($a);
    $sb = $shingle($b);
    if (!$sa || !$sb) return 0.0;
    $intersection = count(array_intersect_key($sa, $sb));
    $union = count($sa + $sb);
    return $union > 0 ? round($intersection / $union, 3) : 0.0;
}

/** state -> nation -> global, matching LegalPackageResolver::fallbackChain(). */
function acegFallbackChain(string $jKey): array
{
    [$country, $region] = array_pad(explode('/', $jKey, 2), 2, 'default');
    $chain = [];
    if ($region !== 'default') $chain[] = $country . '/default';
    $chain[] = 'global/default';
    return array_values(array_unique($chain));
}

function acegEntryPath(string $base, string $jKey, string $topicKey): string
{
    [$cat, $sub] = array_pad(explode('/', $topicKey, 2), 2, '');
    return $base . '/jurisdictions/' . $jKey . '/' . $cat . '/' . legalCanonicalFilename($sub);
}

$args = array_slice($argv, 1);
$only = [];
$showDetails = false;
$jsonOut = '';
$removeShadows = false;
$apply = false;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    } elseif ($arg === '--details') {
        $showDetails = true;
    } elseif ($arg === '--remove-shadows') {
        $removeShadows = true;
    } elseif ($arg === '--apply') {
        $apply = true;
    } elseif (str_starts_with($arg, '--json=')) {
        $jsonOut = substr($arg, 7);
    }
}

$base = systemBase();
$topicKeys = manifestTopicKeys();

// Only jurisdictions with a package directory can shadow anything; the registry universe
// includes every state in the country list, most of which have no files at all.
$candidates = [];
foreach (allJurisdictions() as $j) {
    $jKey = is_array($j) ? (string)$j['key'] : (string)$j;
    if ($only && !in_array($jKey, $only, true)) continue;
    if (!is_dir($base . '/jurisdictions/' . $jKey)) continue;
    $candidates[$jKey] = true;
}

$report = [];
$totals = ['state_grounded' => 0, 'shadow_copy' => 0, 'unsourced_original' => 0, 'inherited' => 0];

foreach (array_keys($candidates) as $jKey) {
    [, $region] = array_pad(explode('/', $jKey, 2), 2, 'default');
    if ($region === 'default') continue; // Parent tiers are the fallback; they cannot shadow it.

    $rules = loadRulesJson($jKey, 'system');
    $sources = is_array($rules['sources'] ?? null) ? $rules['sources'] : [];

    // Which topics this jurisdiction actually has authority for, ignoring soft-rejected records.
    $sourcedTopics = [];
    foreach ($sources as $source) {
        if ((string)($source['admission_status'] ?? '') === 'rejected') continue;
        foreach ((array)($source['topic_keys'] ?? []) as $tk) {
            $sourcedTopics[(string)$tk] = true;
        }
    }

    $rows = [];
    $counts = ['state_grounded' => 0, 'shadow_copy' => 0, 'unsourced_original' => 0, 'inherited' => 0];

    foreach ($topicKeys as $topicKey) {
        $path = acegEntryPath($base, $jKey, $topicKey);
        $hasFile = is_file($path);
        $hasSource = isset($sourcedTopics[$topicKey]);

        if (!$hasFile) {
            $counts['inherited']++;
            continue;
        }
        if ($hasSource) {
            $counts['state_grounded']++;
            continue;
        }

        // A file with no state authority behind it. Compare against whichever parent tier
        // would serve this topic if the file were removed, to separate paraphrase from
        // independently written prose.
        $text = (string)@file_get_contents($path);
        $bestTier = '';
        $bestScore = 0.0;
        foreach (acegFallbackChain($jKey) as $parentKey) {
            $parentPath = acegEntryPath($base, $parentKey, $topicKey);
            if (!is_file($parentPath)) continue;
            $score = acegSimilarity($text, (string)@file_get_contents($parentPath));
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestTier = $parentKey;
            }
        }

        // 0.25 3-gram overlap is a high bar for unrelated prose on the same subject: the
        // measured us/al architectural paraphrase scores far above it, while independently
        // written entries on the same topic score well below.
        $kind = $bestScore >= 0.25 ? 'shadow_copy' : 'unsourced_original';
        $counts[$kind]++;
        $rows[] = [
            'topic_key' => $topicKey,
            'kind' => $kind,
            'similarity' => $bestScore,
            'closest_tier' => $bestTier,
            'bytes' => strlen($text),
            'path' => $path,
        ];
    }

    foreach ($counts as $k => $v) $totals[$k] += $v;
    $report[$jKey] = ['counts' => $counts, 'rows' => $rows];
}

$fmt = "%-12s %8s %8s %8s %10s\n";
printf($fmt, 'jurisdiction', 'sourced', 'shadow', 'unsrcd', 'inherited');
printf("%s\n", str_repeat('-', 50));
foreach ($report as $jKey => $data) {
    $c = $data['counts'];
    printf($fmt, $jKey, $c['state_grounded'], $c['shadow_copy'], $c['unsourced_original'], $c['inherited']);
}
printf("%s\n", str_repeat('-', 50));
printf($fmt, 'TOTAL', $totals['state_grounded'], $totals['shadow_copy'], $totals['unsourced_original'], $totals['inherited']);

echo "\n";
echo "sourced   = state file exists AND this state has a source for that topic (legitimate)\n";
echo "shadow    = state file exists with NO state source, and closely matches the parent tier\n";
echo "            it now permanently shadows (the problem class)\n";
echo "unsrcd    = state file exists with NO state source, but is not a parent paraphrase\n";
echo "inherited = no state file; the resolver falls back to the parent tier (correct, free)\n";

if ($showDetails) {
    foreach ($report as $jKey => $data) {
        if (!$data['rows']) continue;
        echo "\n" . $jKey . "\n";
        foreach ($data['rows'] as $row) {
            printf(
                "  %-11s %-45s sim=%.3f vs %s (%d bytes)\n",
                $row['kind'],
                $row['topic_key'],
                $row['similarity'],
                $row['closest_tier'] ?: 'n/a',
                $row['bytes']
            );
        }
    }
}

if ($removeShadows) {
    // Only ever the shadow class: an unsourced_original is not a parent paraphrase, so
    // deleting it would destroy prose that exists nowhere else.
    $targets = [];
    foreach ($report as $jKey => $data) {
        foreach ($data['rows'] as $row) {
            if ($row['kind'] === 'shadow_copy') $targets[] = $row + ['jurisdiction' => $jKey];
        }
    }

    echo "\n" . str_repeat('=', 50) . "\n";
    echo ($apply ? 'REMOVING' : 'DRY RUN - would remove') . ' ' . count($targets) . " shadow copies\n";
    echo "Each one restores inheritance from the tier it currently shadows.\n";
    echo str_repeat('=', 50) . "\n";

    $removed = 0;
    $failed = 0;
    foreach ($targets as $row) {
        $rel = str_replace(dirname(__DIR__, 2) . '/', '', $row['path']);
        if (!$apply) {
            printf("  would remove %s (sim=%.3f vs %s)\n", $rel, $row['similarity'], $row['closest_tier']);
            continue;
        }
        if (@unlink($row['path'])) {
            $removed++;
            printf("  removed %s\n", $rel);
        } else {
            $failed++;
            printf("  FAILED  %s\n", $rel);
        }
    }

    if ($apply) {
        echo "\nRemoved " . $removed . ($failed ? (', FAILED ' . $failed) : '') . ".\n";
        echo "These files are tracked in git; restore all of them with:\n";
        echo "  git checkout -- docs_factory/gendocs/legal_packages/jurisdictions\n";
        echo "Re-run this audit to confirm the counts moved from shadow to inherited.\n";
    } else {
        echo "\nNothing was deleted. Add --apply to perform the removal.\n";
    }
}

if ($jsonOut !== '') {
    file_put_contents($jsonOut, json_encode([
        'generated_at' => date('c'),
        'totals' => $totals,
        'jurisdictions' => $report,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "\nWrote " . $jsonOut . "\n";
}
