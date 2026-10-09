<?php

/**
 * Topic text is only as current as the sources it was written from. Rejected sources must never
 * reach generation, and a change in a topic's sources must mark it out of date.
 */
chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

$pass = 0;
$fail = 0;
$check = function (string $l, bool $ok, string $got = '') use (&$pass, &$fail) {
    if ($ok) {
        $pass++;
        echo "  PASS  $l\n";
    } else {
        $fail++;
        echo "  FAIL  $l -> $got\n";
    }
};

$rules = ['sources' => [
    ['citation' => 'Code § 1 (bundle)', 'topic_keys' => ['election/quorum'], 'admission_status' => 'rejected'],
    ['citation' => 'Code § 1', 'topic_keys' => ['election/quorum']],
    ['citation' => 'Code § 2', 'topic_keys' => ['election/timeline']],
]];

echo "A: what generation is given\n";
$normalized = normalizeSourcesForCheck($rules);
$check('positions are kept, so lookups by position still work', array_column($normalized, 'source_index') === [0, 1, 2], json_encode(array_column($normalized, 'source_index')));
$given = array_column(filterSourcesConsultedForTopic($normalized, 'election/quorum'), 'citation');
$check('a rejected source is never passed to generation', $given === ['Code § 1'], json_encode($given));
$fallback = array_column(filterSourcesConsultedForTopic($normalized, 'meetings/minutes_requirement'), 'citation');
$check('nor through the "nothing tagged" fallback', !in_array('Code § 1 (bundle)', $fallback, true), json_encode($fallback));

echo "\nB: a topic's source basis\n";
$now = topicSourceBasisSignature(normalizeSourcesForCheck($rules), 'election/quorum');
$check('only sources tagged for the topic count', $now === topicSourceBasisSignature([['citation' => 'Code § 1', 'topic_keys' => ['election/quorum']]], 'election/quorum'), '');
$withBundle = topicSourceBasisSignature([['citation' => 'Code § 12 (bundle)', 'topic_keys' => ['election/quorum']], ['citation' => 'Code § 1', 'topic_keys' => ['election/quorum']]], 'election/quorum');
$check('text written with a since-rejected source has a different basis', $withBundle !== $now, '');
$reworded = topicSourceBasisSignature([['citation' => 'Code § 1 (Powers of the board)', 'url' => 'https://example.gov/new', 'topic_keys' => ['election/quorum']], ['citation' => 'CODE § 1', 'topic_keys' => ['election/quorum']]], 'election/quorum');
$check('a reworded or duplicated citation of the same section leaves the basis alone', $reworded === $now, $reworded . ' vs ' . $now);
$check('a different section changes it', topicSourceBasisSignature([['citation' => 'Code § 2', 'topic_keys' => ['election/quorum']]], 'election/quorum') !== $now);
$check('a basis recorded under the citation-text signature is still read', topicSourceBasisSignatureLegacy(normalizeSourcesForCheck($rules), 'election/quorum') !== '' && !str_starts_with(topicSourceBasisSignatureLegacy(normalizeSourcesForCheck($rules), 'election/quorum'), 'v2:'));
$check('a topic with no tagged source has a stable basis', topicSourceBasisSignature([], 'meetings/minutes_requirement') === 'none', '');
$check('an unrelated topic is unaffected', topicSourceBasisSignature(normalizeSourcesForCheck($rules), 'election/timeline') === topicSourceBasisSignature([['citation' => 'Code § 2', 'topic_keys' => ['election/timeline']]], 'election/timeline'), '');

echo "\nC: text for a subject that lost its last source is retired\n";
$jKey = 'test/topicretire';
$dir = systemBase() . '/jurisdictions/' . $jKey;
foreach (['election', 'meetings'] as $cat) @mkdir($dir . '/' . $cat, 0775, true);
file_put_contents($dir . '/rules.json', json_encode(['sources' => [
    ['citation' => 'Bundle', 'topic_keys' => ['election/quorum', 'election/timeline'], 'admission_status' => 'rejected'],
    ['citation' => 'Kept', 'topic_keys' => ['election/timeline']],
]]));
foreach (['election/quorum', 'election/timeline', 'meetings/minutes_requirement'] as $t) file_put_contents($dir . '/' . $t . '.md', 'Local text for ' . $t);
$would = array_column(retireUnsupportedTopicFiles($jKey, 'system', false), 'topic_key');
$check('only the subject whose last source was set aside', $would === ['election/quorum'], json_encode($would));
retireUnsupportedTopicFiles($jKey, 'system', true);
$check('its local text is out of use', !is_file($dir . '/election/quorum.md'), '');
$check('a still-covered subject keeps its text', is_file($dir . '/election/timeline.md'), '');
$check('a subject that never had a source keeps its text', is_file($dir . '/meetings/minutes_requirement.md'), '');
$archived = glob(systemBase() . '/cache/retired_topics/test_topicretire/election/*quorum.md') ?: [];
$check('the retired text is archived, not deleted', count($archived) === 1, (string)count($archived));
$check('fallback jurisdictions are never touched', retireUnsupportedTopicFiles('us/default', 'system', false) === [], '');
foreach ($archived as $f) @unlink($f);
@rmdir(systemBase() . '/cache/retired_topics/test_topicretire/election');
@rmdir(systemBase() . '/cache/retired_topics/test_topicretire');
foreach (glob($dir . '/*/*.md') ?: [] as $f) @unlink($f);
foreach (['election', 'meetings'] as $cat) @rmdir($dir . '/' . $cat);
@unlink($dir . '/rules.json');
@rmdir($dir);
@rmdir(dirname($dir));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
