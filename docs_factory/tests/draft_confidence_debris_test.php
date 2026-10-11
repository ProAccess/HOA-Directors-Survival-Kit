<?php

/**
 * A complete draft is not scored as cut off.
 *
 * The model is asked to end a draft with "---CONFIDENCE: <0-1> | <reason>" and often sets it off with a "---" rule of
 * its own. Stripping the marker left that rule on the draft, which then read as cut off and was capped at 0.3; loading
 * later removed the rule and its warning but kept the 0.3 (us/pa, 2026-10-10: 18 drafts awaiting review). No AI is
 * called: the parser is exercised directly and the drafts are built here.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

use HOAKit\AI\AbstractAiClient;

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
$parse = static function (string $text): array {
    $m = new ReflectionMethod(AbstractAiClient::class, 'extractSelfAssessedConfidence');
    return $m->invoke(null, $text);
};

echo "A: the marker and the rule above it both go\n";
$body = "The board should confirm a quorum before any vote.\n\nRecord the count in the minutes.";
[$clean, $self] = $parse($body . "\n\n---\n---CONFIDENCE: 0.85 | Supported by the excerpts.");
$check('the rule above the marker is removed', $clean === $body, json_encode($clean));
$check('the self-assessment is still read', $self === 0.85, (string)$self);
[$clean] = $parse($body . "\n---CONFIDENCE: 0.7 | ok");
$check('a marker with no rule above it parses as before', $clean === $body, json_encode($clean));
$check('so the draft does not read as cut off', !AbstractAiClient::looksTruncated($clean));
[$clean] = $parse("- First step\n- Second step\n---CONFIDENCE: 0.8 | ok");
$check('a closing list item is not mistaken for a rule', $clean === "- First step\n- Second step", json_encode($clean));

echo "\nB: one scoring rule\n";
$check('complete text scores 0.75', AbstractAiClient::draftConfidence($body, null) === 0.75);
$check('the self-assessment can only lower it', AbstractAiClient::draftConfidence($body, 0.6) === 0.6 && AbstractAiClient::draftConfidence($body, 0.95) === 0.75);
$check('text that reads as cut off scores 0.3', AbstractAiClient::draftConfidence('The board should confirm', 0.9) === 0.3);
$long = str_repeat('word ', 300) . 'end.';
$check('over the target length scores 0.5', AbstractAiClient::draftConfidence($long, 0.9, 0, 200) === 0.5);

echo "\nC: re-scoring a draft the debris capped\n";
$draft = [
    'record_stage' => 'synthesis',
    'decision' => 'deferred',
    'confidence' => 0.3,
    'ai_self_confidence' => 0.85,
    'recommended_text' => $body,
    'decision_notes' => 'Claude-generated recommendation based on consulted source authority.',
    'adaptive_topic_parameters' => [],
];
$check('a capped complete draft is re-scored', checkRunRescoreRepairedDraft($draft) === 0.75, (string)checkRunRescoreRepairedDraft($draft));
$check('its own length target still applies', checkRunRescoreRepairedDraft(['recommended_text' => $long, 'adaptive_topic_parameters' => ['target_length_words_max' => 200]] + $draft) === 0.5);
$check('a decided draft keeps the score its reviewer saw', checkRunRescoreRepairedDraft(['decision' => 'accepted'] + $draft) === null);
$check('a draft still cut off keeps its cap', checkRunRescoreRepairedDraft(['recommended_text' => 'The board should confirm'] + $draft) === null);
$check('an unreachable source keeps its cap', checkRunRescoreRepairedDraft(['decision_notes' => $draft['decision_notes'] . ' WARNING: could not fetch full text for 1 consulted source URL(s).'] + $draft) === null);
$check('an unmatched section caps at 0.6', checkRunRescoreRepairedDraft(['decision_notes' => $draft['decision_notes'] . ' WARNING: the fetched source page(s) could not be matched to section(s) 3311.'] + $draft) === 0.6);
$check('a source cap a reviewer overrode is not reapplied', checkRunRescoreRepairedDraft(['grounding_overridden' => true, 'decision_notes' => $draft['decision_notes'] . ' WARNING: could not fetch full text for 1 consulted source URL(s).'] + $draft) === 0.75);
$check('the AI\'s own 0.3 is a real 0.3', checkRunRescoreRepairedDraft(['ai_self_confidence' => 0.3] + $draft) === null);
$check('a draft scored by the older rules is left alone', checkRunRescoreRepairedDraft(array_diff_key($draft, ['ai_self_confidence' => 1])) === null);
$check('one already re-scored is not re-scored again', checkRunRescoreRepairedDraft(['decision_notes' => $draft['decision_notes'] . ' ' . CHECK_RUN_RESCORED_NOTE] + $draft) === null);
$check('evidence records are never touched', checkRunRescoreRepairedDraft(['record_stage' => 'evidence'] + $draft) === null);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
