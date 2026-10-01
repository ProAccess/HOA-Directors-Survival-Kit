<?php

/**
 * Audits the act-matching rules in the regime registry, from the command line. Read-only and free.
 *
 * An act's `match` rule (section_prefixes, section_ranges, chapters) decides whether a citation
 * "falls under" that act. The rules are proposed by AI at bootstrap and nothing checked them: Indiana
 * recorded `32-25-1` for a whole condominium article and `25` for `32-25.5-...`, so every Indiana
 * citation matched no act and the check auto-rejected sources as "the wrong body of law".
 *
 * Two reports, both using matchDeclaredRegimes() so the audit and the live check cannot disagree:
 *   1. Acts and overlays whose match rule does not match the citation recorded as their evidence, or
 *      either end of the span in their own citation_prefix ("§ 36B-1-101 to § 36B-4-120"). An act
 *      that cannot match its own proof or its own last section will miss real citations too.
 *   2. Sources rejected as "does not fall under any act", split by what the matcher says NOW:
 *        matches now  - the rule has since been fixed (or the rejection was wrong); worth restoring.
 *        still none   - the citation really is outside every recorded act, or the rule is still wrong.
 *
 * Usage:
 *   php docs_factory/utilities/audit_act_matching.php
 *   php docs_factory/utilities/audit_act_matching.php --jurisdictions=us/in,us/ia
 *
 * Exits non-zero when report 1 finds a mismatch, so it can gate a registry edit.
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/regime_registry.php';

$only = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--jurisdictions=')) {
        $only = array_values(array_filter(array_map('trim', explode(',', substr($arg, 16)))));
    }
}

$registry = loadRegimeRegistry();
$keys = $only ?: array_keys($registry);

echo "1. Acts whose match rule does not fit their own evidence citation or recorded span\n";
$mismatches = 0;
$checked = 0;
foreach ($keys as $jKey) {
    $entry = $registry[$jKey] ?? [];
    $acts = declaredRegimes($jKey);
    // An overlay's evidence may be the importing section in the association act (ORS 94.640), so only its span is checked.
    foreach ((is_array($entry['overlays'] ?? null) ? $entry['overlays'] : []) as $overlay) $acts[] = ['evidence' => []] + $overlay;
    foreach ($acts as $regime) {
        $match = (array)($regime['match'] ?? []);
        $citations = [];
        foreach ((array)($regime['evidence'] ?? []) as $evidence) $citations[] = ['evidence', (string)($evidence['authority'] ?? '')];
        // Both ends of "X to Y": West Virginia's '36B-1' matched its first article and nothing in articles 2-4.
        if (preg_match('/(\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+)\s*(?:to|through|thru|[\x{2013}\x{2014}])\s*§*\s*(\d+[A-Za-z]?(?:[.\-]\d+[A-Za-z]?)+)/iu', (string)($regime['citation_prefix'] ?? ''), $span)) {
            $citations[] = ['span start', '§ ' . $span[1]];
            $citations[] = ['span end', '§ ' . $span[2]];
        }
        foreach ($citations as [$kind, $citation]) {
            if ($citation === '') continue;
            $checked++;
            if (in_array((string)$regime['key'], matchDeclaredRegimes($jKey, $citation), true)) continue;
            $mismatches++;
            printf(
                "  %-8s %-18s prefixes=%s ranges=%s chapters=%s patterns=%s\n           %s: %s\n",
                $jKey,
                $regime['key'],
                json_encode($match['section_prefixes'] ?? []),
                json_encode($match['section_ranges'] ?? []),
                json_encode($match['chapters'] ?? []),
                json_encode($match['citation_patterns'] ?? []),
                $kind,
                substr($citation, 0, 70)
            );
        }
    }
}
echo $mismatches === 0 ? "  none ($checked citations checked)\n" : "  $mismatches of $checked citations do not match their own act\n";

echo "\n2. Sources rejected as 'does not fall under any act'\n";
$base = systemBase() . '/jurisdictions';
$totalNow = 0;
$totalNone = 0;
foreach ($keys as $jKey) {
    $rules = loadRulesJson($jKey, 'system');
    $now = [];
    $none = [];
    foreach ((array)($rules['sources'] ?? []) as $i => $source) {
        if (!is_array($source) || (string)($source['admission_status'] ?? '') !== 'rejected') continue;
        if (!str_contains((string)($source['admission_rejected_reason'] ?? ''), 'does not fall under any act')) continue;
        $citation = (string)($source['citation'] ?? '');
        if (matchDeclaredRegimes($jKey, $citation)) $now[$i] = $citation;
        else $none[$i] = $citation;
    }
    if (!$now && !$none) continue;
    $totalNow += count($now);
    $totalNone += count($none);
    printf("  %-8s matches now: %d   still none: %d\n", $jKey, count($now), count($none));
    foreach ($now as $i => $citation) printf("           [%d] now matches an act: %s\n", $i, substr($citation, 0, 80));
}
echo "  total matching now: $totalNow   still outside every act: $totalNone\n";

exit($mismatches === 0 ? 0 : 1);
