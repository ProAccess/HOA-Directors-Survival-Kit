<?php

namespace HOAKit;

/**
 * Reads prior governing-document comparisons without running AI or modifying files.
 */
final class AttorneyAdaptiveTopicReportService
{
    private array $authorityCache = [];

    public function __construct(
        private string $associationRoot,
        private string $authorLegalBase,
        private string $systemLegalBase
    ) {
        $this->associationRoot = rtrim($associationRoot, '/');
    }

    public function report(string $associationId, string $jurisdiction, array $availableDocuments, array $unavailableDocuments): array
    {
        $result = ['topics_available' => 0, 'topics_compared' => [], 'topics_missing' => [], 'defects' => []];
        $topicKeys = $this->stateTopicKeys($jurisdiction);
        $result['topics_available'] = count($topicKeys);
        $result['topics_missing'] = array_keys($topicKeys);
        sort($result['topics_missing']);
        if (!$availableDocuments || $unavailableDocuments || !$topicKeys) {
            return $result;
        }

        $cachePath = $this->associationRoot . '/Govdoc_Modified/topic_result_cache.json';
        if (is_link($cachePath) || !is_file($cachePath)) {
            return $result;
        }
        $cache = json_decode((string)file_get_contents($cachePath), true);
        if (!is_array($cache)) {
            throw new \RuntimeException('The saved Adaptive Topic comparison results could not be read.');
        }
        $govdocService = new GovdocModifiedService($associationId, $this->associationRoot);
        $fingerprints = $govdocService->computeGovdocFingerprints();
        $fingerprintHash = hash('sha256', json_encode($fingerprints, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]');
        $docsDir = $this->associationRoot . '/governing_docs';
        $latestAnalysis = 0;
        foreach ($availableDocuments as $name) {
            $sidecar = $docsDir . '/' . pathinfo($name, PATHINFO_FILENAME) . '.analysis.json';
            $mtime = filemtime($sidecar);
            if ($mtime === false) {
                throw new \RuntimeException('A governing-document analysis could not be checked.');
            }
            $latestAnalysis = max($latestAnalysis, $mtime);
        }

        $resolver = new LegalPackageResolver($this->authorLegalBase, $this->systemLegalBase);
        $latest = [];
        foreach ($cache as $record) {
            if (!is_array($record) || ($record['jurisdiction_key'] ?? '') !== $jurisdiction
                || ($record['govdoc_hash'] ?? '') !== $fingerprintHash) {
                continue;
            }
            $topic = $record['topic_key'] ?? '';
            $updated = strtotime((string)($record['updated_at'] ?? ''));
            if (!is_string($topic) || !isset($topicKeys[$topic]) || $updated === false || $updated < $latestAnalysis
                || !is_array($record['conflicts'] ?? null)) {
                continue;
            }
            if (isset($latest[$topic]) && $latest[$topic]['time'] >= $updated) {
                continue;
            }
            $meta = $resolver->contentWithMeta($topic, $jurisdiction);
            if (!$this->isExactJurisdictionPath($meta['resolved_path'], $jurisdiction)
                || ($record['base_hash'] ?? '') !== $meta['source_hash']) {
                continue;
            }
            $latest[$topic] = ['time' => $updated, 'record' => $record, 'path' => $meta['resolved_path']];
        }

        ksort($latest);
        $result['topics_missing'] = array_keys(array_diff_key($topicKeys, $latest));
        sort($result['topics_missing']);
        foreach ($latest as $topic => $entry) {
            $record = $entry['record'];
            $hasExplicitConflicts = is_array($record['attorney_conflicts'] ?? null)
                && array_is_list($record['attorney_conflicts']);
            $result['topics_compared'][] = [
                'topic' => $topic,
                'date' => (string)$record['updated_at'],
                'outcome' => $hasExplicitConflicts ? 'recorded' : 'unverified',
                'authorities' => $this->authoritiesForTopic($entry['path'], $jurisdiction, $topic),
            ];
            foreach ($hasExplicitConflicts ? $record['attorney_conflicts'] : $record['conflicts'] as $conflict) {
                if (!is_array($conflict)) {
                    continue;
                }
                $source = trim((string)($conflict['source'] ?? ''));
                $quote = trim((string)($conflict['text'] ?? ''));
                $reason = trim((string)($conflict['reason'] ?? ''));
                if ($source === '' || $quote === '' || $reason === '') {
                    continue;
                }
                $result['defects'][] = [
                    'category' => $topic,
                    'severity' => 'unclassified',
                    'document' => $source,
                    'matched_text' => $quote,
                    'recommendation' => $reason,
                    'statute_reference' => 'See the cited state Adaptive Topic; verify its authorities.',
                    'comparison_date' => (string)$record['updated_at'],
                ];
            }
        }
        return $result;
    }

    private function authoritiesForTopic(string $topicPath, string $jurisdiction, string $topic): array
    {
        $rulesPath = '';
        foreach ([$this->authorLegalBase, $this->systemLegalBase] as $base) {
            if ($base === '') {
                continue;
            }
            $dir = realpath(rtrim($base, '/') . '/jurisdictions/' . $jurisdiction);
            $realTopic = realpath($topicPath);
            if ($dir !== false && $realTopic !== false && str_starts_with($realTopic, $dir . '/')) {
                $rulesPath = $dir . '/rules.json';
                break;
            }
        }
        if ($rulesPath === '' || !is_file($rulesPath)) {
            return [];
        }
        if (!array_key_exists($rulesPath, $this->authorityCache)) {
            $rules = json_decode((string)file_get_contents($rulesPath), true);
            if (!is_array($rules)) {
                throw new \RuntimeException('The state authority metadata could not be read.');
            }
            $this->authorityCache[$rulesPath] = $rules;
        }
        $authorities = [];
        foreach (($this->authorityCache[$rulesPath]['sources'] ?? []) as $source) {
            if (!is_array($source) || ($source['admission_status'] ?? '') !== 'admitted') {
                continue;
            }
            $discovery = is_array($source['topic_discovery'] ?? null) ? ($source['topic_discovery'][$topic] ?? null) : null;
            $verification = is_array($discovery) ? ($discovery['verification'] ?? null) : null;
            if (($discovery['admission_status'] ?? '') !== 'admitted'
                || !is_array($verification) || !empty($verification['sections_not_on_page'])) {
                continue;
            }
            $citation = trim((string)($verification['citation_claimed'] ?? ''));
            $url = trim((string)($verification['verified_url'] ?? ''));
            $date = trim((string)($verification['verified_at'] ?? ''));
            if ($citation !== '' && $url !== '' && $date !== '') {
                $authorities[$citation . '|' . $url] = ['citation' => $citation, 'url' => $url, 'verified_at' => $date];
            }
        }
        return array_values($authorities);
    }

    private function stateTopicKeys(string $jurisdiction): array
    {
        $keys = [];
        foreach ([$this->systemLegalBase, $this->authorLegalBase] as $base) {
            if ($base === '') {
                continue;
            }
            $dir = rtrim($base, '/') . '/jurisdictions/' . $jurisdiction;
            if (!is_dir($dir) || is_link($dir)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->isLink() || strtolower($file->getExtension()) !== 'md') {
                    continue;
                }
                $relative = substr($file->getPathname(), strlen($dir) + 1, -3);
                if (preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)+$~D', $relative)) {
                    $keys[$relative] = true;
                }
            }
        }
        return $keys;
    }

    private function isExactJurisdictionPath(?string $path, string $jurisdiction): bool
    {
        $realPath = $path === null ? false : realpath($path);
        if ($realPath === false) {
            return false;
        }
        foreach ([$this->authorLegalBase, $this->systemLegalBase] as $base) {
            if ($base === '') {
                continue;
            }
            $dir = realpath(rtrim($base, '/') . '/jurisdictions/' . $jurisdiction);
            if ($dir !== false && str_starts_with($realPath, $dir . '/')) {
                return true;
            }
        }
        return false;
    }
}
