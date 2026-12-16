<?php

declare(strict_types=1);

/**
 * Rebuild AI legal inserts rollout artifacts in one run.
 *
 * Outputs:
 * - docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/jurisdiction_research_scope.csv
 * - docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/ai_research_queue.csv
 * - docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/ai_research_batch_manifest.csv
 *
 * Usage:
 *   php docs_factory/utilities/regenerate_ai_legal_rollout_pack.php [batchSize]
 */

$repoRoot = realpath(__DIR__ . '/..');
if ($repoRoot === false) {
    fwrite(STDERR, "Unable to resolve repository root.\n");
    exit(1);
}

$registryPath = $repoRoot . '/jurisdictions/registry.json';
$manifestPath = $repoRoot . '/gendocs/legal_packages/manifest.json';
$catalogPath = $repoRoot . '/gendocs/legal_packages/adaptive_topic_catalog.json';
$docDir = $repoRoot . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout';
$scopePath = $docDir . '/jurisdiction_research_scope.csv';
$queuePath = $docDir . '/ai_research_queue.csv';
$batchManifestPath = $docDir . '/ai_research_batch_manifest.csv';

$batchSize = 150;
if (isset($argv[1]) && is_numeric($argv[1])) {
    $batchSize = max(25, (int)$argv[1]);
}

if (!is_dir($docDir) && !mkdir($docDir, 0775, true) && !is_dir($docDir)) {
    fwrite(STDERR, "Unable to create output directory: {$docDir}\n");
    exit(1);
}

$registryRaw = @file_get_contents($registryPath);
$registry = is_string($registryRaw) ? json_decode($registryRaw, true) : null;
$countries = is_array($registry['countries'] ?? null) ? $registry['countries'] : [];

$scopeCountries = [
    'us' => 'United States',
    'ca' => 'Canada',
    'za' => 'South Africa',
    'au' => 'Australia',
    'ae' => 'United Arab Emirates',
    'es' => 'Spain',
    'gb' => 'United Kingdom',
];

$scopeRows = [];
$scopeRows[] = [
    'jurisdiction_key',
    'country_code',
    'region_code',
    'country_label',
    'region_label',
    'in_registry',
    'source_research_status',
    'fallback_policy',
    'notes'
];
$scopeRows[] = [
    'global/default',
    'global',
    'default',
    'Global',
    'Default',
    'yes',
    'best_practice',
    'n/a',
    'Global best-practice fallback'
];
$scopeRows[] = [
    'us/default',
    'us',
    'default',
    'United States',
    'Default',
    'yes',
    'federal_or_us_wide_only',
    'fallback_to_global_default_when_blank',
    'Middle fallback layer for US'
];

foreach ($scopeCountries as $countryCode => $countryLabel) {
    if ($countryCode === 'us') {
        // Already added explicit us/default row above.
    } elseif (!isset($countries[$countryCode])) {
        $scopeRows[] = [
            $countryCode . '/default',
            $countryCode,
            'default',
            $countryLabel,
            'Default',
            'no',
            'pending_registry_setup',
            'fallback_to_global_default_when_blank',
            'Country requested but not present in registry'
        ];
        continue;
    } else {
        $resolvedCountryLabel = (string)($countries[$countryCode]['label'] ?? $countryLabel);
        $scopeRows[] = [
            $countryCode . '/default',
            $countryCode,
            'default',
            $resolvedCountryLabel,
            'Default',
            'yes',
            'country_default_review',
            'fallback_to_global_default_when_blank',
            'Country-level fallback row'
        ];
    }

    $subdivisions = $countries[$countryCode]['subdivisions'] ?? [];
    if (!is_array($subdivisions)) {
        continue;
    }
    ksort($subdivisions);

    foreach ($subdivisions as $subCode => $entry) {
        $regionLabel = (string)($entry['label'] ?? $subCode);
        $status = $countryCode === 'us' ? 'research_required' : 'research_optional_by_priority';
        $notes = $countryCode === 'us'
            ? 'Include state even when no authority found; rely on fallbacks if blank'
            : 'Include because country is in CAI scope list';

        $scopeRows[] = [
            $countryCode . '/' . $subCode,
            $countryCode,
            (string)$subCode,
            (string)($countries[$countryCode]['label'] ?? $countryLabel),
            $regionLabel,
            'yes',
            $status,
            'local_blank_falls_to_country_default_then_global_default',
            $notes,
        ];
    }
}

$scopeFile = fopen($scopePath, 'w');
if ($scopeFile === false) {
    fwrite(STDERR, "Unable to write scope file: {$scopePath}\n");
    exit(1);
}
foreach ($scopeRows as $row) {
    fputcsv($scopeFile, $row, ',', '"', '');
}
fclose($scopeFile);

$manifestRaw = @file_get_contents($manifestPath);
$manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
$topicCategories = is_array($manifest['topic_categories'] ?? null) ? $manifest['topic_categories'] : [];

$catalogRaw = @file_get_contents($catalogPath);
$catalog = is_string($catalogRaw) ? json_decode($catalogRaw, true) : null;
$catalogDefaults = is_array($catalog['defaults'] ?? null) ? $catalog['defaults'] : [];
$catalogCategoryDefaults = is_array($catalog['category_defaults'] ?? null) ? $catalog['category_defaults'] : [];
$catalogTopicOverrides = is_array($catalog['topic_overrides'] ?? null) ? $catalog['topic_overrides'] : [];

$resolveParams = static function (string $topicKey, string $category) use ($catalogDefaults, $catalogCategoryDefaults, $catalogTopicOverrides): array {
    $params = $catalogDefaults;
    if (isset($catalogCategoryDefaults[$category]) && is_array($catalogCategoryDefaults[$category])) {
        $params = array_merge($params, $catalogCategoryDefaults[$category]);
    }
    if (isset($catalogTopicOverrides[$topicKey]) && is_array($catalogTopicOverrides[$topicKey])) {
        $params = array_merge($params, $catalogTopicOverrides[$topicKey]);
    }
    return [
        'entry_purpose' => (string)($params['entry_purpose'] ?? ''),
        'placement_mode' => (string)($params['placement_mode'] ?? 'flexible'),
        'target_length_words_min' => (string)((int)($params['target_length_words_min'] ?? 80)),
        'target_length_words_max' => (string)((int)($params['target_length_words_max'] ?? 220)),
        'structure_hint' => (string)($params['structure_hint'] ?? 'single_paragraph'),
        'must_include' => implode('; ', array_values(array_filter(array_map('strval', is_array($params['must_include'] ?? null) ? $params['must_include'] : []), static function ($v) {
            return trim((string)$v) !== '';
        }))),
        'must_avoid' => implode('; ', array_values(array_filter(array_map('strval', is_array($params['must_avoid'] ?? null) ? $params['must_avoid'] : []), static function ($v) {
            return trim((string)$v) !== '';
        }))),
        'allow_conditionals' => !empty($params['allow_conditionals']) ? 'yes' : 'no',
        'conditional_max_per_entry' => (string)((int)($params['conditional_max_per_entry'] ?? 2)),
        'require_branch_self_check' => !empty($params['require_branch_self_check']) ? 'yes' : 'no',
        'variable_focus' => implode('; ', array_values(array_filter(array_map('strval', is_array($params['variable_focus'] ?? null) ? $params['variable_focus'] : []), static function ($v) {
            return trim((string)$v) !== '';
        }))),
    ];
};

$topics = [];
foreach ($topicCategories as $category => $categoryData) {
    $topicKeys = is_array($categoryData['topic_keys'] ?? null) ? $categoryData['topic_keys'] : [];
    foreach ($topicKeys as $subKey => $description) {
        $topics[] = [
            'topic_key' => $category . '/' . $subKey,
            'category' => (string)$category,
            'topic_description' => (string)$description,
            'category_description' => (string)($categoryData['description'] ?? ''),
            'context_params' => $resolveParams($category . '/' . $subKey, (string)$category),
        ];
    }
}

$queueHeader = [
    'jurisdiction_key',
    'country_code',
    'region_code',
    'country_label',
    'region_label',
    'in_registry',
    'topic_key',
    'category',
    'topic_description',
    'category_description',
    'entry_purpose',
    'placement_mode',
    'target_length_words_min',
    'target_length_words_max',
    'structure_hint',
    'must_include',
    'must_avoid',
    'allow_conditionals',
    'conditional_max_per_entry',
    'require_branch_self_check',
    'variable_focus',
    'ai_research_status',
    'ai_research_priority',
    'authority_type_expected',
    'source_found',
    'source_citation',
    'source_url',
    'source_notes',
    'draft_adaptive_topic_status',
    'target_layer',
    'fallback_policy',
    'review_status',
    'owner',
    'last_updated'
];

$today = date('Y-m-d');
$queueRows = [];

foreach (array_slice($scopeRows, 1) as $scopeRow) {
    $scopeRecord = array_combine($scopeRows[0], $scopeRow);
    if (!is_array($scopeRecord)) {
        continue;
    }

    $jKey = (string)$scopeRecord['jurisdiction_key'];
    $countryCode = (string)$scopeRecord['country_code'];
    $regionCode = (string)$scopeRecord['region_code'];
    if ($jKey === '' || $jKey === 'global/default') {
        continue;
    }

    $targetLayer = 'local';
    $expectedAuthority = 'local_or_subnational';
    $priority = 'medium';

    if ($jKey === 'us/default') {
        $targetLayer = 'us_default';
        $expectedAuthority = 'us_federal_or_us_wide';
        $priority = 'high';
    } elseif ($regionCode === 'default') {
        $targetLayer = 'country_default';
        $expectedAuthority = 'country_wide_or_best_practice';
    } elseif ($countryCode === 'us') {
        $targetLayer = 'local';
        $expectedAuthority = 'state_or_local';
        $priority = 'high';
    }

    foreach ($topics as $topic) {
        $queueRows[] = [
            $jKey,
            $countryCode,
            $regionCode,
            (string)$scopeRecord['country_label'],
            (string)$scopeRecord['region_label'],
            (string)$scopeRecord['in_registry'],
            $topic['topic_key'],
            $topic['category'],
            $topic['topic_description'],
            $topic['category_description'],
            (string)($topic['context_params']['entry_purpose'] ?? ''),
            (string)($topic['context_params']['placement_mode'] ?? 'flexible'),
            (string)($topic['context_params']['target_length_words_min'] ?? '80'),
            (string)($topic['context_params']['target_length_words_max'] ?? '220'),
            (string)($topic['context_params']['structure_hint'] ?? 'single_paragraph'),
            (string)($topic['context_params']['must_include'] ?? ''),
            (string)($topic['context_params']['must_avoid'] ?? ''),
            (string)($topic['context_params']['allow_conditionals'] ?? 'yes'),
            (string)($topic['context_params']['conditional_max_per_entry'] ?? '2'),
            (string)($topic['context_params']['require_branch_self_check'] ?? 'yes'),
            (string)($topic['context_params']['variable_focus'] ?? ''),
            'ready_for_ai_research',
            $priority,
            $expectedAuthority,
            '',
            '',
            '',
            '',
            'pending',
            $targetLayer,
            (string)$scopeRecord['fallback_policy'],
            'pending_human_review',
            '',
            $today,
        ];
    }
}

$queueFile = fopen($queuePath, 'w');
if ($queueFile === false) {
    fwrite(STDERR, "Unable to write queue file: {$queuePath}\n");
    exit(1);
}
fputcsv($queueFile, $queueHeader, ',', '"', '');
foreach ($queueRows as $row) {
    fputcsv($queueFile, $row, ',', '"', '');
}
fclose($queueFile);

$priorityOrder = ['high' => 1, 'medium' => 2, 'low' => 3];
usort($queueRows, static function (array $a, array $b) use ($priorityOrder): int {
    $priorityIdx = 22;
    $jurisdictionIdx = 0;
    $topicKeyIdx = 6;
    $pa = $priorityOrder[$a[$priorityIdx] ?? ''] ?? 9;
    $pb = $priorityOrder[$b[$priorityIdx] ?? ''] ?? 9;
    if ($pa !== $pb) {
        return $pa <=> $pb;
    }
    if (($a[$jurisdictionIdx] ?? '') !== ($b[$jurisdictionIdx] ?? '')) {
        return strcmp((string)($a[$jurisdictionIdx] ?? ''), (string)($b[$jurisdictionIdx] ?? ''));
    }
    return strcmp((string)($a[$topicKeyIdx] ?? ''), (string)($b[$topicKeyIdx] ?? ''));
});

$batches = [];
foreach ($queueRows as $index => $row) {
    $batchNumber = intdiv($index, $batchSize) + 1;
    $batchId = 'batch_' . str_pad((string)$batchNumber, 3, '0', STR_PAD_LEFT);
    if (!isset($batches[$batchId])) {
        $batches[$batchId] = ['rows' => 0, 'high' => 0, 'medium' => 0, 'jurisdictions' => []];
    }
    $batches[$batchId]['rows']++;
    if (($row[22] ?? '') === 'high') $batches[$batchId]['high']++;
    if (($row[22] ?? '') === 'medium') $batches[$batchId]['medium']++;
    $batches[$batchId]['jurisdictions'][$row[0]] = true;
}

$batchFile = fopen($batchManifestPath, 'w');
if ($batchFile === false) {
    fwrite(STDERR, "Unable to write batch manifest: {$batchManifestPath}\n");
    exit(1);
}
fputcsv($batchFile, ['batch_id', 'row_count', 'priority_profile', 'suggested_scope'], ',', '"', '');
foreach ($batches as $batchId => $stats) {
    $priorityProfile = 'high=' . $stats['high'] . '; medium=' . $stats['medium'];
    $scope = 'jurisdictions=' . count($stats['jurisdictions']) . '; rows=' . $stats['rows'];
    fputcsv($batchFile, [$batchId, $stats['rows'], $priorityProfile, $scope], ',', '"', '');
}
fclose($batchFile);

echo "Regeneration complete.\n";
echo "- scope rows (incl header): " . count($scopeRows) . "\n";
echo "- queue rows (incl header): " . (count($queueRows) + 1) . "\n";
echo "- batch manifest rows (incl header): " . (count($batches) + 1) . "\n";
echo "- batch size: {$batchSize}\n";
