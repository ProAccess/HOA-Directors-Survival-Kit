<?php

/** The governing-document advisory never presents an unverified finding, or a failed review as a clean one. */

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/utilities/advisory_trial.php';

use HOAKit\AI\AiClientInterface;
use HOAKit\GoverningDocumentAdvisoryService as Advisory;

$client = new class implements AiClientInterface {
    public array $response = [];
    public array $sent = [];
    public int $calls = 0;
    public function getProviderName(): string { return 'stub'; }
    public function getConfiguredModel(): string { return 'stub'; }
    public function isConfigured(): bool { return true; }
    public function testConnection(): array { return []; }
    public function generateRecommendation(string $previousText, array $sourcesConsulted = [], string $topicType = 'content', int $maxTokens = 800, array $recommendationContext = []): array { return []; }
    public function createMessage(array $messages, string $system = '', int $maxTokens = 512, ?float $temperature = null): array
    {
        $this->calls++;
        $this->sent = $messages;
        return $this->response;
    }
    public function createMessageWithTools(array $messages, string $system, int $maxTokens, array $tools, int $maxContinuations = 4): array { return []; }
    public function resolveEffectiveModel(): string { return 'stub'; }
};
$reply = static fn(array $findings, array $statuses, string $stop = 'end_turn'): array => ['ok' => true, 'model' => 'stub', 'response' => [
    'stop_reason' => $stop,
    'content' => [['type' => 'text', 'text' => json_encode(['findings' => $findings, 'sections' => array_map(
        static fn($s, $v) => ['section' => $s, 'status' => $v], array_keys($statuses), $statuses)])]],
]];
$checks = 0;
$check = static function (bool $ok, string $claim) use (&$checks): void {
    if (!$ok) throw new RuntimeException("FAILED: {$claim}");
    $checks++;
};

$service = new Advisory($client);
$group = ['label' => 'Test', 'sections' => [
    ['citation' => 'Code § 1', 'text' => 'Board meetings are open to members.'],
    ['citation' => 'Code § 2', 'text' => 'Minutes are available within 30 days.'],
]];
$documents = [
    ['name' => 'CC&Rs.pdf', 'text' => 'Section 1. Fences shall be kept in good repair.'],
    ['name' => 'Bylaws.pdf', 'text' => "Section 9. Meetings of the direc-\ntors are closed to\n  Owners \u{2014} without exception."],
];
$finding = ['section' => 'Code § 1', 'quote' => 'Meetings of the directors are closed to Owners - without exception.', 'location' => 'Section 9', 'effect' => 'It closes meetings.',
    'statute' => [['section' => 'Code § 1', 'subdivision' => '', 'quote' => 'Board meetings are open to members.']], 'conflict' => 'The statute opens meetings that the Bylaws close.', 'priority' => 'high'];

$client->response = $reply([$finding, ['quote' => 'Owners shall never attend any meeting.'] + $finding, ['section' => 'Code § 99'] + $finding, ['priority' => 'severe'] + $finding,
    ['statute' => [['section' => 'Code § 1', 'subdivision' => '', 'quote' => 'Board meetings are usually open to members.']]] + $finding],
    ['Code § 1' => 'conflict', 'Code § 2' => 'silent']);
$result = $service->review($group, $documents);
$check($result['success'] && count($result['findings']) === 1, 'only the finding that quotes both the document and the statute exactly, with a supplied section and known priority, is kept');
$check($result['findings'][0]['document'] === 'Bylaws.pdf', 'the document named is the one that contains the quotation, across line breaks and hyphenation');
$check(array_column($result['rejected'], 'reason') === ['quotation not found in the documents', 'section was not supplied', 'unknown priority', 'statute quotation not found in the section'], 'each rejected finding records why');
$check($result['sections'] === ['Code § 1' => 'conflict', 'Code § 2' => 'silent'], 'silence is reported as silence');

$client->response = $reply([['quote' => 'Owners shall never attend any meeting.'] + $finding], ['Code § 1' => 'conflict', 'Code § 2' => 'consistent']);
$check($service->review($group, $documents)['sections']['Code § 1'] === 'unverified', 'a conflict whose quotation cannot be verified is not reported as clean');

$client->response = $reply([], ['Code § 1' => 'consistent']);
$check(!$service->review($group, $documents)['success'], 'a reply that skips a section is a failure');
$client->response = $reply([], ['Code § 1' => 'consistent', 'Code § 2' => 'silent'], 'max_tokens');
$check(!$service->review($group, $documents)['success'], 'a reply cut short is a failure');
$client->response = ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => 'No conflicts were found.']]]];
$check(!$service->review($group, $documents)['success'], 'an unstructured reply is a failure, not an empty result');
$client->response = ['ok' => false, 'error' => 'timed out', 'response' => null];
$check($service->review($group, $documents)['error'] === 'timed out', 'a failed request reports its error');

$calls = $client->calls;
$tooLong = [['name' => 'CC&Rs.pdf', 'text' => str_repeat('x', Advisory::MAX_DOCUMENT_CHARS + 1)]];
$check(!$service->review($group, $tooLong)['success'] && !$service->review($group, [])['success'], 'over-long and missing documents are refused, not shortened or passed');
$typed = $group;
$typed['sections'][1]['applies_to'] = ['condo'];
$check(!$service->review($typed, $documents)['success'], 'an unknown association type is refused when a section depends on it');
$check($client->calls === $calls, 'refused reviews make no AI call');
$client->response = $reply([], ['Code § 1' => 'consistent']);
$result = $service->review($typed, $documents, 'Homeowners Association');
$check($result['success'] && $result['sections_not_applicable'] === ['Code § 2'] && !str_contains(json_encode($client->sent), 'within 30 days'), 'a condominium-only section is neither sent nor scored for a homeowners association');

// A paid review is asked for once.
$root = sys_get_temp_dir() . '/hoa-advisory-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
try {
    $client->response = ['ok' => false, 'error' => 'timed out', 'response' => null];
    $service->reviewOnce($root, 'test', $group, $documents);
    $check(Advisory::savedResult($root, 'test', $group, $documents) === null, 'a failed review is not saved');
    $client->response = $reply([$finding], ['Code § 1' => 'conflict', 'Code § 2' => 'silent']);
    $calls = $client->calls;
    $first = $service->reviewOnce($root, 'test', $group, $documents);
    $again = $service->reviewOnce($root, 'test', $group, $documents);
    $check($client->calls === $calls + 1 && !$first['from_saved'] && $again['from_saved'] && $again['findings'] === $first['findings'] && $again['reviewed_at'] === $first['reviewed_at'],
        'a repeat request returns the same findings with their original date and no AI call');
    $service->reviewOnce($root, 'other', $group, $documents);
    $check($service->reviewOnce($root, 'test', $group, $documents)['from_saved'], 'reviewing another subject keeps the first');
    $calls = $client->calls;
    $rechecked = $group;
    foreach ($rechecked['sections'] as &$section) $section = ['source_checked' => '2027-01-20', 'version' => 'Unchanged'] + $section;
    unset($section);
    $check($service->reviewOnce($root, 'test', $rechecked, $documents)['from_saved'] && $client->calls === $calls, 'recording that the statutes were rechecked and had not changed does not repeat a paid review');
    $amended = $group;
    $amended['sections'][1]['text'] = 'Minutes are available within 20 days.';
    $edited = $documents;
    $edited[1]['text'] .= ' Amended.';
    $service->reviewOnce($root, 'test', $amended, $documents);
    $service->reviewOnce($root, 'test', $group, $edited);
    $service->reviewOnce($root, 'test', $group, $edited, 'Condominium Association');
    $service->reviewOnce($root, 'test', $group, $edited, 'Condominium Association', true);
    $check($client->calls === $calls + 4, 'changed law, changed documents, a changed association type, or an explicit refresh each ask again');
    $calls = $client->calls;
    $limited = $service->reviewOnce($root, 'capped', $group, $documents, '', false, 3);
    $check(!$limited['success'] && !empty($limited['limit_reached']) && $client->calls === $calls, 'an association past its daily limit is refused without an AI call');
    $check($service->reviewOnce($root, 'other', $group, $documents, '', false, 3)['from_saved'], 'saved results stay available past the limit');
    Advisory::forgetResults($root);
    $check(scandir($root) === ['.', '..'], 'saved findings can be removed with the documents they quote');
} finally {
    array_map('unlink', glob($root . '/*'));
    rmdir($root);
}

// Associations file the same document under several names.
foreach ([
    'Redwood Acres CC&Rs.docx' => 'CC&Rs', 'HOA_CCRs_2019.pdf' => 'CC&Rs', 'CC and Rs.pdf' => 'CC&Rs', 'Declaration (recorded 1998).pdf' => 'CC&Rs',
    'Restated Covenants.pdf' => 'CC&Rs', 'By-Laws.pdf' => 'Bylaws', 'ACC Rules.pdf' => '', 'Accrual policy.pdf' => '', 'Declaration and Bylaws.pdf' => '',
] as $name => $label) {
    $check(HOAKit\GoverningDocumentReader::documentLabel($name) === $label, "{$name} is called " . ($label ?: 'by its file name'));
}

// A subdivision is cited only when the quotation sits under it.
$law = [];
foreach (Advisory::loadStatutes(dirname(__DIR__) . '/gendocs/legal_packages/jurisdictions/us/ca/advisory_statutes.json')['groups'] as $statuteGroup) {
    foreach ($statuteGroup['sections'] as $section) $law[substr($section['citation'], -4)] = $section['text'];
}
foreach ([
    ['4765', 'A decision on a proposed change shall be in writing.', '(a)(4)', true], ['4765', 'A decision on a proposed change shall be in writing.', '(a)(3)', false],
    ['4765', 'A decision on a proposed change shall be in writing.', '(b)', false], ['4765', 'An association shall annually provide its members', '(a)(5)', false],
    ['4920', 'Notice of a board meeting shall contain the agenda', '(d)', true], ['4920', 'at least two days prior to the meeting', '(b)(2)', true],
    ['4926', 'Clear technical instructions on how to participate', '(a)(1)(A)', true], ['5650', 'an annual interest rate not to exceed 12 percent', '(b)(3)', true],
] as [$section, $quote, $label, $expected]) {
    $check(Advisory::isUnderSubdivision($law[$section], $quote, $label) === $expected, "{$label} of {$section} is " . ($expected ? 'accepted' : 'refused') . " for: {$quote}");
}

$client->response = $reply([['section' => 'Code § 3', 'statute' => [['section' => 'Code § 3', 'subdivision' => '(b)(1)', 'quote' => 'A director shall not vote on: (1) that director\'s discipline.'],
    ['section' => 'Code § 3', 'subdivision' => 'nonsense', 'quote' => 'Directors serve two-year terms.']]] + $finding], ['Code § 3' => 'conflict']);
$result = $service->review(['label' => 'T', 'sections' => [['citation' => 'Code § 3', 'text' => '(a) Directors serve two-year terms. (b) A director shall not vote on: (1) that director\'s discipline.']]], $documents);
$check(array_column($result['findings'][0]['statute'], 'subdivision') === ['(b)', ''], 'a label that is too specific is shortened, and an unusable one is dropped');

$twoCodes = ['label' => 'T', 'sections' => [['citation' => 'Civ. Code § 5', 'text' => 'Meetings are open to all members.'], ['citation' => 'Corp. Code § 77.1-20', 'text' => 'Directors serve two-year terms.']]];
$short = ['section' => '5', 'statute' => [['section' => '§ 5(a)', 'subdivision' => '', 'quote' => 'Meetings are open to all members.']]] + $finding;
$client->response = $reply([$short], ['5' => 'conflict', '77.1-20' => 'silent']);
$result = $service->review($twoCodes, $documents);
$check($result['success'] && $result['findings'][0]['section'] === 'Civ. Code § 5' && $result['sections'] === ['Civ. Code § 5' => 'conflict', 'Corp. Code § 77.1-20' => 'silent'],
    'a shortened section number is read as the one supplied section it matches');
$twoCodes['sections'][1]['citation'] = 'Corp. Code § 5';
$check(!$service->review($twoCodes, $documents)['success'], 'a number shared by two supplied sections is refused, not guessed');

// Groups are reviewed separately, so one passage can be reported several times.
$clause = 'Meetings of the directors are closed to Owners - without exception.';
$merged = Advisory::mergeFindings([
    'a' => ['findings' => [['section' => 'Code § 2', 'effect' => 'e', 'statute' => [], 'document' => 'Bylaws.pdf', 'location' => '', 'quote' => 'closed to Owners', 'conflict' => 'Minor.', 'priority' => 'low']]],
    'b' => ['findings' => [
        ['section' => 'Code § 1', 'effect' => 'e', 'statute' => [], 'document' => 'Bylaws.pdf', 'location' => 'Section 9', 'quote' => $clause, 'conflict' => 'Closed.', 'priority' => 'high'],
        ['section' => 'Code § 1', 'effect' => 'e', 'statute' => [], 'document' => 'CC&Rs.pdf', 'location' => 'Section 1', 'quote' => 'Fences shall be kept in good repair.', 'conflict' => 'Other.', 'priority' => 'medium'],
    ]],
], $documents);
$check(count($merged) === 2 && $merged[0]['priority'] === 'high' && $merged[0]['quote'] === $clause && $merged[0]['location'] === 'Section 9'
    && array_column($merged[0]['points'], 'section') === ['Code § 1', 'Code § 2'], 'overlapping passages become one entry with the highest priority, the fullest quotation and every statute');
$sourced = 'The Bylaws allow 48 hours. The statute requires four days.';
foreach ([
    [$sourced, $sourced],
    ["{$sourced} The conflict arises only for special meetings.", "{$sourced} The conflict arises only for special meetings."],
    ["{$sourced} Notice must be mailed.", $sourced],
    ['If the committee does not act within 90 days, the application is treated as disapproved. The statute requires a written decision.', ''],
    ['The statute requires four days.', ''], ['', ''],
] as [$comment, $expected]) {
    $check(Advisory::attributedComment($comment) === $expected, "a comment never states a rule without its source: \"{$comment}\"");
}
$check(Advisory::describesOnlyTheDocument('Silence for 90 days counts as a denial.') && !Advisory::describesOnlyTheDocument('It allows denial by silence, though the statute requires a written decision.'),
    'a summary of the document that brings in the law is left out');
$check($merged[0]['points'][0]['conflict'] === '', 'the check applies to every finding a report is built from');
$check($merged[1]['document'] === 'CC&Rs.pdf', 'separate passages stay separate, most serious first');

// The trial must exercise the real difficulty: whole documents reach the model, clauses are planted once, and answers name real sections.
$fixtures = __DIR__ . '/fixtures/';
$filler = json_decode(file_get_contents($fixtures . 'advisory_filler.json'), true, 512, JSON_THROW_ON_ERROR);
$cases = [];
foreach (['meetings', 'core', 'use_restrictions'] as $subject) {
    foreach (json_decode(file_get_contents($fixtures . "advisory_{$subject}_cases.json"), true, 512, JSON_THROW_ON_ERROR)['documents'] as $case) $cases[] = $case + ['subject' => $subject];
}
$statutes = Advisory::loadStatutes(dirname(__DIR__) . '/gendocs/legal_packages/jurisdictions/us/ca/advisory_statutes.json');
foreach ($cases as $case) foreach (advisoryTrialGroups($case, $case['subject']) as $name) {
    $known = array_column($statutes['groups'][$name]['sections'], 'citation');
    $label = $case['id'] . ' ' . $name;
    $built = advisoryTrialDocuments($case, $filler);
    $check($built === advisoryTrialDocuments($case, $filler), "{$label} is the same document every time");
    $text = implode("\n", array_column($built, 'text'));
    $cited = $case['silent']['us/ca'];
    $perfect = [];
    foreach ($case['clauses'] as $clause) {
        if (($clause['group'] ?? $name) !== $name) continue;
        if (substr_count($text, $clause['text']) !== 1) throw new RuntimeException("{$clause['id']} must be planted exactly once");
        $sections = $clause['expected']['us/ca']['sections'] ?? [];
        $cited = [...$cited, ...$sections];
        if ($sections) $perfect[] = ['section' => $sections[0], 'statute' => [['section' => $sections[0]]], 'quote' => $clause['text'], 'priority' => 'high', 'conflict' => ''];
    }
    $check(!array_diff($cited, $known), "{$label} expects only sections that are supplied");
    $score = advisoryTrialScore($case, 'us/ca', ['findings' => $perfect, 'sections' => array_fill_keys($known, 'silent')], $name);
    $check(count($score['found']) === count($perfect) && !$score['missed'] && !$score['false_alarms'] && !$score['wrong_section'], "{$label} scores a perfect answer as perfect");
    if ($perfect) {
        $score = advisoryTrialScore($case, 'us/ca', ['findings' => [['quote' => 'The Board may appoint advisory committees of Members.'] + $perfect[0]], 'sections' => []], $name);
        $check(count($score['missed']) === count($perfect) && count($score['false_alarms']) === 1, "{$label} scores a stray finding as a false alarm and the rest as missed");
    }
}
echo "{$checks} passed, 0 failed\n";
