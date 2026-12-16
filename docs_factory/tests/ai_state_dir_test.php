<?php
/**
 * AI state location (docs_factory/src/AI/AiStateDir.php): the server's own folder when
 * AI_STATE_DIR is set, the legal packages cache otherwise.
 *
 *     php docs_factory/tests/ai_state_dir_test.php
 */

chdir(__DIR__ . '/../..');
require_once 'vendor/autoload.php';

use HOAKit\AI\AiAccountStatus;
use HOAKit\AI\AiCallCalibrator;
use HOAKit\AI\AiSpendLedger;
use HOAKit\AI\AiStateDir;

$pass = 0;
$check = function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) {
        throw new RuntimeException("FAIL $label");
    }
    $pass++;
    echo "PASS $label\n";
};
$calibrationPath = static function (): string {
    $property = new ReflectionProperty(AiCallCalibrator::class, 'path');
    return $property->getValue(AiCallCalibrator::forFlow('test', 'model', 'provider'));
};

$original = getenv('AI_STATE_DIR');
try {
    putenv('AI_STATE_DIR');
    $cache = realpath('docs_factory/gendocs/legal_packages/cache');
    $check(realpath(AiStateDir::path()) === $cache, 'without AI_STATE_DIR, AI state stays in the legal packages cache');
    $check(realpath(dirname($calibrationPath())) === $cache && basename($calibrationPath()) === 'extraction_calibration.json',
        'calibration file unchanged on developer machines');

    putenv('AI_STATE_DIR=/var/hoakit-ai-state/');
    $check(AiStateDir::path('extraction_calibration.json') === '/var/hoakit-ai-state/extraction_calibration.json', 'AI_STATE_DIR moves AI state');
    $check($calibrationPath() === '/var/hoakit-ai-state/extraction_calibration.json', 'call calibration follows AI_STATE_DIR');
    $check(AiSpendLedger::dir() === '/var/hoakit-ai-state/spend_ledgers', 'spend ledgers follow AI_STATE_DIR');
    $check(AiAccountStatus::path() === '/var/hoakit-ai-state/ai_account_status.json', 'account status follows AI_STATE_DIR');
} finally {
    putenv($original === false ? 'AI_STATE_DIR' : "AI_STATE_DIR=$original");
}

echo "$pass passed\n";
