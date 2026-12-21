<?php

require_once __DIR__ . '/../src/CompositionScreener.php';

$screener = new \HOAKit\CompositionScreener([]);
$prescan = ['stats' => []];
$screening = [
    'window_count' => 1,
    'flagged_count' => 1,
    'windows' => [[
        'flagged' => true,
        'window_id' => 'w1',
        'topic_keys' => ['topic/one', 'topic/two'],
    ]],
];
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
};
$render = static function (array $harmonization) use ($screener, $prescan, $screening): string {
    return $screener->renderReport($prescan, $screening + ['harmonization' => $harmonization]);
};

$disabled = $render(['enabled' => false, 'ai_enhance_enabled' => false, 'dry_run' => true]);
$check(str_contains($disabled, 'AI optimization did not run for this report'), 'Disabled optimization must not claim it ran.');
$check(str_contains($disabled, 'AI optimization requested: no'), 'Disabled option must be reported.');
$check(str_contains($disabled, 'Test-only setting active: yes'), 'Test-only setting must be reported.');
$check(!str_contains($disabled, 'nothing saved'), 'Test-only setting must not claim no files were saved.');
$check(!str_contains($disabled, 'Every repetitive group found above is sent'), 'The report must not claim every group was sent.');
$check(!str_contains($disabled, 'Legal optimization checkbox'), 'The report must not use the former checkbox label.');

$notAvailable = $render(['enabled' => false, 'ai_enhance_enabled' => true]);
$check(str_contains($notAvailable, 'AI optimization requested: yes'), 'Requested enhancement must remain visible.');
$check(str_contains($notAvailable, 'AI optimization did not run for this report'), 'An unavailable rewrite must not be called an unchecked option.');

$deferred = $render(['enabled' => false, 'deferred' => true, 'ai_enhance_enabled' => true]);
$check(str_contains($deferred, 'AI optimization was deferred'), 'Deferred optimization must not be described as disabled.');

$failed = $render([
    'enabled' => true, 'ai_enhance_enabled' => true, 'windows_examined' => 1,
    'failed_windows' => 1, 'rewritten_entries' => 0,
    'skipped_windows' => [['window_id' => 'w1', 'reason' => 'Request failed.']],
]);
$check(str_contains($failed, 'AI optimization did not rewrite any sections'), 'Failures must not be described as no worthwhile work.');
$check(str_contains($failed, 'Groups where optimization failed: 1'), 'Failures must be counted.');
$check(str_contains($failed, '### Groups left unchanged') && str_contains($failed, 'Request failed.'), 'The failure reason must be shown.');
$check(!str_contains($failed, 'did not find anything worth rewriting'), 'A failure must not look like a clean result.');

$partial = $render([
    'enabled' => true, 'ai_enhance_enabled' => true, 'windows_examined' => 2,
    'harmonized_windows' => 1, 'rewritten_entries' => 1,
    'skipped_windows' => [['window_id' => 'w2', 'reason' => 'Fewer than two resolvable entries.']],
]);
$check(str_contains($partial, 'AI optimization rewrote some sections'), 'Partial rewrites must not claim all groups were rewritten.');
$check(str_contains($partial, 'Repetitive groups selected for optimization: 2'), 'Selected groups must not be counted as AI calls.');
$check(str_contains($partial, 'Groups with successful AI results (including unchanged): 1'), 'Successful AI results must be counted.');
$check(str_contains($partial, 'Fewer than two resolvable entries.'), 'Pre-request skips must remain visible.');

$unchanged = $render([
    'enabled' => true, 'ai_enhance_enabled' => true, 'windows_examined' => 1,
    'harmonized_windows' => 1, 'rewritten_entries' => 0,
]);
$check(str_contains($unchanged, 'Groups with successful AI results (including unchanged): 1'),
    'An unchanged AI response must be counted as successful.');
$check(str_contains($unchanged, 'Individual sections rewritten: 0'),
    'An unchanged AI response must not be reported as a rewrite.');
$check(!str_contains($unchanged, 'Groups the AI successfully rewrote'),
    'A successful response must not be mistaken for a changed group.');

$missing = $screener->renderReport($prescan, $screening);
$check(str_contains($missing, 'does not include an AI optimization result'), 'Missing results must not be described as disabled.');

echo "$checks composition report checks passed\n";
