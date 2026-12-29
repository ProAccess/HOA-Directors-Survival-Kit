<?php

/**
 * A changed section whose AI comparison could not run is recorded as such, and the Next step says so rather than
 * repeating "to compare" with no reason. A comparison that later succeeds clears the note.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/source_integrity.php';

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

$jKey = 'test/compare-failed-' . getmypid();
$dir = systemBase() . '/jurisdictions/' . $jKey;
@mkdir($dir, 0775, true);

$from = hash('sha256', 'earlier');
$to = hash('sha256', 'later');
storeSourceEvidence($jKey, 'system', $from, 'Earlier reading of the section. Operators must give notice.');
storeSourceEvidence($jKey, 'system', $to, 'Later reading of the section. Operators must give notice.');

$write = static function (array $change) use ($dir): void {
    file_put_contents($dir . '/rules.json', json_encode(['jurisdiction_label' => 'Compare Test', 'sources' => [[
        'citation' => 'Test Code § 1.01',
        'url' => 'https://example.gov/1-01',
        'topic_keys' => ['meetings/notice_requirement'],
        'admission_status' => 'admitted',
        'link_status' => 'ok',
        'topic_discovery' => ['meetings/notice_requirement' => ['verification' => ['change' => $change]]],
    ]], 'integrity_last_check' => ['checked_at' => date('c'), 'healthy' => true]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
};
$why = static function () use ($jKey): string {
    foreach (sourceReadinessSummary($jKey)['next_steps'] as $s) if ($s['key'] === 'check') return (string)$s['why'];
    return '';
};
$change = ['baseline_content_hash' => $from, 'current_content_hash' => $to];

try {
    echo "A: a comparison that cannot run is remembered and explained\n";
    $write($change);
    $check('owed without a reason when nothing has been tried', str_contains($why(), 'changed section(s) to compare') && !str_contains($why(), 'could not run'), $why());

    $failing = new class {
        public function resolveEffectiveModel(): string
        {
            return 'stub';
        }
        public function createMessage(): array
        {
            return ['ok' => false, 'error' => 'stub'];
        }
    };
    $r = sourceReviewTextChanges($failing, $jKey, 'system');
    $check('the failure is counted', $r['failed'] === 1 && $r['judged'] === 0, json_encode($r));
    $saved = loadRulesJson($jKey, 'system')['sources'][0]['topic_discovery']['meetings/notice_requirement']['verification']['change'] ?? [];
    $check('the failure is stored with the change', !empty($saved['ai_review_failed_at']), json_encode($saved));
    $check('the Next step says the comparison could not run', str_contains($why(), 'could not run'), $why());

    echo "\nB: a later success clears the note\n";
    $ok = new class {
        public function resolveEffectiveModel(): string
        {
            return 'stub';
        }
        public function createMessage(): array
        {
            return ['ok' => true, 'response' => ['content' => [['type' => 'text', 'text' => '{"verdict":"law_changed","summary":"A deadline changed."}']]]];
        }
    };
    $r = sourceReviewTextChanges($ok, $jKey, 'system');
    $saved = loadRulesJson($jKey, 'system')['sources'][0]['topic_discovery']['meetings/notice_requirement']['verification']['change'] ?? [];
    $check('a real change is recorded for a person', $r['law_changed'] === 1 && ($saved['ai_review']['verdict'] ?? '') === 'law_changed', json_encode($r));
    $check('the failure note is gone', !isset($saved['ai_review_failed_at']), json_encode($saved));
} finally {
    array_map('unlink', glob($dir . '/*') ?: []);
    @rmdir($dir);
    @rmdir(dirname($dir));
    $evidenceDir = dirname(sourceEvidencePath($jKey, 'system', $from));
    array_map('unlink', glob($evidenceDir . '/*.txt') ?: []);
    @rmdir($evidenceDir);
}

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
