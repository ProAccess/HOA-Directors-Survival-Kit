<?php

declare(strict_types=1);

/**
 * Apply section-level source drafts to the Priority-1 US source research queue.
 *
 * Usage:
 *   php docs_factory/utilities/apply_priority1_section_level_sources.php
 *
 * Input:
 *   docs_factory/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv
 *
 * Output:
 *   Overwrites the same CSV in place.
 */

$repoRoot = realpath(__DIR__ . '/..');
if ($repoRoot === false) {
    fwrite(STDERR, "Unable to resolve repository root.\n");
    exit(1);
}

$queuePath = $repoRoot . '/Documentation/AI_Jurisdiction_Context_Engine_Rollout/us_source_research_queue_priority1.csv';
if (!is_file($queuePath)) {
    fwrite(STDERR, "Queue not found: {$queuePath}\n");
    exit(1);
}

$rows = array_map('str_getcsv', file($queuePath, FILE_IGNORE_NEW_LINES));
if ($rows === false || count($rows) < 2) {
    fwrite(STDERR, "Unable to read queue CSV.\n");
    exit(1);
}

$header = array_shift($rows);
$index = array_flip($header);
foreach (['jurisdiction_key', 'topic_key', 'source_citation', 'source_url', 'source_found', 'source_notes'] as $column) {
    if (!isset($index[$column])) {
        fwrite(STDERR, "Missing column: {$column}\n");
        exit(1);
    }
}

$azMap = [
    'architectural/appeal_rights' => ['A.R.S. §§ 33-1817, 33-1242', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01817.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm'],
    'architectural/approval_authority' => ['A.R.S. §§ 33-1817, 33-1242', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01817.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm'],
    'architectural/decision_timeline' => ['A.R.S. §§ 33-1817, 33-1242', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01817.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm'],
    'assessments/assessment_increase_rules' => ['A.R.S. §§ 33-1803, 33-1255', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm'],
    'assessments/regular_assessment_procedures' => ['A.R.S. §§ 33-1803, 33-1255', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm'],
    'assessments/special_assessment_procedures' => ['A.R.S. §§ 33-1803, 33-1255', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm'],
    'corp_structure/entity_type' => ['A.R.S. §§ 33-1241, 33-1801', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01241.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01801.htm'],
    'corp_structure/governing_hierarchy' => ['A.R.S. §§ 33-1213, 33-1246, 33-1817', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01213.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01246.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01817.htm'],
    'corp_structure/mutual_benefit' => ['A.R.S. §§ 33-1241, 33-1801', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01241.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01801.htm'],
    'corp_structure/quasi_government' => ['A.R.S. §§ 33-1241, 33-1242, 33-1801', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01241.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01801.htm'],
    'corp_structure/transparency' => ['A.R.S. §§ 33-1248, 33-1258, 33-1804, 33-1805', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01258.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01805.htm'],
    'disclosures/annual_disclosure' => ['A.R.S. §§ 33-1258, 33-1805', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01258.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01805.htm'],
    'disclosures/assessment_disclosure' => ['A.R.S. §§ 33-1258, 33-1805, 33-1255, 33-1803', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01258.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01805.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm'],
    'disclosures/resale_disclosure' => ['A.R.S. §§ 33-1260, 33-1806', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01260.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01806.htm'],
    'election/ballot_requirements' => ['A.R.S. §§ 33-1250, 33-1812', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01250.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01812.htm'],
    'election/candidate_eligibility' => ['A.R.S. §§ 33-1243, 33-1810', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01810.htm'],
    'election/inspector' => ['A.R.S. §§ 33-1250, 33-1812', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01250.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01812.htm'],
    'election/quorum' => ['A.R.S. § 33-1249', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01249.htm'],
    'election/timeline' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'enforcement/adrs' => ['A.R.S. § 33-1270', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01270.htm'],
    'enforcement/due_process' => ['A.R.S. §§ 33-1242, 33-1803', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm'],
    'enforcement/fine_schedule' => ['A.R.S. §§ 33-1242, 33-1803', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm'],
    'enforcement/idrs' => ['A.R.S. § 33-1270', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01270.htm'],
    'fiduciary/business_judgment' => ['A.R.S. §§ 33-1243, 33-1811', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01811.htm'],
    'fiduciary/due_diligence' => ['A.R.S. §§ 33-1243, 33-1810', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01810.htm'],
    'fiduciary/duty_of_loyalty' => ['A.R.S. §§ 33-1243, 33-1811', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01811.htm'],
    'fiduciary/liability_exposure' => ['A.R.S. §§ 33-1243, 33-1811', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01811.htm'],
    'fiduciary/standard_of_care' => ['A.R.S. §§ 33-1243, 33-1810', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01243.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01810.htm'],
    'meetings/executive_session' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'meetings/member_participation' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'meetings/minutes_requirement' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'meetings/notice_requirement' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'meetings/overview' => ['A.R.S. §§ 33-1248, 33-1804', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01248.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01804.htm'],
    'reserves/disclosure' => ['A.R.S. §§ 33-1258, 33-1805', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01258.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01805.htm'],
    'reserves/funding_standard' => ['A.R.S. §§ 33-1255, 33-1803', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm'],
    'reserves/study_requirement' => ['A.R.S. §§ 33-1255, 33-1803, 33-1258, 33-1805', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01255.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01258.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01805.htm'],
    'rules/amendment_procedures' => ['A.R.S. §§ 33-1246, 33-1817', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01246.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01817.htm'],
    'rules/enforcement_consistency' => ['A.R.S. §§ 33-1242, 33-1803', 'https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01242.htm | https://www.azleg.gov/viewdocument/?docName=https://www.azleg.gov/ars/33/01803.htm'],
];

$orMap = [
    'architectural/appeal_rights' => ['ORS §§ 94.630, 94.635, 100.405, 100.415', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'architectural/approval_authority' => ['ORS §§ 94.630, 94.635, 100.405, 100.415', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'architectural/decision_timeline' => ['ORS §§ 94.635, 94.650, 100.407, 100.425', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'assessments/assessment_increase_rules' => ['ORS §§ 94.645, 94.704, 100.483, 100.530', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'assessments/regular_assessment_procedures' => ['ORS §§ 94.645, 94.704, 100.483, 100.530', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'assessments/special_assessment_procedures' => ['ORS §§ 94.704, 94.709, 100.530, 100.450', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'corp_structure/entity_type' => ['ORS §§ 94.625, 94.550, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'corp_structure/governing_hierarchy' => ['ORS §§ 94.770, 94.580, 94.635, 100.122, 100.410, 100.415', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'corp_structure/mutual_benefit' => ['ORS §§ 94.625, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'corp_structure/quasi_government' => ['ORS §§ 94.560, 94.630, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'corp_structure/transparency' => ['ORS §§ 94.644, 94.650, 94.670, 100.420, 100.407, 100.480', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'disclosures/annual_disclosure' => ['ORS §§ 94.670, 100.480, 100.260', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'disclosures/assessment_disclosure' => ['ORS §§ 94.670, 94.709, 100.480, 100.450', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'disclosures/resale_disclosure' => ['ORS §§ 94.670, 100.480, 100.725', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'election/ballot_requirements' => ['ORS §§ 94.647, 94.660, 94.661, 100.425, 100.427, 100.428', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'election/candidate_eligibility' => ['ORS §§ 94.639, 94.640, 100.416, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'election/inspector' => ['ORS §§ 94.647, 100.425', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'election/quorum' => ['ORS §§ 94.655, 100.408', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'election/timeline' => ['ORS §§ 94.650, 94.647, 100.407, 100.425', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'enforcement/adrs' => ['ORS §§ 94.630(4), 100.405(11)', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'enforcement/due_process' => ['ORS §§ 94.630, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'enforcement/fine_schedule' => ['ORS §§ 94.630, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'enforcement/idrs' => ['ORS §§ 94.630(4), 100.405(11)', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'fiduciary/business_judgment' => ['ORS §§ 94.640, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'fiduciary/due_diligence' => ['ORS §§ 94.640, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'fiduciary/duty_of_loyalty' => ['ORS §§ 94.640, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'fiduciary/liability_exposure' => ['ORS §§ 94.640, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'fiduciary/standard_of_care' => ['ORS §§ 94.640, 100.417', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'meetings/executive_session' => ['ORS §§ 94.644, 100.420', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'meetings/member_participation' => ['ORS §§ 94.644, 94.650, 100.420, 100.407', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'meetings/minutes_requirement' => ['ORS §§ 94.644, 100.420', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'meetings/notice_requirement' => ['ORS §§ 94.644, 94.650, 100.420, 100.407', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'meetings/overview' => ['ORS §§ 94.644, 94.650, 100.420, 100.407', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'reserves/disclosure' => ['ORS §§ 94.595, 94.670, 100.175, 100.480', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'reserves/funding_standard' => ['ORS §§ 94.595, 100.175', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'reserves/study_requirement' => ['ORS §§ 94.595, 100.175', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'rules/amendment_procedures' => ['ORS §§ 94.630, 94.635, 100.410, 100.415', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html'],
    'rules/enforcement_consistency' => ['ORS §§ 94.630, 100.405', 'https://www.oregonlegislature.gov/bills_laws/ors/ors094.html | https://www.oregonlegislature.gov/bills_laws/ors/ors100.html']
];

$utMap = [
    'architectural/appeal_rights' => ['Utah Code §§ 57-8-8.1, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'architectural/approval_authority' => ['Utah Code §§ 57-8-8.1, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'architectural/decision_timeline' => ['Utah Code §§ 57-8-42, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'assessments/assessment_increase_rules' => ['Utah Code §§ 57-8-24, 57-8-44, 57-8a-301', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'assessments/regular_assessment_procedures' => ['Utah Code §§ 57-8-24, 57-8-44, 57-8a-301', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'assessments/special_assessment_procedures' => ['Utah Code §§ 57-8-24, 57-8-44, 57-8a-301', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'corp_structure/entity_type' => ['Utah Code §§ 57-8-40, 57-8a-101', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'corp_structure/governing_hierarchy' => ['Utah Code §§ 57-8-40, 57-8a-102', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'corp_structure/mutual_benefit' => ['Utah Code §§ 57-8-40, 57-8a-101', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'corp_structure/quasi_government' => ['Utah Code §§ 57-8-40, 57-8a-101', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'corp_structure/transparency' => ['Utah Code §§ 57-8-17, 57-8-57, 57-8a-227, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'disclosures/annual_disclosure' => ['Utah Code §§ 57-8-17, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'disclosures/assessment_disclosure' => ['Utah Code §§ 57-8-44, 57-8a-301', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'disclosures/resale_disclosure' => ['Utah Code §§ 57-8-6.1, 57-8-54, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'election/ballot_requirements' => ['Utah Code §§ 57-8-57, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'election/candidate_eligibility' => ['Utah Code §§ 57-8-59, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'election/inspector' => ['Utah Code §§ 57-8-57, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'election/quorum' => ['Utah Code §§ 57-8-57, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'election/timeline' => ['Utah Code §§ 57-8-42, 57-8-57, 57-8a-217, 57-8a-227', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'enforcement/adrs' => ['Utah Code §§ 57-8-38, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'enforcement/due_process' => ['Utah Code §§ 57-8-42, 57-8-52, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'enforcement/fine_schedule' => ['Utah Code §§ 57-8-37, 57-8-52, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'enforcement/idrs' => ['Utah Code §§ 57-8-38, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'fiduciary/business_judgment' => ['Utah Code §§ 57-8-58, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'fiduciary/due_diligence' => ['Utah Code §§ 57-8-58, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'fiduciary/duty_of_loyalty' => ['Utah Code §§ 57-8-58, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'fiduciary/liability_exposure' => ['Utah Code §§ 57-8-58, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'fiduciary/standard_of_care' => ['Utah Code §§ 57-8-58, 57-8a-501', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'meetings/executive_session' => ['Utah Code §§ 57-8-57, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'meetings/member_participation' => ['Utah Code §§ 57-8-57, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'meetings/minutes_requirement' => ['Utah Code §§ 57-8-57, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'meetings/notice_requirement' => ['Utah Code §§ 57-8-42, 57-8-57, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'meetings/overview' => ['Utah Code §§ 57-8-57, 57-8a-217', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'reserves/disclosure' => ['Utah Code §§ 57-8-7.5, 57-8a-211', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'reserves/funding_standard' => ['Utah Code §§ 57-8-7.5, 57-8a-211', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'reserves/study_requirement' => ['Utah Code §§ 57-8-7.5, 57-8a-211', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'rules/amendment_procedures' => ['Utah Code §§ 57-8-15, 57-8-16, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html'],
    'rules/enforcement_consistency' => ['Utah Code §§ 57-8-8.1, 57-8a-208', 'https://le.utah.gov/xcode/Title57/Chapter8a/57-8a.html | https://le.utah.gov/xcode/Title57/Chapter8/57-8.html']
];

$flCategoryMap = [
    'architectural/' => ['Fla. Stat. §§ 720.3035, 718.113', 'https://www.flsenate.gov/Laws/Statutes/2025/720.3035 | https://www.flsenate.gov/Laws/Statutes/2025/718.113'],
    'assessments/' => ['Fla. Stat. §§ 720.308, 718.116', 'https://www.flsenate.gov/Laws/Statutes/2025/720.308 | https://www.flsenate.gov/Laws/Statutes/2025/718.116'],
    'corp_structure/' => ['Fla. Stat. §§ 720.303, 720.306, 718.111, 718.112', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/720.306 | https://www.flsenate.gov/Laws/Statutes/2025/718.111 | https://www.flsenate.gov/Laws/Statutes/2025/718.112'],
    'disclosures/' => ['Fla. Stat. §§ 720.303, 720.401, 718.111, 718.503', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/720.401 | https://www.flsenate.gov/Laws/Statutes/2025/718.111 | https://www.flsenate.gov/Laws/Statutes/2025/718.503'],
    'election/' => ['Fla. Stat. §§ 720.306, 718.112', 'https://www.flsenate.gov/Laws/Statutes/2025/720.306 | https://www.flsenate.gov/Laws/Statutes/2025/718.112'],
    'enforcement/' => ['Fla. Stat. §§ 720.305, 718.303', 'https://www.flsenate.gov/Laws/Statutes/2025/720.305 | https://www.flsenate.gov/Laws/Statutes/2025/718.303'],
    'fiduciary/' => ['Fla. Stat. §§ 720.303, 718.111', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/718.111'],
    'meetings/' => ['Fla. Stat. §§ 720.303, 720.306, 718.111, 718.112', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/720.306 | https://www.flsenate.gov/Laws/Statutes/2025/718.111 | https://www.flsenate.gov/Laws/Statutes/2025/718.112'],
    'reserves/' => ['Fla. Stat. §§ 720.303, 718.111, 718.112', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/718.111 | https://www.flsenate.gov/Laws/Statutes/2025/718.112'],
    'rules/' => ['Fla. Stat. §§ 720.303, 720.306, 718.112, 718.303', 'https://www.flsenate.gov/Laws/Statutes/2025/720.303 | https://www.flsenate.gov/Laws/Statutes/2025/720.306 | https://www.flsenate.gov/Laws/Statutes/2025/718.112 | https://www.flsenate.gov/Laws/Statutes/2025/718.303'],
];

$flSpecialMap = [
    'disclosures/assessment_disclosure' => ['Fla. Stat. §§ 720.308, 718.116, 720.401, 718.503', 'https://www.flsenate.gov/Laws/Statutes/2025/720.308 | https://www.flsenate.gov/Laws/Statutes/2025/718.116 | https://www.flsenate.gov/Laws/Statutes/2025/720.401 | https://www.flsenate.gov/Laws/Statutes/2025/718.503'],
];

$resolveFlSource = static function (string $topic) use ($flSpecialMap, $flCategoryMap): ?array {
    if (isset($flSpecialMap[$topic])) {
        return $flSpecialMap[$topic];
    }
    foreach ($flCategoryMap as $prefix => $mapped) {
        if (str_starts_with($topic, $prefix)) {
            return $mapped;
        }
    }
    return null;
};

$stateCategoryMaps = [
    'us/tx' => [
        'note' => 'Section-level draft mapping for TX; verify exact subsection applicability during human legal review.',
        'map' => [
            'architectural/' => ['Tex. Prop. Code §§ 202.004, 209.00505, 209.0051, 82.102', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.202.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'assessments/' => ['Tex. Prop. Code §§ 209.005, 209.0051, 209.0052, 82.113, 82.157', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'corp_structure/' => ['Tex. Prop. Code §§ 209.0051, 82.102, 82.103, 82.108', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'disclosures/' => ['Tex. Prop. Code §§ 209.005, 209.0051, 82.111, 82.157, 82.159', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'election/' => ['Tex. Prop. Code §§ 209.0056, 209.0058, 209.0059, 82.103, 82.108', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'enforcement/' => ['Tex. Prop. Code §§ 202.004, 209.006, 209.007, 82.102', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.202.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'fiduciary/' => ['Tex. Prop. Code §§ 209.0051, 82.103, 82.108', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'meetings/' => ['Tex. Prop. Code §§ 209.0051, 209.0058, 209.0059, 82.108', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'reserves/' => ['Tex. Prop. Code §§ 209.005, 209.0051, 82.157', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
            'rules/' => ['Tex. Prop. Code §§ 202.004, 209.00505, 209.0051, 82.102', 'https://statutes.capitol.texas.gov/Docs/PR/htm/PR.202.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.209.htm | https://statutes.capitol.texas.gov/Docs/PR/htm/PR.82.htm'],
        ],
    ],
    'us/nv' => [
        'note' => 'Section-level draft mapping for NV; verify exact subsection applicability during human legal review.',
        'map' => [
            'architectural/' => ['NRS §§ 116.3103, 116.31031, 116.31034, 116.4117', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'assessments/' => ['NRS §§ 116.3115, 116.31151, 116.31152, 116.4109', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'corp_structure/' => ['NRS §§ 116.3103, 116.31085', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'disclosures/' => ['NRS §§ 116.31151, 116.4109, 116.4117', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'election/' => ['NRS §§ 116.31034, 116.3108, 116.31083', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'enforcement/' => ['NRS §§ 116.31031, 116.4117, 116.31184', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'fiduciary/' => ['NRS §§ 116.3103, 116.31085', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'meetings/' => ['NRS §§ 116.3108, 116.31083, 116.31085', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'reserves/' => ['NRS §§ 116.31151, 116.31152, 116.3115', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
            'rules/' => ['NRS §§ 116.31031, 116.4117', 'https://www.leg.state.nv.us/NRS/NRS-116.html | https://www.leg.state.nv.us/NRS/NRS-117.html'],
        ],
    ],
    'us/co' => [
        'note' => 'Section-level draft mapping for CO; section citations mapped to CCIOA with official Colorado portal entry URL retained for stability.',
        'map' => [
            'architectural/' => ['C.R.S. §§ 38-33.3-302, 38-33.3-209.5, 38-33.3-123', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'assessments/' => ['C.R.S. §§ 38-33.3-316, 38-33.3-209.4, 38-33.3-317', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'corp_structure/' => ['C.R.S. §§ 38-33.3-302, 38-33.3-303, 38-33.3-209.5', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'disclosures/' => ['C.R.S. §§ 38-33.3-317, 38-33.3-209.4, 38-33.3-316', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'election/' => ['C.R.S. §§ 38-33.3-308, 38-33.3-310, 38-33.3-310.5', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'enforcement/' => ['C.R.S. §§ 38-33.3-123, 38-33.3-209.5, 38-33.3-302', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'fiduciary/' => ['C.R.S. §§ 38-33.3-303, 38-33.3-302, 38-33.3-209.5', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'meetings/' => ['C.R.S. §§ 38-33.3-308, 38-33.3-310, 38-33.3-317', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'reserves/' => ['C.R.S. §§ 38-33.3-209.4, 38-33.3-317, 38-33.3-316', 'https://leg.colorado.gov/colorado-revised-statutes'],
            'rules/' => ['C.R.S. §§ 38-33.3-209.5, 38-33.3-302, 38-33.3-123', 'https://leg.colorado.gov/colorado-revised-statutes'],
        ],
    ],
    'us/va' => [
        'note' => 'Section-level draft mapping for VA; chapter entry URLs retained as official LIS starting points for cited sections.',
        'map' => [
            'architectural/' => ['Va. Code §§ 55.1-1805, 55.1-1819, 55.1-1959', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'assessments/' => ['Va. Code §§ 55.1-1819, 55.1-1959, 55.1-1965', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'corp_structure/' => ['Va. Code §§ 55.1-1815, 55.1-1816, 55.1-1941', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'disclosures/' => ['Va. Code §§ 55.1-1820, 55.1-1999, 55.1-1965', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'election/' => ['Va. Code §§ 55.1-1816, 55.1-1817, 55.1-1942', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'enforcement/' => ['Va. Code §§ 55.1-1819, 55.1-1959, 55.1-1821', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'fiduciary/' => ['Va. Code §§ 55.1-1815, 55.1-1816, 55.1-1941', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'meetings/' => ['Va. Code §§ 55.1-1816, 55.1-1817, 55.1-1942', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'reserves/' => ['Va. Code §§ 55.1-1826, 55.1-1965', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
            'rules/' => ['Va. Code §§ 55.1-1819, 55.1-1821, 55.1-1959', 'https://law.lis.virginia.gov/vacode/title55.1/chapter18/ | https://law.lis.virginia.gov/vacode/title55.1/chapter19/'],
        ],
    ],
    'us/nc' => [
        'note' => 'Section-level draft mapping for NC; chapter entry URLs retained as official NCGS starting points for cited sections.',
        'map' => [
            'architectural/' => ['N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'assessments/' => ['N.C. Gen. Stat. §§ 47F-3-115, 47F-3-116, 47C-3-115', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'corp_structure/' => ['N.C. Gen. Stat. §§ 47F-3-103, 47C-3-103', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'disclosures/' => ['N.C. Gen. Stat. §§ 47F-3-118, 47F-4-109, 47C-3-118, 47C-4-109', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'election/' => ['N.C. Gen. Stat. §§ 47F-3-108, 47F-3-110, 47C-3-108, 47C-3-110', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'enforcement/' => ['N.C. Gen. Stat. §§ 47F-3-107.1, 47F-3-107.2, 47C-3-102', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'fiduciary/' => ['N.C. Gen. Stat. §§ 47F-3-103, 47F-3-118, 47C-3-103', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'meetings/' => ['N.C. Gen. Stat. §§ 47F-3-108, 47F-3-109, 47C-3-108', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'reserves/' => ['N.C. Gen. Stat. §§ 47F-3-114, 47F-3-118, 47C-3-114', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
            'rules/' => ['N.C. Gen. Stat. §§ 47F-3-102, 47F-3-107.1, 47C-3-102', 'https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47F | https://www.ncleg.gov/Laws/GeneralStatuteSections/Chapter47C'],
        ],
    ],
    'us/wa' => [
        'note' => 'Section-level draft mapping for WA; chapter entry URLs retained as official RCW starting points for cited sections.',
        'map' => [
            'architectural/' => ['RCW §§ 64.38.020, 64.38.050, 64.90.405, 64.90.470', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'assessments/' => ['RCW §§ 64.38.100, 64.90.525, 64.90.530', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'corp_structure/' => ['RCW §§ 64.38.025, 64.90.405, 64.90.410', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'disclosures/' => ['RCW §§ 64.38.045, 64.90.495, 64.90.640', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'election/' => ['RCW §§ 64.38.035, 64.38.040, 64.90.445, 64.90.455', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'enforcement/' => ['RCW §§ 64.38.050, 64.90.470, 64.90.485', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'fiduciary/' => ['RCW §§ 64.38.025, 64.90.405, 64.90.410', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'meetings/' => ['RCW §§ 64.38.035, 64.38.040, 64.90.445', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'reserves/' => ['RCW §§ 64.38.070, 64.90.525, 64.90.530', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
            'rules/' => ['RCW §§ 64.38.020, 64.38.050, 64.90.470', 'https://app.leg.wa.gov/rcw/default.aspx?cite=64.38 | https://app.leg.wa.gov/rcw/default.aspx?cite=64.90'],
        ],
    ],
];

$resolveStateCategorySource = static function (string $jurisdiction, string $topic) use ($stateCategoryMaps): ?array {
    $stateCfg = $stateCategoryMaps[$jurisdiction] ?? null;
    if ($stateCfg === null) {
        return null;
    }
    foreach (($stateCfg['map'] ?? []) as $prefix => $mapped) {
        if (str_starts_with($topic, $prefix)) {
            return [$mapped[0], $mapped[1], (string)($stateCfg['note'] ?? '')];
        }
    }
    return null;
};

$updated = 0;
foreach ($rows as &$row) {
    $jurisdiction = $row[$index['jurisdiction_key']] ?? '';
    $topic = $row[$index['topic_key']] ?? '';
    if ($jurisdiction === 'us/az' && isset($azMap[$topic])) {
        [$citation, $url] = $azMap[$topic];
        $row[$index['source_citation']] = $citation;
        $row[$index['source_url']] = $url;
        $row[$index['source_found']] = 'yes';
        $row[$index['source_notes']] = 'Section-level draft mapping for AZ; verify exact subsection applicability during human legal review.';
        $updated++;
    } elseif ($jurisdiction === 'us/or' && isset($orMap[$topic])) {
        [$citation, $url] = $orMap[$topic];
        $row[$index['source_citation']] = $citation;
        $row[$index['source_url']] = $url;
        $row[$index['source_found']] = 'yes';
        $row[$index['source_notes']] = 'Section-level citation draft for OR; chapter URL retained where official section-deep links are not stable in public ORS UI.';
        $updated++;
    } elseif ($jurisdiction === 'us/ut' && isset($utMap[$topic])) {
        [$citation, $url] = $utMap[$topic];
        $row[$index['source_citation']] = $citation;
        $row[$index['source_url']] = $url;
        $row[$index['source_found']] = 'yes';
        $row[$index['source_notes']] = 'Section-level citation draft for UT; chapter URL retained as official xcode entry point for cited sections.';
        $updated++;
    } elseif ($jurisdiction === 'us/fl') {
        $flMapped = $resolveFlSource($topic);
        if ($flMapped !== null) {
            [$citation, $url] = $flMapped;
            $row[$index['source_citation']] = $citation;
            $row[$index['source_url']] = $url;
            $row[$index['source_found']] = 'yes';
            $row[$index['source_notes']] = 'Section-level draft mapping for FL; verify exact subsection applicability during human legal review.';
            $updated++;
        }
    } else {
        $stateMapped = $resolveStateCategorySource($jurisdiction, $topic);
        if ($stateMapped !== null) {
            [$citation, $url, $note] = $stateMapped;
            $row[$index['source_citation']] = $citation;
            $row[$index['source_url']] = $url;
            $row[$index['source_found']] = 'yes';
            $row[$index['source_notes']] = $note;
            $updated++;
        }
    }
}
unset($row);

$handle = fopen($queuePath, 'w');
if ($handle === false) {
    fwrite(STDERR, "Unable to write queue CSV.\n");
    exit(1);
}
fputcsv($handle, $header);
foreach ($rows as $row) {
    fputcsv($handle, $row);
}
fclose($handle);

echo "updated_rows={$updated}\n";
