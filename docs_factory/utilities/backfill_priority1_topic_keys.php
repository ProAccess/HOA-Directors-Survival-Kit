<?php

declare(strict_types=1);

/**
 * Backfill explicit topic_keys[] on Priority-1 states' rules.json sources.
 *
 * apply_priority1_section_level_sources.php populates source citations/URLs into
 * the research queue CSV, and import_priority1_queue_to_rules.php imports those
 * into rules.json — but neither ever wrote topic_keys[], so Verify Source falls
 * back to weak token-scoring instead of exact topic matching. This utility
 * derives topic_keys from the same per-topic/category maps used to build the
 * citations in the first place, matched back onto rules.json by exact citation
 * string, and writes them in place.
 *
 * Usage:
 *   php docs_factory/utilities/backfill_priority1_topic_keys.php [jurisdiction ...]
 *   php docs_factory/utilities/backfill_priority1_topic_keys.php --all
 *
 * Default (no args): processes every state below that hasn't been done yet.
 * Safe to re-run; always overwrites topic_keys with the freshly-derived set.
 */

$repoRoot = realpath(__DIR__ . '/..');
if ($repoRoot === false) {
    fwrite(STDERR, "Unable to resolve repository root.\n");
    exit(1);
}

$manifestPath = $repoRoot . '/gendocs/legal_packages/manifest.json';
$manifest = json_decode((string)file_get_contents($manifestPath), true);
if (!is_array($manifest)) {
    fwrite(STDERR, "Unable to read manifest.json\n");
    exit(1);
}

$topicsByCategory = [];
$allTopics = [];
foreach ($manifest['topic_categories'] as $cat => $data) {
    foreach (array_keys($data['topic_keys'] ?? []) as $sub) {
        $topicsByCategory[$cat][] = "$cat/$sub";
        $allTopics[] = "$cat/$sub";
    }
}

// Per-topic maps (topic_key => [citation, url]) for states with granular source registers.
$perTopicMaps = [
    'us/az' => [
        'architectural/appeal_rights' => 'A.R.S. §§ 33-1817, 33-1242',
        'architectural/approval_authority' => 'A.R.S. §§ 33-1817, 33-1242',
        'architectural/decision_timeline' => 'A.R.S. §§ 33-1817, 33-1242',
        'assessments/assessment_increase_rules' => 'A.R.S. §§ 33-1803, 33-1255',
        'assessments/regular_assessment_procedures' => 'A.R.S. §§ 33-1803, 33-1255',
        'assessments/special_assessment_procedures' => 'A.R.S. §§ 33-1803, 33-1255',
        'corp_structure/entity_type' => 'A.R.S. §§ 33-1241, 33-1801',
        'corp_structure/governing_hierarchy' => 'A.R.S. §§ 33-1213, 33-1246, 33-1817',
        'corp_structure/mutual_benefit' => 'A.R.S. §§ 33-1241, 33-1801',
        'corp_structure/quasi_government' => 'A.R.S. §§ 33-1241, 33-1242, 33-1801',
        'corp_structure/transparency' => 'A.R.S. §§ 33-1248, 33-1258, 33-1804, 33-1805',
        'disclosures/annual_disclosure' => 'A.R.S. §§ 33-1258, 33-1805',
        'disclosures/assessment_disclosure' => 'A.R.S. §§ 33-1258, 33-1805, 33-1255, 33-1803',
        'disclosures/resale_disclosure' => 'A.R.S. §§ 33-1260, 33-1806',
        'election/ballot_requirements' => 'A.R.S. §§ 33-1250, 33-1812',
        'election/candidate_eligibility' => 'A.R.S. §§ 33-1243, 33-1810',
        'election/inspector' => 'A.R.S. §§ 33-1250, 33-1812',
        'election/quorum' => 'A.R.S. § 33-1249',
        'election/timeline' => 'A.R.S. §§ 33-1248, 33-1804',
        'enforcement/adrs' => 'A.R.S. § 33-1270',
        'enforcement/due_process' => 'A.R.S. §§ 33-1242, 33-1803',
        'enforcement/fine_schedule' => 'A.R.S. §§ 33-1242, 33-1803',
        'enforcement/idrs' => 'A.R.S. § 33-1270',
        'fiduciary/business_judgment' => 'A.R.S. §§ 33-1243, 33-1811',
        'fiduciary/due_diligence' => 'A.R.S. §§ 33-1243, 33-1810',
        'fiduciary/duty_of_loyalty' => 'A.R.S. §§ 33-1243, 33-1811',
        'fiduciary/liability_exposure' => 'A.R.S. §§ 33-1243, 33-1811',
        'fiduciary/standard_of_care' => 'A.R.S. §§ 33-1243, 33-1810',
        'meetings/executive_session' => 'A.R.S. §§ 33-1248, 33-1804',
        'meetings/member_participation' => 'A.R.S. §§ 33-1248, 33-1804',
        'meetings/minutes_requirement' => 'A.R.S. §§ 33-1248, 33-1804',
        'meetings/notice_requirement' => 'A.R.S. §§ 33-1248, 33-1804',
        'meetings/overview' => 'A.R.S. §§ 33-1248, 33-1804',
        'reserves/disclosure' => 'A.R.S. §§ 33-1258, 33-1805',
        'reserves/funding_standard' => 'A.R.S. §§ 33-1255, 33-1803',
        'reserves/study_requirement' => 'A.R.S. §§ 33-1255, 33-1803, 33-1258, 33-1805',
        'rules/amendment_procedures' => 'A.R.S. §§ 33-1246, 33-1817',
        'rules/enforcement_consistency' => 'A.R.S. §§ 33-1242, 33-1803',
    ],
    'us/or' => [
        'architectural/appeal_rights' => 'ORS §§ 94.630, 94.635, 100.405, 100.415',
        'architectural/approval_authority' => 'ORS §§ 94.630, 94.635, 100.405, 100.415',
        'architectural/decision_timeline' => 'ORS §§ 94.635, 94.650, 100.407, 100.425',
        'assessments/assessment_increase_rules' => 'ORS §§ 94.645, 94.704, 100.483, 100.530',
        'assessments/regular_assessment_procedures' => 'ORS §§ 94.645, 94.704, 100.483, 100.530',
        'assessments/special_assessment_procedures' => 'ORS §§ 94.704, 94.709, 100.530, 100.450',
        'corp_structure/entity_type' => 'ORS §§ 94.625, 94.550, 100.405',
        'corp_structure/governing_hierarchy' => 'ORS §§ 94.770, 94.580, 94.635, 100.122, 100.410, 100.415',
        'corp_structure/mutual_benefit' => 'ORS §§ 94.625, 100.405',
        'corp_structure/quasi_government' => 'ORS §§ 94.560, 94.630, 100.405',
        'corp_structure/transparency' => 'ORS §§ 94.644, 94.650, 94.670, 100.420, 100.407, 100.480',
        'disclosures/annual_disclosure' => 'ORS §§ 94.670, 100.480, 100.260',
        'disclosures/assessment_disclosure' => 'ORS §§ 94.670, 94.709, 100.480, 100.450',
        'disclosures/resale_disclosure' => 'ORS §§ 94.670, 100.480, 100.725',
        'election/ballot_requirements' => 'ORS §§ 94.647, 94.660, 94.661, 100.425, 100.427, 100.428',
        'election/candidate_eligibility' => 'ORS §§ 94.639, 94.640, 100.416, 100.417',
        'election/inspector' => 'ORS §§ 94.647, 100.425',
        'election/quorum' => 'ORS §§ 94.655, 100.408',
        'election/timeline' => 'ORS §§ 94.650, 94.647, 100.407, 100.425',
        'enforcement/adrs' => 'ORS §§ 94.630(4), 100.405(11)',
        'enforcement/due_process' => 'ORS §§ 94.630, 100.405',
        'enforcement/fine_schedule' => 'ORS §§ 94.630, 100.405',
        'enforcement/idrs' => 'ORS §§ 94.630(4), 100.405(11)',
        'fiduciary/business_judgment' => 'ORS §§ 94.640, 100.417',
        'fiduciary/due_diligence' => 'ORS §§ 94.640, 100.417',
        'fiduciary/duty_of_loyalty' => 'ORS §§ 94.640, 100.417',
        'fiduciary/liability_exposure' => 'ORS §§ 94.640, 100.417',
        'fiduciary/standard_of_care' => 'ORS §§ 94.640, 100.417',
        'meetings/executive_session' => 'ORS §§ 94.644, 100.420',
        'meetings/member_participation' => 'ORS §§ 94.644, 94.650, 100.420, 100.407',
        'meetings/minutes_requirement' => 'ORS §§ 94.644, 100.420',
        'meetings/notice_requirement' => 'ORS §§ 94.644, 94.650, 100.420, 100.407',
        'meetings/overview' => 'ORS §§ 94.644, 94.650, 100.420, 100.407',
        'reserves/disclosure' => 'ORS §§ 94.595, 94.670, 100.175, 100.480',
        'reserves/funding_standard' => 'ORS §§ 94.595, 100.175',
        'reserves/study_requirement' => 'ORS §§ 94.595, 100.175',
        'rules/amendment_procedures' => 'ORS §§ 94.630, 94.635, 100.410, 100.415',
        'rules/enforcement_consistency' => 'ORS §§ 94.630, 100.405',
    ],
    'us/ut' => [
        'architectural/appeal_rights' => 'Utah Code §§ 57-8-8.1, 57-8a-208',
        'architectural/approval_authority' => 'Utah Code §§ 57-8-8.1, 57-8a-208',
        'architectural/decision_timeline' => 'Utah Code §§ 57-8-42, 57-8a-208',
        'assessments/assessment_increase_rules' => 'Utah Code §§ 57-8-24, 57-8-44, 57-8a-301',
        'assessments/regular_assessment_procedures' => 'Utah Code §§ 57-8-24, 57-8-44, 57-8a-301',
        'assessments/special_assessment_procedures' => 'Utah Code §§ 57-8-24, 57-8-44, 57-8a-301',
        'corp_structure/entity_type' => 'Utah Code §§ 57-8-40, 57-8a-101',
        'corp_structure/governing_hierarchy' => 'Utah Code §§ 57-8-40, 57-8a-102',
        'corp_structure/mutual_benefit' => 'Utah Code §§ 57-8-40, 57-8a-101',
        'corp_structure/quasi_government' => 'Utah Code §§ 57-8-40, 57-8a-101',
        'corp_structure/transparency' => 'Utah Code §§ 57-8-17, 57-8-57, 57-8a-227, 57-8a-217',
        'disclosures/annual_disclosure' => 'Utah Code §§ 57-8-17, 57-8a-227',
        'disclosures/assessment_disclosure' => 'Utah Code §§ 57-8-44, 57-8a-301',
        'disclosures/resale_disclosure' => 'Utah Code §§ 57-8-6.1, 57-8-54, 57-8a-227',
        'election/ballot_requirements' => 'Utah Code §§ 57-8-57, 57-8a-227',
        'election/candidate_eligibility' => 'Utah Code §§ 57-8-59, 57-8a-501',
        'election/inspector' => 'Utah Code §§ 57-8-57, 57-8a-227',
        'election/quorum' => 'Utah Code §§ 57-8-57, 57-8a-227',
        'election/timeline' => 'Utah Code §§ 57-8-42, 57-8-57, 57-8a-217, 57-8a-227',
        'enforcement/adrs' => 'Utah Code §§ 57-8-38, 57-8a-208',
        'enforcement/due_process' => 'Utah Code §§ 57-8-42, 57-8-52, 57-8a-208',
        'enforcement/fine_schedule' => 'Utah Code §§ 57-8-37, 57-8-52, 57-8a-208',
        'enforcement/idrs' => 'Utah Code §§ 57-8-38, 57-8a-208',
        'fiduciary/business_judgment' => 'Utah Code §§ 57-8-58, 57-8a-501',
        'fiduciary/due_diligence' => 'Utah Code §§ 57-8-58, 57-8a-501',
        'fiduciary/duty_of_loyalty' => 'Utah Code §§ 57-8-58, 57-8a-501',
        'fiduciary/liability_exposure' => 'Utah Code §§ 57-8-58, 57-8a-501',
        'fiduciary/standard_of_care' => 'Utah Code §§ 57-8-58, 57-8a-501',
        'meetings/executive_session' => 'Utah Code §§ 57-8-57, 57-8a-217',
        'meetings/member_participation' => 'Utah Code §§ 57-8-57, 57-8a-217',
        'meetings/minutes_requirement' => 'Utah Code §§ 57-8-57, 57-8a-217',
        'meetings/notice_requirement' => 'Utah Code §§ 57-8-42, 57-8-57, 57-8a-217',
        'meetings/overview' => 'Utah Code §§ 57-8-57, 57-8a-217',
        'reserves/disclosure' => 'Utah Code §§ 57-8-7.5, 57-8a-211',
        'reserves/funding_standard' => 'Utah Code §§ 57-8-7.5, 57-8a-211',
        'reserves/study_requirement' => 'Utah Code §§ 57-8-7.5, 57-8a-211',
        'rules/amendment_procedures' => 'Utah Code §§ 57-8-15, 57-8-16, 57-8a-208',
        'rules/enforcement_consistency' => 'Utah Code §§ 57-8-8.1, 57-8a-208',
    ],
];

// Category-prefix maps (category/ => citation) for states with one source per category.
$categoryMaps = [
    'us/co' => [
        'architectural/' => 'C.R.S. §§ 38-33.3-302, 38-33.3-209.5, 38-33.3-123',
        'assessments/' => 'C.R.S. §§ 38-33.3-316, 38-33.3-209.4, 38-33.3-317',
        'corp_structure/' => 'C.R.S. §§ 38-33.3-302, 38-33.3-303, 38-33.3-209.5',
        'disclosures/' => 'C.R.S. §§ 38-33.3-317, 38-33.3-209.4, 38-33.3-316',
        'election/' => 'C.R.S. §§ 38-33.3-308, 38-33.3-310, 38-33.3-310.5',
        'enforcement/' => 'C.R.S. §§ 38-33.3-123, 38-33.3-209.5, 38-33.3-302',
        'fiduciary/' => 'C.R.S. §§ 38-33.3-303, 38-33.3-302, 38-33.3-209.5',
        'meetings/' => 'C.R.S. §§ 38-33.3-308, 38-33.3-310, 38-33.3-317',
        'reserves/' => 'C.R.S. §§ 38-33.3-209.4, 38-33.3-317, 38-33.3-316',
        'rules/' => 'C.R.S. §§ 38-33.3-209.5, 38-33.3-302, 38-33.3-123',
    ],
    'us/va' => [
        'architectural/' => 'Va. Code §§ 55.1-1805, 55.1-1819, 55.1-1959',
        'assessments/' => 'Va. Code §§ 55.1-1819, 55.1-1959, 55.1-1965',
        'corp_structure/' => 'Va. Code §§ 55.1-1815, 55.1-1816, 55.1-1941',
        'disclosures/' => 'Va. Code §§ 55.1-1820, 55.1-1999, 55.1-1965',
        'election/' => 'Va. Code §§ 55.1-1816, 55.1-1817, 55.1-1942',
        'enforcement/' => 'Va. Code §§ 55.1-1819, 55.1-1959, 55.1-1821',
        'fiduciary/' => 'Va. Code §§ 55.1-1815, 55.1-1816, 55.1-1941',
        'meetings/' => 'Va. Code §§ 55.1-1816, 55.1-1817, 55.1-1942',
        'reserves/' => 'Va. Code §§ 55.1-1826, 55.1-1965',
        'rules/' => 'Va. Code §§ 55.1-1819, 55.1-1821, 55.1-1959',
    ],
    'us/nc' => [
        'architectural/' => 'N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102',
        'assessments/' => 'N.C. Gen. Stat. §§ 47F-3-115, 47F-3-116, 47C-3-115',
        'corp_structure/' => 'N.C. Gen. Stat. §§ 47F-3-103, 47C-3-103',
        'disclosures/' => 'N.C. Gen. Stat. §§ 47F-3-118, 47F-4-109, 47C-3-118, 47C-4-109',
        'election/' => 'N.C. Gen. Stat. §§ 47F-3-108, 47F-3-110, 47C-3-108, 47C-3-110',
        'enforcement/' => 'N.C. Gen. Stat. §§ 47F-3-107.1, 47F-3-107.2, 47C-3-102',
        'fiduciary/' => 'N.C. Gen. Stat. §§ 47F-3-103, 47F-3-118, 47C-3-103',
        'meetings/' => 'N.C. Gen. Stat. §§ 47F-3-108, 47F-3-109, 47C-3-108',
        'reserves/' => 'N.C. Gen. Stat. §§ 47F-3-114, 47F-3-118, 47C-3-114',
        'rules/' => 'N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102',
    ],
    'us/wa' => [
        'architectural/' => 'RCW §§ 64.38.020, 64.38.050, 64.90.405, 64.90.470',
        'assessments/' => 'RCW §§ 64.38.100, 64.90.525, 64.90.530',
        'corp_structure/' => 'RCW §§ 64.38.025, 64.90.405, 64.90.410',
        'disclosures/' => 'RCW §§ 64.38.045, 64.90.495, 64.90.640',
        'election/' => 'RCW §§ 64.38.035, 64.38.040, 64.90.445, 64.90.455',
        'enforcement/' => 'RCW §§ 64.38.050, 64.90.470, 64.90.485',
        'fiduciary/' => 'RCW §§ 64.38.025, 64.90.405, 64.90.410',
        'meetings/' => 'RCW §§ 64.38.035, 64.38.040, 64.90.445',
        'reserves/' => 'RCW §§ 64.38.070, 64.90.525, 64.90.530',
        'rules/' => 'RCW §§ 64.38.020, 64.38.050, 64.90.470',
    ],
    'us/nv' => [
        'architectural/' => 'NRS §§ 116.3103, 116.31031, 116.31034, 116.4117',
        'assessments/' => 'NRS §§ 116.3115, 116.31151, 116.31152, 116.4109',
        'corp_structure/' => 'NRS §§ 116.3103, 116.31085',
        'disclosures/' => 'NRS §§ 116.31151, 116.4109, 116.4117',
        'election/' => 'NRS §§ 116.31034, 116.3108, 116.31083',
        'enforcement/' => 'NRS §§ 116.31031, 116.4117, 116.31184',
        'fiduciary/' => 'NRS §§ 116.3103, 116.31085',
        'meetings/' => 'NRS §§ 116.3108, 116.31083, 116.31085',
        'reserves/' => 'NRS §§ 116.31151, 116.31152, 116.3115',
        'rules/' => 'NRS §§ 116.31031, 116.4117',
    ],
];

/** Build citation => [topic_keys] reverse index for one state. */
function buildReverseIndex(?array $perTopicMap, ?array $categoryMap, array $topicsByCategory): array
{
    // Manifest renames since these per-topic maps were authored. Safe 1:1 aliases
    // only (same underlying concept) — genuinely new/uncovered topics are left
    // unmapped so they surface as MISSING rather than silently guessed at.
    $topicRenames = [
        'reserves/disclosure' => 'reserves/disclosures',
    ];

    $index = [];
    if ($perTopicMap !== null) {
        foreach ($perTopicMap as $topic => $citation) {
            $topic = $topicRenames[$topic] ?? $topic;
            $index[$citation][] = $topic;
        }
    }
    if ($categoryMap !== null) {
        foreach ($categoryMap as $prefix => $citation) {
            $cat = rtrim($prefix, '/');
            foreach (($topicsByCategory[$cat] ?? []) as $topic) {
                $index[$citation][] = $topic;
            }
        }
    }
    return $index;
}

$allStates = array_unique(array_merge(array_keys($perTopicMaps), array_keys($categoryMaps)));

$args = array_slice($argv, 1);
$targets = ($args === [] || $args === ['--all']) ? $allStates : array_map(static fn($j) => 'us/' . strtolower(str_replace('us/', '', $j)), $args);

$summary = [];
foreach ($targets as $jKey) {
    if (!in_array($jKey, $allStates, true)) {
        fwrite(STDERR, "Skip {$jKey}: no source map defined in this utility.\n");
        continue;
    }
    $region = substr($jKey, 3);
    $rulesPath = $repoRoot . "/gendocs/legal_packages/jurisdictions/us/{$region}/rules.json";
    if (!is_file($rulesPath)) {
        fwrite(STDERR, "Skip {$jKey}: {$rulesPath} not found.\n");
        continue;
    }

    $reverseIndex = buildReverseIndex($perTopicMaps[$jKey] ?? null, $categoryMaps[$jKey] ?? null, $topicsByCategory);

    $rules = json_decode((string)file_get_contents($rulesPath), true);
    if (!is_array($rules) || !isset($rules['sources'])) {
        fwrite(STDERR, "Skip {$jKey}: invalid rules.json.\n");
        continue;
    }

    $unmatched = [];
    foreach ($rules['sources'] as &$source) {
        $citation = (string)($source['citation'] ?? '');
        if (!isset($reverseIndex[$citation])) {
            $unmatched[] = $citation;
            continue;
        }
        $source['topic_keys'] = $reverseIndex[$citation];
    }
    unset($source);

    if ($unmatched !== []) {
        fwrite(STDERR, "Skip {$jKey}: unmatched citation(s), no write:\n  - " . implode("\n  - ", $unmatched) . "\n");
        continue;
    }

    file_put_contents($rulesPath, json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    $tagged = [];
    foreach ($rules['sources'] as $s) {
        foreach (($s['topic_keys'] ?? []) as $tk) $tagged[$tk] = true;
    }
    $missing = array_diff($allTopics, array_keys($tagged));
    $dupeCheck = [];
    $dupes = [];
    foreach ($rules['sources'] as $s) {
        foreach (($s['topic_keys'] ?? []) as $tk) {
            if (isset($dupeCheck[$tk])) $dupes[] = $tk;
            $dupeCheck[$tk] = true;
        }
    }

    $summary[$jKey] = [
        'sources' => count($rules['sources']),
        'tagged_topics' => count($tagged),
        'total_topics' => count($allTopics),
        'missing' => $missing,
        'duplicates' => array_unique($dupes),
    ];
}

foreach ($summary as $jKey => $s) {
    echo strtoupper($jKey) . ": sources={$s['sources']} tagged={$s['tagged_topics']}/{$s['total_topics']}";
    if ($s['missing']) echo " MISSING=" . implode(',', $s['missing']);
    if ($s['duplicates']) echo " DUPLICATES=" . implode(',', $s['duplicates']);
    echo "\n";
}
