<?php

$_SERVER['REQUEST_METHOD'] = 'CLI';
$_SERVER['HTTP_X_HOA_MODE'] = 'author';
$_SESSION = ['login' => true, 'is_author' => true, 'author_id' => '47'];
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../vendor/autoload.php';

$sandbox = sys_get_temp_dir() . '/hoa-governing-author-' . bin2hex(random_bytes(8));
$path_userfiles = $sandbox . '/userfiles/';
$path_authorfiles = $sandbox . '/authorfiles/';
$id = '123456789012TESTAA';
$authorRoot = $path_authorfiles . '47/test_profile_inputs/' . $id;
$normalRoot = $path_userfiles . $id;
$checks = 0;

function checkGoverningAuthor(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
}

function removeGoverningTestDir(string $dir): void
{
    if (!is_dir($dir)) return;
    foreach (new DirectoryIterator($dir) as $entry) {
        if ($entry->isDot()) continue;
        if ($entry->isDir()) removeGoverningTestDir($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}

try {
    mkdir($authorRoot . '/governing_docs', 0700, true);
    mkdir($authorRoot . '/Govdoc_Modified/governance', 0700, true);
    mkdir($normalRoot . '/governing_docs', 0700, true);
    file_put_contents($authorRoot . '/governing_docs/test.txt', 'Author test document.');
    file_put_contents($normalRoot . '/governing_docs/real.txt', 'Normal association document.');
    file_put_contents($authorRoot . '/Govdoc_Modified/governance/example.md', 'ISOLATED AUTHOR TOPIC');

    checkGoverningAuthor(getGoverningDataRoot($id) === $authorRoot, 'Author inputs use the selected test association.');
    foreach (['../escape', '1', 'invalid/id'] as $invalid) {
        try {
            getGoverningDataRoot($invalid);
            throw new RuntimeException('Invalid test association was accepted.');
        } catch (InvalidArgumentException $expected) {
            $checks++;
        }
    }
    $overlay = new \HOAKit\GoverningInsertOverlayService();
    $loadDocs = new ReflectionMethod($overlay, 'loadGoverningDocuments');
    $docs = $loadDocs->invoke($overlay, $id);
    checkGoverningAuthor(count($docs) === 1 && $docs[0]['name'] === 'test.txt', 'Author overlay reads only test documents.');
    $ledger = new \HOAKit\CompositionLedger($id, 'Guide', 'run');
    checkGoverningAuthor(str_starts_with($ledger->prescanPath(), $authorRoot . '/documents/'), 'Author composition artifacts are isolated.');

    $worker = <<<'PHP'
session_start();
$_SESSION = ['login' => true, 'is_author' => true, 'author_id' => '47'];
$_SERVER['HTTP_X_HOA_MODE'] = 'author';
$_SERVER['REQUEST_METHOD'] = 'POST';
require $argv[1] . '/docs_factory/config.php';
$path_userfiles = $argv[2] . '/userfiles/';
$path_authorfiles = $argv[2] . '/authorfiles/';
$_POST = [
    'action' => 'processTemplate',
    'content' => $argv[4],
    'variables_json' => '{}',
    'context' => ['assn_id' => $argv[3], 'create_ai_enhance_enabled' => $argv[5],
        'is_author_mode_test_publish' => 'true']
];
require $argv[1] . '/docs_factory/utilities/symfony_expression_processor.php';
PHP;
    $evaluate = static function (string $content, string $enabled) use ($worker, $sandbox, $id): array {
        $process = proc_open([PHP_BINARY, '-r', $worker, dirname(__DIR__, 2), $sandbox, $id, $content, $enabled],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Could not start expression processor.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) throw new RuntimeException('Expression processor failed: ' . $error);
        $result = json_decode($output, true);
        if (!is_array($result)) throw new RuntimeException('Invalid expression response: ' . $output . $error);
        return $result;
    };
    $enabled = $evaluate('{adaptiveTopic("governance/example")}', 'true');
    $disabled = $evaluate('{adaptiveTopic("governance/example")}', 'false');
    checkGoverningAuthor($enabled['success'] && str_contains($enabled['processedContent'], 'ISOLATED AUTHOR TOPIC'),
        'Enabled Test Publish uses isolated governing-topic content.');
    checkGoverningAuthor($disabled['success'] && !str_contains($disabled['processedContent'], 'ISOLATED AUTHOR TOPIC'),
        'Disabled governing integration does not use cached governing-topic content.');
    $math = $evaluate('{3 + 2}', 'false');
    checkGoverningAuthor($math['success'] && trim($math['processedContent']) === '5', 'Math remains addition.');
    file_put_contents($authorRoot . '/Govdoc_Modified/extraction_metadata.json', json_encode([
        'govdoc_fingerprints' => ['test.txt' => hash_file('sha256', $authorRoot . '/governing_docs/test.txt')]
    ]));
    unlink($authorRoot . '/governing_docs/test.txt');
    $removed = $evaluate('{adaptiveTopic("governance/example")}', 'true');
    checkGoverningAuthor($removed['success'] && !str_contains($removed['processedContent'], 'ISOLATED AUTHOR TOPIC'),
        'Removed documents must not leave stale author topics active.');

    $GLOBALS['hoa_request_context'] = ['mode' => 'normal', 'explicit' => true];
    checkGoverningAuthor(getGoverningDataRoot($id) === $normalRoot, 'Normal-mode governing storage is unchanged.');
    $docs = $loadDocs->invoke($overlay, $id);
    checkGoverningAuthor(count($docs) === 1 && $docs[0]['name'] === 'real.txt', 'Normal overlay reads normal documents.');
    $handler = new \HOAKit\TemplateExpressionHandler();
    $gate = new ReflectionMethod($handler, 'getOverlayGateState');
    foreach ([false, true] as $choice) {
        $handler->setGenerationContext(['mode' => 'normal_create_document', 'generation_run_id' => 'run',
            'assn_id' => $id, 'create_ai_enhance_enabled' => $choice]);
        checkGoverningAuthor($gate->invoke($handler)['enabled'] === $choice,
            'Normal governing overlays must respect the explicit AI Enhance choice.');
    }
    $handler->setGenerationContext(['mode' => 'normal_create_document', 'generation_run_id' => 'run', 'assn_id' => $id]);
    checkGoverningAuthor($gate->invoke($handler)['enabled'] === true, 'Legacy contexts retain their fallback.');
    echo "$checks passed, 0 failed\n";
} finally {
    removeGoverningTestDir($sandbox);
}
