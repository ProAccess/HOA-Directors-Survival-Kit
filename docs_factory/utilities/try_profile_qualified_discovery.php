<?php

/**
 * Tests which ASSOCIATION PROFILE ATTRIBUTES change the governing authority for a topic.
 *
 * The data model holds one source per topic per jurisdiction. Reality is that a state may
 * govern the same topic differently depending on the association's profile, and the model
 * has nowhere to put the alternatives — so it either bundles them into one citation or,
 * worse, silently picks one and looks clean doing it. This probe measures which profile
 * attributes actually move the answer, so the schema qualifies on the attributes that
 * matter and no others.
 *
 * Two axis types, deliberately scored differently:
 *
 *   regime    — the attribute selects a different ACT (association type; adoption vintage).
 *               Each leg has an expected chapter, so the score is ON-TARGET: did the model
 *               return the right act with no other association-type act mixed in?
 *
 *   threshold — the attribute selects a different SUBSECTION or triggers an exemption
 *               WITHIN one act (unit count; annual budget). There is no single right
 *               chapter to aim at, so the score is DIFFERENTIATION: did the answer actually
 *               change across legs? Legs that collapse to one answer mean either the
 *               threshold does not exist in that state or the model is ignoring it — and
 *               those two look identical here, so a collapse needs human adjudication
 *               rather than being read as a result.
 *
 * WRITES NOTHING. Calls runRetrievalSourceSearch() + verifyCandidateContainsSection()
 * rather than discoverSourceForTopic(), which is the function that admits sources into
 * rules.json as a side effect. This is a measurement probe of what the model proposes,
 * not a discovery path — do not grow an admission step into it.
 *
 * Usage:
 *   php docs_factory/utilities/try_profile_qualified_discovery.php \
 *     --jurisdiction=us/fl --set=threshold \
 *     --topics=disclosures/general_disclosures,reserves/study_requirement \
 *     --model=claude-sonnet-5 --out=cache/profile_probe_fl.json
 */

require_once __DIR__ . '/legal_maint.php';
require_once __DIR__ . '/citation_regimes.php';

/**
 * Probe sets per jurisdiction. `expect` is the chapter a correct answer lands in and is
 * present only for regime-axis legs; threshold legs omit it and are scored by whether the
 * answer moves.
 */
$PROBE_SETS = [
    'us/or' => [
        'regime' => [
            'axis' => 'regime',
            'legs' => [
                'planned_community' => [
                    'label' => 'Planned community',
                    'qualifier' => 'This association is a PLANNED COMMUNITY governed by the Oregon Planned Community Act, ORS chapter 94. It is not a condominium. Report only the ORS chapter 94 provision; do not report ORS chapter 100.',
                    'expect' => ['94'],
                ],
                'condominium' => [
                    'label' => 'Condominium',
                    'qualifier' => 'This association is a CONDOMINIUM governed by the Oregon Condominium Act, ORS chapter 100. It is not a planned community. Report only the ORS chapter 100 provision; do not report ORS chapter 94.',
                    'expect' => ['100'],
                ],
            ],
        ],
        // Oregon classifies planned communities by lot count (Class I/II/III), so size is
        // the axis most likely to move the answer within chapter 94.
        'threshold' => [
            'axis' => 'threshold',
            'legs' => [
                'lots_8' => [
                    'label' => '8 lots, $40k budget',
                    'qualifier' => 'This association is a PLANNED COMMUNITY under ORS chapter 94 with 8 lots and an annual operating budget of $40,000. State whether this requirement applies to an association of this size, and cite the provision that governs associations of this size.',
                ],
                'lots_30' => [
                    'label' => '30 lots, $180k budget',
                    'qualifier' => 'This association is a PLANNED COMMUNITY under ORS chapter 94 with 30 lots and an annual operating budget of $180,000. State whether this requirement applies to an association of this size, and cite the provision that governs associations of this size.',
                ],
                'lots_400' => [
                    'label' => '400 lots, $2.6M budget',
                    'qualifier' => 'This association is a PLANNED COMMUNITY under ORS chapter 94 with 400 lots and an annual operating budget of $2,600,000. State whether this requirement applies to an association of this size, and cite the provision that governs associations of this size.',
                ],
            ],
        ],
    ],

    'us/fl' => [
        'regime' => [
            'axis' => 'regime',
            'legs' => [
                'hoa' => [
                    'label' => 'Homeowners association',
                    'qualifier' => 'This association is a HOMEOWNERS ASSOCIATION governed by the Florida Homeowners Association Act, Fla. Stat. chapter 720. It is not a condominium or cooperative. Report only the chapter 720 provision.',
                    'expect' => ['720'],
                ],
                'condominium' => [
                    'label' => 'Condominium',
                    'qualifier' => 'This association is a CONDOMINIUM governed by the Florida Condominium Act, Fla. Stat. chapter 718. It is not a homeowners association or cooperative. Report only the chapter 718 provision.',
                    'expect' => ['718'],
                ],
            ],
        ],
        // Fla. Stat. 720.303(7) tiers financial reporting by annual revenue AND carries a
        // parcel-count override, so this 2x2 tests both axes and their interaction: does
        // the small-association exemption survive a large budget?
        'threshold' => [
            'axis' => 'threshold',
            'legs' => [
                'small_low' => [
                    'label' => '24 parcels, $90k revenue',
                    'qualifier' => 'This is a Florida HOMEOWNERS ASSOCIATION under Fla. Stat. chapter 720 with 24 parcels and total annual revenues of $90,000. Cite the provision that governs an association of this parcel count and revenue, including any applicable threshold or exemption.',
                ],
                'small_high' => [
                    'label' => '24 parcels, $900k revenue',
                    'qualifier' => 'This is a Florida HOMEOWNERS ASSOCIATION under Fla. Stat. chapter 720 with 24 parcels and total annual revenues of $900,000. Cite the provision that governs an association of this parcel count and revenue, including any applicable threshold or exemption.',
                ],
                'large_low' => [
                    'label' => '600 parcels, $120k revenue',
                    'qualifier' => 'This is a Florida HOMEOWNERS ASSOCIATION under Fla. Stat. chapter 720 with 600 parcels and total annual revenues of $120,000. Cite the provision that governs an association of this parcel count and revenue, including any applicable threshold or exemption.',
                ],
                'large_high' => [
                    'label' => '600 parcels, $2.4M revenue',
                    'qualifier' => 'This is a Florida HOMEOWNERS ASSOCIATION under Fla. Stat. chapter 720 with 600 parcels and total annual revenues of $2,400,000. Cite the provision that governs an association of this parcel count and revenue, including any applicable threshold or exemption.',
                ],
            ],
        ],
    ],

    'us/wa' => [
        'regime' => [
            'axis' => 'regime',
            'legs' => [
                'wuciowa' => [
                    'label' => 'WUCIOA (created or opted in on/after 1 July 2018)',
                    'qualifier' => 'This association is governed by WUCIOA, RCW chapter 64.90, because it was created on or after 1 July 2018 or has opted in. Report only the RCW 64.90 provision; do not report RCW 64.38.',
                    'expect' => ['64.90'],
                ],
                'legacy_hoa' => [
                    'label' => 'Pre-WUCIOA homeowners association',
                    'qualifier' => 'This association is an older Washington homeowners association governed by the Homeowners Associations Act, RCW chapter 64.38, and has not opted into WUCIOA. Report only the RCW 64.38 provision; do not report RCW 64.90.',
                    'expect' => ['64.38'],
                ],
            ],
        ],
    ],

    'us/tx' => [
        'regime' => [
            'axis' => 'regime',
            'legs' => [
                'poa' => [
                    'label' => 'Residential POA',
                    'qualifier' => 'This association is a residential PROPERTY OWNERS ASSOCIATION governed by the Texas Residential Property Owners Protection Act, Tex. Prop. Code chapter 209. It is not a condominium. Report only the chapter 209 provision; do not report chapter 82.',
                    'expect' => ['Prop|209'],
                ],
                'condominium' => [
                    'label' => 'Condominium',
                    'qualifier' => 'This association is a CONDOMINIUM governed by the Texas Uniform Condominium Act, Tex. Prop. Code chapter 82. Report only the chapter 82 provision; do not report chapter 209.',
                    'expect' => ['Prop|82'],
                ],
            ],
        ],
    ],
];

$options = ['jurisdiction' => '', 'topics' => '', 'set' => 'regime', 'model' => 'claude-sonnet-5', 'out' => ''];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($options) as $key) {
        if (str_starts_with($arg, "--$key=")) $options[$key] = trim(substr($arg, strlen($key) + 3));
    }
}

$jKey = $options['jurisdiction'];
$setName = $options['set'];
$topicKeys = array_values(array_filter(array_map('trim', explode(',', $options['topics']))));

if ($jKey === '' || !$topicKeys) {
    fwrite(STDERR, "--jurisdiction and --topics are required.\n");
    exit(1);
}
if (!isset($PROBE_SETS[$jKey][$setName])) {
    $available = isset($PROBE_SETS[$jKey]) ? implode(', ', array_keys($PROBE_SETS[$jKey])) : '(none)';
    fwrite(STDERR, "No '$setName' probe set for $jKey. Available for $jKey: $available\n");
    exit(1);
}

$set = $PROBE_SETS[$jKey][$setName];
$axis = $set['axis'];

$rules = loadRulesJson($jKey, 'system');
if (empty($rules)) {
    fwrite(STDERR, "No rules.json for $jKey\n");
    exit(1);
}

$jurisdiction = ['key' => $jKey, 'label' => (string)($rules['jurisdiction_label'] ?? $jKey)];
$domains = jurisdictionSearchDomains($jKey, $rules);
$policy = sourceDiscoveryPolicy();
$client = makeConfiguredAiClient($options['model'], (int)$policy['web_search_timeout_secs']);
$overlays = citationRegimeOverlays($jKey);

// Baseline first so its unqualified behaviour is visible before any qualified leg runs.
$legs = ['baseline' => ['label' => 'Unqualified (current behaviour)', 'qualifier' => '']] + $set['legs'];

$results = [];
$total = count($topicKeys) * count($legs);
$done = 0;

foreach ($topicKeys as $topicKey) {
    $topics = sourceDiscoveryTopicDefinitions([$topicKey]);
    if (empty($topics)) {
        fwrite(STDERR, "skip $topicKey — not in manifest\n");
        continue;
    }

    foreach ($legs as $legKey => $leg) {
        $topic = $topics[0];
        if ($leg['qualifier'] !== '') {
            // The qualifier rides on the topic description because that is what reaches both
            // the search-query builder and the prompt's topic_description field, so the whole
            // pipeline sees the profile rather than only the final answer step.
            $topic['description'] = trim((string)($topic['description'] ?? '')) . ' ' . $leg['qualifier'];
        }

        $done++;
        fwrite(STDERR, sprintf("[%d/%d] %-34s %-14s ... ", $done, $total, $topicKey, $legKey));

        $startedAt = microtime(true);
        try {
            $search = runRetrievalSourceSearch($client, $jurisdiction, $topic, $domains);
        } catch (\Throwable $e) {
            fwrite(STDERR, 'ERROR ' . mb_substr($e->getMessage(), 0, 70) . "\n");
            $results[] = ['topic_key' => $topicKey, 'leg' => $legKey, 'error' => mb_substr($e->getMessage(), 0, 200)];
            continue;
        }

        $proposal = $search['proposal'] ?? [];
        $citation = trim((string)($proposal['citation'] ?? ''));
        $url = trim((string)($proposal['url'] ?? ''));
        $notes = trim((string)($proposal['notes'] ?? ''));

        $regimes = $citation !== '' ? citationRegimeKeys($citation) : [];
        $sections = $citation !== '' ? citationSectionSignature($citation) : [];
        $governsTopic = (string)($proposal['governs_topic'] ?? '');

        $expect = $leg['expect'] ?? [];
        $strays = array_values(array_diff($regimes, $expect, $overlays));
        $onTarget = $expect ? (array_intersect($expect, $regimes) !== [] && $strays === []) : null;

        // Confirms the proposal points at a page that actually displays the section, so a
        // clean answer cannot be credited to a hallucinated URL.
        $verified = null;
        if ($url !== '' && $citation !== '') {
            $check = verifyCandidateContainsSection($url, $citation);
            $verified = !empty($check['contains']);
        }

        $results[] = [
            'topic_key' => $topicKey,
            'leg' => $legKey,
            'leg_label' => $leg['label'],
            'axis' => $axis,
            'model_answered' => (string)($search['model'] ?? ''),
            'citation' => $citation,
            'notes' => $notes,
            'url' => $url,
            'confidence' => $proposal['confidence'] ?? null,
            'governs_topic' => $governsTopic,
            'regimes' => $regimes,
            'sections' => $sections,
            'expected_regimes' => $expect,
            'stray_regimes' => $strays,
            'on_target' => $onTarget,
            'verified' => $verified,
            'search_error' => (string)($search['error'] ?? ''),
            'input_tokens' => (int)($search['input_tokens'] ?? 0),
            'output_tokens' => (int)($search['output_tokens'] ?? 0),
            'elapsed_secs' => round(microtime(true) - $startedAt, 1),
        ];

        fwrite(STDERR, sprintf(
            "%-26s gov=%-8s conf=%-5s %s%s\n",
            mb_strimwidth(implode(',', $sections), 0, 26, '..'),
            $governsTopic !== '' ? $governsTopic : '?',
            $proposal['confidence'] ?? '?',
            $onTarget === null ? '' : ($onTarget ? 'ON-TARGET ' : 'off-target '),
            $verified === null ? '' : ($verified ? 'verified' : 'UNVERIFIED')
        ));

        if ($options['out'] !== '') {
            file_put_contents($options['out'], json_encode([
                'generated_at' => date('c'),
                'jurisdiction' => $jKey,
                'set' => $setName,
                'axis' => $axis,
                'model' => $options['model'],
                'results' => $results,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }
}

// ── Summary ──────────────────────────────────────────────────────────────────
echo "\n" . str_repeat('=', 88) . "\n";

if ($axis === 'regime') {
    $byLeg = [];
    foreach ($results as $r) {
        if (isset($r['error'])) continue;
        $byLeg[$r['leg']]['n'] = ($byLeg[$r['leg']]['n'] ?? 0) + 1;
        $byLeg[$r['leg']]['on'] = ($byLeg[$r['leg']]['on'] ?? 0) + ($r['on_target'] === true ? 1 : 0);
        $byLeg[$r['leg']]['ver'] = ($byLeg[$r['leg']]['ver'] ?? 0) + ($r['verified'] === true ? 1 : 0);
    }
    printf("%-20s %6s %12s %10s\n", 'LEG', 'N', 'ON-TARGET', 'VERIFIED');
    foreach ($byLeg as $leg => $s) {
        printf("%-20s %6d %11s %10s\n", $leg, $s['n'], $leg === 'baseline' ? 'n/a' : ($s['on'] . '/' . $s['n']), $s['ver'] . '/' . $s['n']);
    }
} else {
    // Threshold axis: the question is whether the profile moved the answer at all.
    $byTopic = [];
    foreach ($results as $r) {
        if (isset($r['error'])) continue;
        $byTopic[$r['topic_key']][$r['leg']] = implode(',', $r['sections']);
    }
    foreach ($byTopic as $topicKey => $legAnswers) {
        $clusters = [];
        foreach ($legAnswers as $leg => $sig) {
            if ($leg === 'baseline') continue;
            $clusters[$sig][] = $leg;
        }
        printf("\n%s — %d distinct answer(s) across %d profile(s)\n", $topicKey, count($clusters), count($legAnswers) - 1);
        printf("   %-22s %s\n", 'baseline', $legAnswers['baseline'] ?? '(none)');
        foreach ($clusters as $sig => $legList) {
            printf("   %-22s %s\n", implode('+', $legList), $sig === '' ? '(none)' : $sig);
        }
    }
    echo "\nDISTINCT > 1 means the profile attribute genuinely changes the governing provision,\n";
    echo "so the schema must qualify on it. DISTINCT = 1 means either no threshold exists in\n";
    echo "this state or the model ignored it — those are indistinguishable here and need a\n";
    echo "human to read the cited provision before concluding anything.\n";
}

echo str_repeat('=', 88) . "\n";
if ($options['out'] !== '') echo "Report written to {$options['out']}\n";
