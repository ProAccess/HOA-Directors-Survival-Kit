<?php

require dirname(__DIR__, 2) . '/vendor/autoload.php';

final class AttorneyTestAiClient
{
    public string $text = '';

    public function isConfigured(): bool
    {
        return true;
    }

    public function createMessage(array $messages, string $system, int $maxTokens, $options): array
    {
        return ['ok' => true, 'response' => ['content' => [['text' => $this->text]]]];
    }
}

$mock = new AttorneyTestAiClient();
function makeConfiguredAiClient(): AttorneyTestAiClient
{
    global $mock;
    return $mock;
}

$sandbox = sys_get_temp_dir() . '/hoa-attorney-capture-' . bin2hex(random_bytes(8));
mkdir($sandbox, 0700, true);
putenv('AI_STATE_DIR=' . $sandbox);
$remove = static function (string $dir) use (&$remove): void {
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir() && !$entry->isLink()) $remove($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
};

try {
    $service = new \HOAKit\GovdocModifiedService('test', $sandbox);
    $base = 'State guidance for meetings.';
    $documents = [['name' => 'Bylaws.txt', 'text' => 'The board meets monthly.']];
    $mock->text = json_encode(['status' => 'unchanged', 'entry' => $base, 'conflicts' => []]);
    $result = $service->extractAndSaveTopic('meetings/notice', 'us/fl', $base, $documents);
    if (empty($result['success']) || $result['attorney_conflicts'] !== []) {
        throw new RuntimeException('An explicit empty conflict result must be recorded.');
    }
    $mock->text = 'Unstructured response without conflict results.';
    $result = $service->extractAndSaveTopic('meetings/notice', 'us/fl', $base, $documents);
    if (empty($result['success']) || $result['attorney_conflicts'] !== null) {
        throw new RuntimeException('A fallback response must not be recorded as an empty conflict result.');
    }
    echo "2 attorney conflict capture checks passed\n";
} finally {
    $remove($sandbox);
}
