<?php

/**
 * Measures how well GoverningDocumentAdvisoryService finds conflicts planted in full-length synthetic documents.
 *
 *   php docs_factory/utilities/advisory_trial.php --jurisdiction=us/ca                      (free: older methods, same documents)
 *   php docs_factory/utilities/advisory_trial.php --jurisdiction=us/ca --run                (paid)
 *       [--subject=meetings|core] [--groups=election,rules] [--set=tuning|holdout] [--repeat=1] [--model=ID] [--limit-usd=2] [--out=file.json]
 *   php docs_factory/utilities/advisory_trial.php --jurisdiction=us/ca --run --association=FOLDER --type="Condominium Association"
 *       Reviews the real documents in an association's folder and saves the result there; a repeat costs nothing
 *       unless something changed (--refresh asks again). Sends the complete documents to the AI provider.
 *
 * California, 2026-12-22. Held-out synthetic documents of about 100,000 characters; conflicts found / planted.
 *   first instructions     meetings (2 passes): Opus 5.6 28/28, 0 false alarms; Sonnet 5.6 28/28, 2 false alarms
 *                          nine other groups:   Opus 5.6 45/45, 0 false alarms; Sonnet 5.6 44/45, 0 false alarms
 *   statute quoted apart   Sonnet 5.6 only: meetings 14/14, 1 false alarm; nine other groups 45/45, 0 false alarms. Two of
 *                          the 27 parts first failed on shortened section numbers, now accepted, and passed when repeated.
 *   existing patterns 1/59; the topic excerpts carried 26 of the 59 to the AI
 * One real association (85,000 characters, typed, not scanned), all ten groups, current instructions: Sonnet $0.73 and
 * under six minutes; 42 document and 56 statute quotations, all exact. Its findings' legal accuracy has not been reviewed
 * by an attorney, and scanned documents have not been measured.
 *
 * To try another state, add its jurisdictions/{key}/advisory_statutes.json and its expected answers to
 * tests/fixtures/advisory_{subject}_cases.json. Nothing here is state-specific, and no association's documents are used.
 */

require_once dirname(__DIR__) . '/src/GoverningDocumentAdvisoryService.php';
require_once dirname(__DIR__) . '/src/GovdocModifiedService.php';
require_once dirname(__DIR__) . '/src/GoverningDocumentHealthService.php';

use HOAKit\GoverningDocumentAdvisoryService;

/** The case's CC&Rs and Bylaws: a contents page, then ordinary provisions with the planted clauses among them. */
function advisoryTrialDocuments(array $case, array $filler): array
{
    $documents = [];
    foreach (['ccrs' => ['CC&Rs', 'Declaration of Covenants, Conditions and Restrictions'], 'bylaws' => ['Bylaws', 'Bylaws']] as $kind => [$name, $title]) {
        $provisions = $filler['fixed'][$kind];
        foreach ($filler[$kind] as [$heading, $subject, $text]) {
            foreach ($filler['subjects'][$subject] as $value) {
                $provisions[] = [sprintf($heading, ucwords($value)), sprintf($text, $value)];
            }
        }
        // A fixed order per case, so a rerun reads the same document.
        mt_srand(crc32($case['id'] . $kind));
        shuffle($provisions);
        $clauses = array_values(array_filter($case['clauses'], static fn($c) => $c['in'] === $kind));
        foreach ($clauses as $n => $clause) {
            $slot = (int)round(count($provisions) * ($n + 1) / (count($clauses) + 1));
            array_splice($provisions, $slot, 0, [[$clause['heading'], $clause['text']]]);
        }
        mt_srand();

        [$contents, $body] = [[], []];
        foreach ($provisions as $n => [$heading, $text]) {
            $number = (intdiv($n, 12) + 1) . '.' . ($n % 12 + 1);
            $contents[] = "{$number} {$heading}";
            $body[] = ($n % 12 === 0 ? 'ARTICLE ' . (intdiv($n, 12) + 1) . "\n\n" : '') . "Section {$number}. {$heading}. {$text}";
        }
        $documents[] = ['name' => "{$name}.pdf", 'text' => strtoupper($title) . "\n\nTABLE OF CONTENTS\n" . implode("\n", $contents) . "\n\n" . implode("\n\n", $body)];
    }
    return $documents;
}

function advisoryTrialTouches(array $clause, string $quote): bool
{
    $planted = GoverningDocumentAdvisoryService::normalize($clause['heading'] . '. ' . $clause['text']);
    $quote = GoverningDocumentAdvisoryService::normalize($quote);
    return $quote !== '' && (str_contains($planted, $quote) || str_contains($quote, $planted));
}

/** The statute groups a case has answers for. A case file for a single group names it once, as its subject. */
function advisoryTrialGroups(array $case, string $subject): array
{
    return array_values(array_unique(array_map(static fn($c) => $c['group'] ?? $subject, $case['clauses'])));
}

/**
 * Scores one group's review against the planted answers. A finding outside every planted clause counts as a false alarm.
 * A conflict planted for another group is neither credited nor held against this one.
 */
function advisoryTrialScore(array $case, string $jurisdiction, array $review, string $group = ''): array
{
    $score = ['found' => [], 'missed' => [], 'wrong_section' => [], 'false_alarms' => [], 'compliant' => 0, 'silent_misread' => []];
    $matched = [];
    foreach ($case['clauses'] as $clause) {
        $expected = $clause['expected'][$jurisdiction] ?? null;
        if ($expected === null) {
            throw new RuntimeException("{$clause['id']} has no expected answer for {$jurisdiction}.");
        }
        $hits = array_filter($review['findings'], static fn($f) => advisoryTrialTouches($clause, $f['quote']));
        $matched += $hits;
        $ownGroup = $group === '' || ($clause['group'] ?? $group) === $group;
        if (!$ownGroup && $expected['result'] === 'conflict') {
            continue;
        }
        if ($expected['result'] === 'compliant') {
            $score['compliant'] += (int)$ownGroup;
            foreach ($hits as $hit) {
                $score['false_alarms'][] = ['clause' => $clause['id'], 'section' => $hit['section'], 'priority' => $hit['priority'], 'conflict' => $hit['conflict']];
            }
            continue;
        }
        $score[$hits ? 'found' : 'missed'][] = $clause['id'];
        $cited = array_merge(...array_values(array_map(static fn($f) => array_column($f['statute'], 'section'), $hits)));
        if ($hits && !array_intersect($cited, $expected['sections'])) {
            $score['wrong_section'][] = $clause['id'];
        }
    }
    foreach (array_diff_key($review['findings'], $matched) as $stray) {
        $score['false_alarms'][] = ['clause' => 'ordinary provision', 'section' => $stray['section'], 'priority' => $stray['priority'], 'conflict' => $stray['conflict'], 'quote' => $stray['quote']];
    }
    foreach ($case['silent'][$jurisdiction] ?? [] as $section) {
        if (($review['sections'][$section] ?? '') !== 'silent') {
            $score['silent_misread'][] = $section . ': ' . ($review['sections'][$section] ?? 'missing');
        }
    }
    return $score;
}

if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== __FILE__) {
    return;
}

$opts = ['jurisdiction' => 'us/ca', 'subject' => 'meetings', 'set' => 'holdout', 'repeat' => '1', 'model' => '', 'limit-usd' => '2', 'out' => '', 'association' => '', 'type' => '', 'groups' => ''];
foreach (array_slice($argv, 1) as $arg) {
    foreach (array_keys($opts) as $key) {
        if (str_starts_with($arg, "--{$key}=")) $opts[$key] = substr($arg, strlen($key) + 3);
    }
}
$jurisdiction = $opts['jurisdiction'];
if (!preg_match('~^[a-z]{2}/[a-z]{2}$~D', $jurisdiction) || !preg_match('/^[a-z_]+$/D', $opts['subject'])) {
    fwrite(STDERR, "Give a jurisdiction such as us/ca and a subject such as meetings.\n");
    exit(2);
}
$fixtures = dirname(__DIR__) . '/tests/fixtures/';
$filler = json_decode((string)file_get_contents($fixtures . 'advisory_filler.json'), true, 512, JSON_THROW_ON_ERROR);
$cases = json_decode((string)file_get_contents($fixtures . "advisory_{$opts['subject']}_cases.json"), true, 512, JSON_THROW_ON_ERROR)['documents'];
$cases = array_values(array_filter($cases, static fn($c) => $c['set'] === $opts['set']));

$wanted = array_filter(explode(',', $opts['groups']));

if (!in_array('--run', $argv, true)) {
    // Both older methods on the same documents, without any AI call. The excerpt figure is the most the
    // topic comparison could find: it can only judge a clause that reaches it.
    $patterns = $jurisdiction === 'us/ca'
        ? json_decode((string)file_get_contents(dirname(__DIR__) . '/src/defect_categories.json'), true, 512, JSON_THROW_ON_ERROR) : [];
    $service = new HOAKit\GovdocModifiedService('trial', sys_get_temp_dir());
    $excerpt = new ReflectionMethod($service, 'buildFocusedGovdocBlock');
    $base = dirname(__DIR__) . "/gendocs/legal_packages/jurisdictions/{$jurisdiction}/";
    $topics = array_map(static fn($f) => substr($f, strlen($base), -3), glob($base . '*/*.md') ?: []);
    [$total, $byPattern, $byExcerpt, $patternAlarms] = [0, [], [], 0];
    foreach ($cases as $case) {
        $documents = advisoryTrialDocuments($case, $filler);
        $sent = GoverningDocumentAdvisoryService::normalize(implode(' ', array_map(static fn($t) => $excerpt->invoke($service, $t, $documents, 24000), $topics)));
        printf("%s: %d characters\n", $case['id'], array_sum(array_map(static fn($d) => mb_strlen($d['text']), $documents)));
        foreach ($case['clauses'] as $clause) {
            $hit = false;
            foreach ($patterns as $category) {
                foreach ($category['patterns'] as $pattern) $hit = $hit || preg_match($pattern['regex'], $clause['heading'] . '. ' . $clause['text']) === 1;
            }
            if ($clause['expected'][$jurisdiction]['result'] === 'compliant') {
                $patternAlarms += (int)$hit;
                continue;
            }
            $total++;
            if ($hit) $byPattern[] = $clause['id'];
            if (str_contains($sent, GoverningDocumentAdvisoryService::normalize($clause['text']))) $byExcerpt[] = $clause['id'];
        }
    }
    printf("planted conflicts: %d\nfound by existing patterns: %d (%s); compliant clauses flagged: %d\nreaching the AI through topic excerpts: %d (%s)\n",
        $total, count($byPattern), implode(', ', $byPattern) ?: 'none', $patternAlarms, count($byExcerpt), implode(', ', $byExcerpt) ?: 'none');
    exit(0);
}

require_once __DIR__ . '/legal_maint.php';

$groups = GoverningDocumentAdvisoryService::loadStatutes(systemBase() . "/jurisdictions/{$jurisdiction}/advisory_statutes.json")['groups'];
if (array_diff($wanted, array_keys($groups))) {
    throw new RuntimeException("Unknown group for {$jurisdiction}: " . implode(', ', array_diff($wanted, array_keys($groups))));
}
$ledger = \HOAKit\AI\AiSpendLedger::open((float)$opts['limit-usd'], 'Governing-document advisory trial');
\HOAKit\AI\AiSpendLedger::useScope($ledger['scope']);
$client = makeConfiguredAiClient($opts['model'] !== '' ? $opts['model'] : null, 240);
$service = new GoverningDocumentAdvisoryService($client);
fwrite(STDERR, "Model {$client->resolveEffectiveModel()}, limit \${$opts['limit-usd']}\n");

if ($opts['association'] !== '') {
    $loaded = (new HOAKit\GoverningDocumentHealthService('trial', rtrim($opts['association'], '/') . '/governing_docs', [['name' => 'none', 'patterns' => []]]))->currentDocuments();
    if ($loaded['unavailable'] || !$loaded['documents']) {
        fwrite(STDERR, 'No review: documents without current text: ' . (implode(', ', $loaded['unavailable']) ?: 'all') . "\n");
        exit(1);
    }
    $failed = false;
    foreach ($wanted ?: array_keys($groups) as $name) {
        $started = microtime(true);
        $before = \HOAKit\AI\AiSpendLedger::requestSpentUsd();
        $review = $service->reviewOnce($opts['association'], $name, $groups[$name], $loaded['documents'], $opts['type'], in_array('--refresh', $argv, true));
        $failed = $failed || !$review['success'];
        printf("== %s: %s, %.1fs, $%.3f, %d finding(s), %d rejected%s\n", $name, $review['from_saved'] ? 'saved result from ' . $review['reviewed_at'] : 'new review by ' . $review['model'],
            microtime(true) - $started, \HOAKit\AI\AiSpendLedger::requestSpentUsd() - $before, count($review['findings']), count($review['rejected']), $review['success'] ? '' : ' FAILED ' . $review['error']);
        foreach ($review['findings'] as $f) {
            echo "  [{$f['priority']}] {$f['document']} {$f['location']} says: \"{$f['quote']}\"\n    Effect: {$f['effect']}\n";
            foreach ($f['statute'] as $law) echo "    {$law['section']}{$law['subdivision']} says: \"{$law['quote']}\"\n";
            echo "    Conflict: {$f['conflict']}\n";
        }
    }
    printf("Estimated cost: $%.2f\n", \HOAKit\AI\AiSpendLedger::requestSpentUsd());
    exit($failed ? 1 : 0);
}

$runs = [];
$totals = ['found' => 0, 'missed' => 0, 'wrong_section' => 0, 'false_alarms' => 0, 'compliant' => 0, 'silent_misread' => 0, 'rejected' => 0, 'failed' => 0];
for ($pass = 1; $pass <= max(1, (int)$opts['repeat']); $pass++) {
    foreach ($cases as $case) foreach (array_intersect(advisoryTrialGroups($case, $opts['subject']), $wanted ?: array_keys($groups)) as $name) {
        if (\HOAKit\AI\AiSpendLedger::exhausted()) {
            fwrite(STDERR, "Spending limit reached; stopping.\n");
            break 3;
        }
        $before = \HOAKit\AI\AiSpendLedger::requestSpentUsd();
        $started = microtime(true);
        $review = $service->review($groups[$name], advisoryTrialDocuments($case, $filler), $case['association_type'] ?? 'Homeowners Association');
        $run = ['case' => $case['id'], 'group' => $name, 'pass' => $pass, 'seconds' => round(microtime(true) - $started, 1),
            'usd' => round(\HOAKit\AI\AiSpendLedger::requestSpentUsd() - $before, 4), 'model' => $review['model'], 'usage' => $review['usage']];
        if (!$review['success']) {
            $totals['failed']++;
            $runs[] = $run + ['error' => $review['error']];
            echo "{$case['id']} {$name} pass {$pass}: FAILED {$review['error']}\n";
            continue;
        }
        $score = advisoryTrialScore($case, $jurisdiction, $review, $name);
        foreach (['found', 'missed', 'wrong_section', 'false_alarms', 'silent_misread'] as $key) $totals[$key] += count($score[$key]);
        $totals['compliant'] += $score['compliant'];
        $totals['rejected'] += count($review['rejected']);
        $runs[] = $run + ['score' => $score, 'review' => $review];
        printf("%s %s pass %d: found %d/%d, false alarms %d, rejected %d, silent misread %d, %.1fs, $%.3f%s\n", $case['id'], $name, $pass,
            count($score['found']), count($score['found']) + count($score['missed']), count($score['false_alarms']), count($review['rejected']),
            count($score['silent_misread']), $run['seconds'], $run['usd'], $score['missed'] ? ' missed: ' . implode(', ', $score['missed']) : '');
    }
}
echo json_encode($totals), "\n";
printf("Estimated cost: $%.2f\n", \HOAKit\AI\AiSpendLedger::requestSpentUsd());
if ($opts['out'] !== '') {
    file_put_contents($opts['out'], json_encode(['jurisdiction' => $jurisdiction, 'set' => $opts['set'], 'at' => date('c'), 'totals' => $totals, 'runs' => $runs], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}
exit($totals['failed'] ? 1 : 0);
