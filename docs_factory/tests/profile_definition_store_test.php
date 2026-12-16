<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\JurisdictionSync;
use HOAKit\ProfileDefinitionStore;

function assertStore(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

if (($argv[1] ?? '') === '--worker') {
    for ($i = 0; $i < 5; $i++) {
        ProfileDefinitionStore::update($argv[2], static function (string $original): string {
            $data = json_decode($original, false, 64, JSON_THROW_ON_ERROR);
            usleep(10000);
            $data->counter++;
            return json_encode($data, JSON_THROW_ON_ERROR);
        });
    }
    exit;
}

$directory = sys_get_temp_dir() . '/hoa-profile-store-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot create test directory.');
$path = $directory . '/formfields.json';
try {
    $initial = '{"section":{"country":{"type":"text","hlpMsg":"Custom help","extra":{}},"state_abbr":{"type":"text"},"mg_country":{"type":"text"},"mg_state_abbr":{"type":"text"},"other":{"object":{},"list":[]}}}';
    file_put_contents($path, $initial);
    $result = JurisdictionSync::applyToFormfields($path, dirname(__DIR__) . '/jurisdictions/generated');
    assertStore(file_get_contents($result['backup']) === $initial, 'Backup must contain exact original bytes.');
    $data = json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR);
    assertStore($data->section->country->hlpMsg === 'Custom help', 'Country help must be preserved.');
    assertStore($data->section->mg_country->hlpMsg !== '', 'Missing country help gets the default.');
    assertStore($data->section->country->extra instanceof stdClass, 'Empty field objects must remain objects.');
    assertStore($data->section->other->object instanceof stdClass && $data->section->other->list === [], 'Unknown objects and arrays must remain distinct.');
    assertStore($data->section->state_abbr->depends_on === 'country' && $data->section->mg_state_abbr->depends_on === 'mg_country', 'State dependencies must be populated.');
    assertStore($data->section->country->options instanceof stdClass, 'Generated options must be objects.');
    $first = file_get_contents($path);
    $again = JurisdictionSync::applyToFormfields($path, dirname(__DIR__) . '/jurisdictions/generated');
    assertStore(file_get_contents($path) === $first && file_get_contents($again['backup']) === $first, 'Repeated sync must be idempotent and backed up.');
    assertStore($again['backup'] !== $result['backup'], 'Backups from the same second must not overwrite each other.');

    $real = file_get_contents(dirname(__DIR__) . '/formfields.json');
    file_put_contents($path, $real);
    chmod($path, 0640);
    JurisdictionSync::applyToFormfields($path, dirname(__DIR__) . '/jurisdictions/generated');
    clearstatcache(true, $path);
    assertStore((fileperms($path) & 0777) === 0640, 'Replacement must preserve permissions.');
    $before = json_decode($real, false, 64, JSON_THROW_ON_ERROR);
    $after = json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR);
    foreach ([$before, $after] as $definition) {
        foreach ($definition as $section) {
            if (!$section instanceof stdClass) continue;
            foreach (['country', 'state_abbr', 'mg_country', 'mg_state_abbr'] as $name) {
                unset($section->$name);
            }
        }
    }
    assertStore(json_encode($before, JSON_THROW_ON_ERROR) === json_encode($after, JSON_THROW_ON_ERROR), 'Sync must preserve all unrelated real-definition data.');
    file_put_contents($path, $first);
    try {
        ProfileDefinitionStore::update($path, static function (): string {
            throw new RuntimeException('Rejected draft');
        });
        throw new RuntimeException('Failed transform unexpectedly succeeded.');
    } catch (RuntimeException $error) {
        assertStore($error->getMessage() === 'Rejected draft', 'Transform failure must propagate.');
    }
    assertStore(file_get_contents($path) === $first, 'Failed transform must not write.');
    chmod($directory, 0500);
    clearstatcache();
    try {
        if (!is_writable($directory)) {
            try {
                ProfileDefinitionStore::update($path, static fn(): string => '{"replacement":true}');
                throw new RuntimeException('Backup failure unexpectedly succeeded.');
            } catch (RuntimeException $error) {
                assertStore(str_contains($error->getMessage(), 'stage profile definition'), 'Backup failure must be reported.');
            }
            assertStore(file_get_contents($path) === $first, 'Backup failure must prevent the live write.');
        }
    } finally {
        chmod($directory, 0700);
    }
    try {
        ProfileDefinitionStore::update($path, static function () use ($path): string {
            file_put_contents($path, '{"external":true}');
            return '{"replacement":true}';
        });
        throw new RuntimeException('External modification unexpectedly succeeded.');
    } catch (RuntimeException $error) {
        assertStore(str_contains($error->getMessage(), 'changed during'), 'External change must be detected.');
    }
    assertStore(file_get_contents($path) === '{"external":true}', 'External change must not be overwritten.');

    file_put_contents($path, '{"counter":0}');
    $workers = [];
    for ($i = 0; $i < 4; $i++) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start worker.');
        $workers[] = [$process, $pipes];
    }
    foreach ($workers as [$process, $pipes]) {
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        assertStore(proc_close($process) === 0, "Worker failed: $stdout $stderr");
    }
    $counter = json_decode(file_get_contents($path), false, 64, JSON_THROW_ON_ERROR);
    assertStore($counter->counter === 20, 'Concurrent updates must not be lost.');
    echo "PASS jurisdiction sync, fidelity, backups, failure handling and concurrent updates\n";
} finally {
    foreach (glob($directory . '/*') as $file) unlink($file);
    rmdir($directory);
}
