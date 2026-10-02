<?php

/**
 * The rules file storage layer: unknown fields survive a read, writes are whole (no temporary file
 * or lock left in the data folder), and updateRulesJson() applies a change to the file as it is now.
 */

chdir(dirname(__DIR__, 2));
require_once 'docs_factory/config.php';
require_once 'docs_factory/utilities/legal_maint.php';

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

$jKey = 'test/storage';
$dir = systemBase() . '/jurisdictions/' . $jKey;

echo "A: fields the reader does not know are kept\n";
saveRulesJson($jKey, 'system', ['jurisdiction' => $jKey, 'sources' => [[
    'citation' => '§ 1-101',
    'url' => 'https://example.gov/1-101',
    'future_field' => 'kept',
    'topic_discovery' => ['meetings/notice_requirement' => ['confidence' => 0.9, 'future_entry_field' => 7]],
]], 'documents_read' => ['https://example.gov/act.pdf' => ['read_at' => 'x']]]);
$rules = loadRulesJson($jKey, 'system');
$check('an unknown source field survives', ($rules['sources'][0]['future_field'] ?? null) === 'kept', json_encode($rules['sources'][0]['future_field'] ?? null));
$check('an unknown topic-entry field survives', ($rules['sources'][0]['topic_discovery']['meetings/notice_requirement']['future_entry_field'] ?? null) === 7);
$check('known fields are still typed and defaulted', ($rules['sources'][0]['admission_status'] ?? null) === '' && is_array($rules['sources'][0]['topic_keys'] ?? null));
$check('a top-level field survives', isset($rules['documents_read']['https://example.gov/act.pdf']));

echo "\nB: updates apply to the file as it is now\n";
$stale = loadRulesJson($jKey, 'system');
updateRulesJson($jKey, 'system', static function (array &$r): bool {
    $r['counter'] = ($r['counter'] ?? 0) + 1;
    return true;
});
updateRulesJson($jKey, 'system', static function (array &$r): bool {
    $r['counter'] = ($r['counter'] ?? 0) + 1;
    return true;
});
$check('two updates both landed', (loadRulesJson($jKey, 'system')['counter'] ?? 0) === 2, json_encode(loadRulesJson($jKey, 'system')['counter'] ?? null));
updateRulesJson($jKey, 'system', static function (array &$r): bool {
    $r['counter'] = 99;
    return false;
});
$check('returning false saves nothing', (loadRulesJson($jKey, 'system')['counter'] ?? 0) === 2);
$check('a nested update does not deadlock', updateRulesJson($jKey, 'system', static function (array &$r) use ($jKey): bool {
    return saveRulesJson($jKey, 'system', $r);
}) === true);

echo "\nC: nothing but the rules file is left in the data folder\n";
$check('no temporary or lock files', array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) === ['rules.json'], json_encode(scandir($dir)));

@unlink($dir . '/rules.json');
@rmdir($dir);
$check('scratch jurisdiction removed', !is_dir($dir));

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
