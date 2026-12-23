<?php

/** A correction to a state's Adaptive Topic reaches associations that already have a customized copy of it. */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use HOAKit\GovdocModifiedService;
use HOAKit\LegalPackageResolver;
use HOAKit\TemplateExpressionHandler;

$passed = 0;
$check = static function (bool $ok, string $claim) use (&$passed): void {
    if (!$ok) throw new RuntimeException("FAILED: {$claim}");
    $passed++;
};
$dir = sys_get_temp_dir() . '/hoa-topic-currency-' . bin2hex(random_bytes(8));
$topic = 'enforcement/due_process';
$statePath = $dir . "/legal/jurisdictions/us/ca/{$topic}.md";
$copyPath = $dir . "/assn/Govdoc_Modified/{$topic}.md";
mkdir(dirname($statePath), 0700, true);
mkdir(dirname($copyPath), 0700, true);

try {
    $old = 'Deliver the decision within 15 days.';
    $copy = "{$old} Our Bylaws add a second notice.";
    file_put_contents($statePath, $old);
    file_put_contents($copyPath, $copy);
    file_put_contents($dir . '/assn/Govdoc_Modified/extraction_metadata.json', json_encode(['extracted_topics' => [$topic]]));
    file_put_contents($dir . '/assn/Govdoc_Modified/topic_result_cache.json', json_encode(['k' => [
        'topic_key' => $topic, 'jurisdiction_key' => 'us/ca', 'content' => $copy, 'ai_modified' => true, 'base_hash' => hash('sha256', $old),
    ]]));

    $service = new GovdocModifiedService('test', $dir . '/assn');
    $resolver = new LegalPackageResolver('', $dir . '/legal');
    $baseFor = static fn(string $key): string => $resolver->content($key, 'us/ca');
    $render = static function () use ($service, $resolver, $topic): string {
        $handler = new TemplateExpressionHandler();
        $handler->setLegalPackageResolver($resolver);
        $handler->setGovdocModifiedService($service);
        return (string)$handler->processTemplate('{adaptiveTopic("' . $topic . '")}', ['country' => 'us', 'state_abbr' => 'CA'])['processedContent'];
    };

    $check(str_contains($render(), 'second notice'), 'a customized copy built from the current state text is published');
    $check($service->topicsNeedingExtraction([$topic], $baseFor) === [], 'a current copy is not prepared again');

    file_put_contents($statePath, 'Deliver the decision within 14 days.');
    $published = $render();
    $check(str_contains($published, '14 days') && !str_contains($published, '15 days'), 'after a correction the corrected state text is published, not the older copy');
    $check($service->topicsNeedingExtraction([$topic], $baseFor) === [$topic], 'the outdated copy is prepared again on the next AI Enhance run');
    $check(is_file($copyPath), 'the outdated copy is set aside, not deleted');

    file_put_contents($statePath, $old);
    file_put_contents($copyPath, 'Text of unknown origin.');
    $check(!str_contains($render(), 'unknown origin'), 'a copy with no record of the text it was built from is not published');

    // The same file can be read more than once, for example after the PDF reader improves.
    mkdir($dir . '/assn/governing_docs', 0700, true);
    file_put_contents($dir . '/assn/governing_docs/Bylaws.pdf', 'scan');
    $read = static fn(string $text, string $at) => file_put_contents($dir . '/assn/governing_docs/Bylaws.analysis.json', json_encode(['processed_at' => $at, 'chunks' => [['text' => $text]]]));
    $read('Article 1', '2026-05-01T09:00:00-08:00');
    $service->invalidate();
    $check(!is_file($copyPath) && !$service->needsInvalidation(), 'invalidating removes the copies and records what the next ones depend on');
    $read('Article 1', '2026-06-01T09:00:00-08:00');
    $check(!$service->needsInvalidation(), 'reading a document again with the same outcome keeps its results');
    $read('Article 1 and Article 2', '2026-06-02T09:00:00-08:00');
    $check($service->needsInvalidation(), 'different text from the same file makes its results outdated');
    echo "{$passed} passed, 0 failed\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $path) {
        $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
    }
    rmdir($dir);
}
