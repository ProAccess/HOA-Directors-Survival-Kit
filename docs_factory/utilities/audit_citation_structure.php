<?php

/**
 * Compares the AI's structured reading of every citation (act, chapter, sections) with what the parser-based act matcher
 * and duplicate check conclude, from the command line. Changes no source and no rule; it only reads and reports.
 *
 * The act matcher (matchDeclaredRegimes) and the duplicate check (sourceDuplicateConsolidationKey) still decide from the
 * parser. This report is the evidence for whether the AI's reading should decide instead, and the standing check for
 * either one drifting: run it again after a new state, a new citation style or a parser change.
 *
 *   1. Act matching: the acts a citation falls under when the parser reads it, against the acts it falls under when the
 *      AI's reading of it ("765 ILCS 160 § 1-45") is tried on the same rules.
 *   2. Duplicates: pairs of sources in one jurisdiction that the parser would merge but the AI reads as different
 *      provisions (the dangerous direction, since merging removes a record), and pairs the AI reads as the same
 *      provision that the parser keeps apart for a reason other than a subsection.
 *
 * Usage:
 *   php docs_factory/utilities/audit_citation_structure.php                       report from the saved readings
 *   php docs_factory/utilities/audit_citation_structure.php --ask --budget=2.00   first ask the AI for readings not yet saved
 *   php docs_factory/utilities/audit_citation_structure.php --ask --shard=0/4     one of 4 parallel askers (then run once without --ask)
 *   php docs_factory/utilities/audit_citation_structure.php --jurisdictions=us/il,us/ma
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';

$only = [];
$ask = false;
$budget = 2.00;
$shard = 0;
$shards = 1;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--ask') $ask = true;
    elseif (str_starts_with($arg, '--budget=')) $budget = max(0.0, (float)substr($arg, 9));
    elseif (preg_match('/^--shard=(\d+)\/(\d+)$/', $arg, $m) && (int)$m[2] > 0 && (int)$m[1] < (int)$m[2]) [$shard, $shards] = [(int)$m[1], (int)$m[2]];
    elseif (str_starts_with($arg, '--jurisdictions=')) $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
}

$bySource = [];
foreach (glob(systemBase() . '/jurisdictions/*/*/rules.json') as $file) {
    $jKey = basename(dirname(dirname($file))) . '/' . basename(dirname($file));
    if ($only && !in_array($jKey, $only, true)) continue;
    $rules = json_decode((string)file_get_contents($file), true);
    foreach ((array)($rules['sources'] ?? []) as $index => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') === 'rejected') continue;
        if (trim((string)($source['citation'] ?? '')) === '') continue;
        $bySource[$jKey][$index] = $source;
    }
}

if ($ask) {
    \HOAKit\AI\AiSpendLedger::open($budget, 'Citation structure readings');
    aiExcerptEnabled(true);
    $asked = 0;
    $stopped = false;
    foreach ($bySource as $sources) {
        foreach ($sources as $source) {
            $citation = trim((string)$source['citation']);
            if (aiCitationStructure($citation) !== null || crc32($citation) % $shards !== $shard) continue;
            if (\HOAKit\AI\AiSpendLedger::exhausted()) {
                $stopped = true;
                break 2;
            }
            aiCitationRead($citation);
            $asked++;
        }
    }
    printf("asked the AI for %d citations, spent $%.4f%s\n\n", $asked, \HOAKit\AI\AiSpendLedger::requestSpentUsd(), $stopped ? ' (budget reached; run again to continue)' : '');
}

echo "1. Act matching: acts under the parser's reading against the acts under the AI's\n";
$counts = ['same' => 0, 'ai_adds' => 0, 'ai_drops' => 0, 'differ' => 0, 'unread' => 0];
$samples = [];
$seen = [];
foreach ($bySource as $jKey => $sources) {
    foreach ($sources as $source) {
        $citation = trim((string)$source['citation']);
        if (isset($seen[$jKey][$citation])) continue;
        $seen[$jKey][$citation] = true;
        $synthetic = aiCitationFromStructure($citation);
        if ($synthetic === null) {
            $counts['unread']++;
            continue;
        }
        $parser = matchDeclaredRegimes($jKey, $citation);
        $ai = matchDeclaredRegimes($jKey, $synthetic);
        $kind = $parser === $ai ? 'same' : (!array_diff($parser, $ai) ? 'ai_adds' : (!array_diff($ai, $parser) ? 'ai_drops' : 'differ'));
        $counts[$kind]++;
        if ($kind !== 'same') $samples[$kind][] = sprintf('  %-7s %s%s    parser=%s ai=%s%s    AI read: %s', $jKey, mb_substr($citation, 0, 70), mb_strlen($citation) > 70 ? '...' : '', json_encode($parser), json_encode($ai), '', $synthetic);
    }
}
foreach ($counts as $kind => $n) printf("  %-9s %d\n", $kind, $n);
foreach (['ai_drops' => 'the AI would match fewer acts than the parser (the parser may be matching on a number that is not a section)', 'differ' => 'the two match different acts', 'ai_adds' => 'the AI would match an act the parser misses'] as $kind => $label) {
    if (empty($samples[$kind])) continue;
    echo "\n  $label:\n" . implode("\n", array_slice($samples[$kind], 0, 15)) . "\n";
}

echo "\n2. Duplicates: pairs the parser and the AI group differently\n";
$merge = [];
$split = [];
$pairs = 0;
foreach ($bySource as $jKey => $sources) {
    $indexes = array_keys($sources);
    foreach ($indexes as $a => $i) {
        for ($b = $a + 1; $b < count($indexes); $b++) {
            $j = $indexes[$b];
            $ci = trim((string)$sources[$i]['citation']);
            $cj = trim((string)$sources[$j]['citation']);
            $ai = aiCitationIdentity($ci);
            $aj = aiCitationIdentity($cj);
            if ($ai === null || $aj === null) continue;
            $pairs++;
            $parserSame = sourceDuplicateConsolidationKey($sources[$i]) === sourceDuplicateConsolidationKey($sources[$j]);
            $aiSame = $ai === $aj;
            if ($parserSame && !$aiSame) $merge[] = sprintf('  %-7s #%d %s  |  #%d %s', $jKey, $i, mb_substr($ci, 0, 55), $j, mb_substr($cj, 0, 55));
            // A subsection ("§ 720.306(9)" and "(8)") is a different provision to the parser and the same section to the AI.
            if (!$parserSame && $aiSame && !preg_match('/\(/', $ci . $cj)) $split[] = sprintf('  %-7s #%d %s  |  #%d %s', $jKey, $i, mb_substr($ci, 0, 55), $j, mb_substr($cj, 0, 55));
        }
    }
}
printf("  pairs compared: %d\n  parser would merge, AI reads as different provisions: %d\n  AI reads as the same provision, parser keeps apart (no subsection involved): %d\n", $pairs, count($merge), count($split));
if ($merge) echo "\n  parser merges, AI does not:\n" . implode("\n", array_slice($merge, 0, 15)) . "\n";
if ($split) echo "\n  AI groups, parser does not:\n" . implode("\n", array_slice($split, 0, 15)) . "\n";
