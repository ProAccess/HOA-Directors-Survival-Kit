<?php

/**
 * Progress shown while a state's documents are read: the running cost counts every AI call as it returns (the old
 * figure was added up only after a document finished), and a resumed state says what it skips.
 * No AI request is made: responses are handed straight to the ledger.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';
require_once 'docs_factory/utilities/document_ingest.php';

use HOAKit\AI\AiSpendLedger;

$pass = 0;
$fail = 0;
$check = function (string $label, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $label\n";
    } else {
        $fail++;
        echo "  FAIL  $label  -> $got\n";
    }
};

echo "A: cost counted call by call\n";
AiSpendLedger::useScope('');
AiSpendLedger::resetRequestTally();
$check('starts at nothing', AiSpendLedger::requestSpentUsd() === 0.0);
// Sonnet 5: $2 / $10 per million, so 0.1M in is $0.20 and 0.02M out is $0.20.
AiSpendLedger::record('claude-sonnet-5', ['usage' => ['input_tokens' => 100000, 'output_tokens' => 20000]]);
$check('a call outside any batch is still counted', abs(AiSpendLedger::requestSpentUsd() - 0.40) < 1e-9, (string)AiSpendLedger::requestSpentUsd());
AiSpendLedger::record('claude-sonnet-5', ['usage' => ['input_tokens' => 100000, 'output_tokens' => 20000]]);
$check('calls add up', abs(AiSpendLedger::requestSpentUsd() - 0.80) < 1e-9);
AiSpendLedger::record('claude-sonnet-5', null);
$check('a failed call counts nothing', abs(AiSpendLedger::requestSpentUsd() - 0.80) < 1e-9);
AiSpendLedger::resetRequestTally();
$check('the tally can be reset', AiSpendLedger::requestSpentUsd() === 0.0);

echo "\nB: the resume note\n";
$topics = ['quorum', 'minutes'];
$section = static fn(array $examined): array => ['heading' => 'x', 'text_hash' => 'h', 'words' => 50, 'examined' => $examined, 'topics' => [], 'read_by' => 2];
$index = ['documents' => [
    'https://example.test/a' => ['sections' => ['1' => $section($topics), '2' => $section($topics), '3' => $section([])]],
    'https://example.test/b' => ['sections' => ['1' => $section([]), '2' => $section([])]],
]];
$pending = [['url' => 'https://example.test/a'], ['url' => 'https://example.test/b']];
$note = documentIngestResumeNote($index, $pending, $topics, $topics);
$check('names the sections skipped and the ones left', $note === 'Continuing: 2 sections already judged are skipped; 3 left to read in 2 documents.', $note);
$check('a first run says nothing', documentIngestResumeNote(['documents' => ['https://example.test/b' => $index['documents']['https://example.test/b']]], [['url' => 'https://example.test/b']], $topics, $topics) === '');
$one = ['documents' => ['https://example.test/a' => ['sections' => ['1' => $section($topics), '2' => $section([])]]]];
$check('one section reads in the singular', documentIngestResumeNote($one, [['url' => 'https://example.test/a']], $topics, $topics) === 'Continuing: 1 section already judged is skipped; 1 left to read in 1 document.');

echo "\nC: a contents list is owed only what it can read\n";
// Massachusetts's Chapter 180: every title screened, one candidate already judged, other sections old empty readings.
$old = static fn(): array => ['heading' => 'x', 'text_hash' => 'h', 'words' => 50, 'examined' => [], 'topics' => [], 'read_by' => 1];
$list = ['kind' => 'contents', 'contents' => [
    '1' => ['screened' => $topics, 'candidates' => []],
    '6B' => ['screened' => $topics, 'candidates' => ['quorum']],
], 'sections' => ['1' => $old(), '6B' => $section($topics)]];
$check('old empty readings of non-candidate sections are not owed', !sectionIndexOwesWork($list, $topics, $topics) && sectionIndexOwedSections($list, $topics, $topics) === []);
$list['sections']['6B'] = $old();
$check('a candidate section with an old empty reading is owed', sectionIndexOwesWork($list, $topics, $topics) && array_keys(sectionIndexOwedSections($list, $topics, $topics)) === ['6B']);
$list['sections']['6B'] = $section($topics);
$check('a subject no longer wanted makes its candidate not owed', !sectionIndexOwesWork($list, $topics, ['minutes']));
$whole = ['sections' => ['1' => $old()]];
$check('an ordinary document still owes its old empty readings', sectionIndexOwesWork($whole, $topics, $topics));
$list['contents']['2'] = ['screened' => ['quorum'], 'candidates' => []];
$check('an unscreened title still makes a contents list owed', sectionIndexOwesWork($list, $topics, $topics));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
