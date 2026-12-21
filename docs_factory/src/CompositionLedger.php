<?php

namespace HOAKit;

/**
 * CompositionLedger — Phase 1 of the composition tier.
 *
 * adaptiveTopic() resolves to a sentinel comment instead of content while the
 * generation pass loop runs. Once the document settles, every sentinel sits in
 * its true final position, which is the only point where entry adjacency can be
 * measured. This class owns that run-scoped store, the prescan artifact, and the
 * substitution that puts real content back.
 *
 * Storage: userfiles/{assn_id}/documents/{doc_folder}/.composition/
 */
class CompositionLedger
{
    public const SENTINEL_PATTERN = '/<!--ctx:([^:>]+):([0-9a-f]+(?:-\d+)?)-->/';

    private string $assnId;
    private string $docFolder;
    private string $runId;

    public function __construct(string $assnId, string $docFolder, string $runId)
    {
        $this->assnId = trim($assnId);
        $this->docFolder = trim($docFolder, '/');
        $this->runId = preg_replace('/[^A-Za-z0-9\-_.]/', '_', trim($runId)) ?: 'run';
    }

    public function isUsable(): bool
    {
        return $this->assnId !== '' && $this->docFolder !== '';
    }

    public static function sentinelFor(string $topicKey, string $entryKey): string
    {
        return '<!--ctx:' . $topicKey . ':' . $entryKey . '-->';
    }

    public static function hashContent(string $content): string
    {
        return substr(hash('sha256', $content), 0, 12);
    }

    /**
     * Records one resolved entry and returns the sentinel to emit in its place.
     *
     * Each call gets its own store key even when two insertions resolve to
     * identical text, so the occurrences can later diverge independently.
     */
    public function recordEntry(string $topicKey, string $jurisdictionKey, string $tier, string $content): string
    {
        $contentHash = self::hashContent($content);
        $entryKey = $contentHash . '-1';

        $this->mutateStore(function (array $store) use ($topicKey, $jurisdictionKey, $tier, $content, $contentHash, &$entryKey): array {
            $seq = 1;
            while (isset($store[$contentHash . '-' . $seq])) {
                $seq++;
            }
            $entryKey = $contentHash . '-' . $seq;

            $store[$entryKey] = [
                'topic_key' => $topicKey,
                'jurisdiction_key' => $jurisdictionKey,
                'resolved_tier' => $tier,
                'content' => $content,
                'content_hash' => $contentHash,
                'occurrence_seq' => $seq,
                'content_char_length' => strlen($content),
                'recorded_at' => date('c'),
            ];
            return $store;
        });

        return self::sentinelFor($topicKey, $entryKey);
    }

    /**
     * Walks the settled document and describes every sentinel in true reading order.
     *
     * Offsets and gaps are measured against the sentinel document, not the final
     * one, because the prose between two entries is what determines adjacency.
     */
    public function buildPrescan(string $markdown, string $templateId, string $jurisdictionKey): array
    {
        $store = $this->readStore();
        $headings = $this->buildHeadingIndex($markdown);

        $occurrences = [];
        $previousEnd = null;

        if (preg_match_all(self::SENTINEL_PATTERN, $markdown, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($matches as $index => $match) {
                $offset = (int)$match[0][1];
                $topicKey = (string)$match[1][0];
                $entryKey = (string)$match[2][0];
                $entry = $store[$entryKey] ?? null;

                $occurrences[] = [
                    'occurrence_index' => $index + 1,
                    'sentinel' => (string)$match[0][0],
                    'topic_key' => $topicKey,
                    'entry_key' => $entryKey,
                    'content_hash' => (string)($entry['content_hash'] ?? $entryKey),
                    'resolved_tier' => (string)($entry['resolved_tier'] ?? 'unknown'),
                    'jurisdiction_key' => (string)($entry['jurisdiction_key'] ?? $jurisdictionKey),
                    'content_char_length' => (int)($entry['content_char_length'] ?? 0),
                    'found_in_store' => $entry !== null,
                    'sentinel_char_offset' => $offset,
                    'heading_path' => $this->headingPathAt($headings, $offset),
                    'gap_before_chars' => $previousEnd === null ? null : max(0, $offset - $previousEnd),
                ];

                $previousEnd = $offset + strlen((string)$match[0][0]);
            }
        }

        $count = count($occurrences);
        foreach ($occurrences as $i => $occurrence) {
            $occurrences[$i]['gap_after_chars'] = ($i + 1 < $count)
                ? $occurrences[$i + 1]['gap_before_chars']
                : null;
        }

        return [
            'schema_version' => 'prescan-v1',
            'run_id' => $this->runId,
            'assn_id' => $this->assnId,
            'template_id' => $templateId,
            'jurisdiction_key' => $jurisdictionKey,
            'generated_at' => date('c'),
            'document_char_length' => strlen($markdown),
            'occurrences' => $occurrences,
            'topics_summary' => $this->summarizeTopics($occurrences),
            'stats' => $this->summarizeStats($occurrences),
        ];
    }

    /**
     * Replaces sentinels with their stored content.
     *
     * @return array{markdown:string, substituted:int, unresolved:array}
     */
    public function substitute(string $markdown): array
    {
        $store = $this->readStore();
        $substituted = 0;
        $unresolved = [];

        $result = preg_replace_callback(
            self::SENTINEL_PATTERN,
            function (array $m) use ($store, &$substituted, &$unresolved): string {
                $topicKey = (string)$m[1];
                $entryKey = (string)$m[2];
                if (!isset($store[$entryKey]['content'])) {
                    $unresolved[] = ['topic_key' => $topicKey, 'entry_key' => $entryKey];
                    return '';
                }
                $substituted++;
                return (string)$store[$entryKey]['content'];
            },
            $markdown
        );

        return [
            'markdown' => is_string($result) ? $result : $markdown,
            'substituted' => $substituted,
            'unresolved' => $unresolved,
        ];
    }

    public function writePrescan(array $prescan): bool
    {
        return $this->writeJson($this->prescanPath(), $prescan);
    }

    public function prescanPath(): string
    {
        return $this->baseDir() . 'prescan_' . $this->runId . '.json';
    }

    public function screeningPath(): string
    {
        return $this->baseDir() . 'screening_' . $this->runId . '.json';
    }

    public function settledMarkdownPath(): string
    {
        return $this->baseDir() . 'settled_' . $this->runId . '.md';
    }

    public function optimizedMarkdownPath(): string
    {
        return $this->baseDir() . 'optimized_' . $this->runId . '.md';
    }
    public function debugDiffPath(): string
    {
        return $this->baseDir() . 'composition_diff_' . $this->runId . '.diff';
    }

    public function writeSettledMarkdown(string $markdown): bool
    {
        $dir = $this->baseDir();
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return false;
        }
        return @file_put_contents($this->settledMarkdownPath(), $markdown) !== false;
    }

    public function readSettledMarkdown(): string
    {
        return is_file($this->settledMarkdownPath())
            ? (string)@file_get_contents($this->settledMarkdownPath())
            : '';
    }

    public function readStore(): array
    {
        $path = $this->storePath();
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function discardStore(): void
    {
        $path = $this->storePath();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Updates one stored entry before substitution.
     *
     * Returns false when the entry key is missing.
     */
    public function rewriteEntryContent(string $entryKey, string $content, array $meta = []): bool
    {
        $updated = false;

        $this->mutateStore(function (array $store) use ($entryKey, $content, $meta, &$updated): array {
            if (!isset($store[$entryKey]) || !is_array($store[$entryKey])) {
                return $store;
            }

            $store[$entryKey]['content'] = $content;
            $store[$entryKey]['content_char_length'] = strlen($content);
            $store[$entryKey]['rewritten_at'] = date('c');
            if (!empty($meta)) {
                $store[$entryKey]['rewrite_meta'] = $meta;
            }

            $updated = true;
            return $store;
        });

        return $updated;
    }

    private function storePath(): string
    {
        return $this->baseDir() . 'entries_' . $this->runId . '.json';
    }

    private function baseDir(): string
    {
        global $path_userfiles;

        $root = function_exists('hoaIsAuthorMode') && \hoaIsAuthorMode()
            ? \getGoverningDataRoot($this->assnId)
            : rtrim((string)$path_userfiles, '/') . '/' . $this->assnId;
        return $root
            . '/documents/' . $this->docFolder . '/.composition/';
    }

    private function reportsDir(): string
    {
        return dirname($this->baseDir()) . '/reports/';
    }

    /**
     * Deletes this document folder's composition files older than the given ages (in
     * days; 0 or less keeps them). Only files named like a run's own output are touched,
     * and the current run's files are always kept. Returns the number deleted.
     */
    public function pruneExpired(int $workingFilesDays, int $reportsDays): int
    {
        $deleted = 0;
        $sweeps = [
            [$this->baseDir(), '/^(entries|prescan|screening|settled|optimized|composition_diff|progress)_.+\.(json|md|diff)$/', $workingFilesDays],
            [$this->reportsDir(), '/^Report_Composition(_Rewrite_Effects)?-.+\.md$/', $reportsDays],
        ];
        foreach ($sweeps as [$dir, $pattern, $days]) {
            if ($days <= 0 || !is_dir($dir)) {
                continue;
            }
            $cutoff = time() - $days * 86400;
            foreach (scandir($dir) ?: [] as $name) {
                $path = $dir . $name;
                if (!preg_match($pattern, $name) || str_contains($name, $this->runId) || is_link($path) || !is_file($path)) {
                    continue;
                }
                if ((@filemtime($path) ?: PHP_INT_MAX) < $cutoff && @unlink($path)) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    /** Read-modify-write under an exclusive lock; entries arrive across separate requests. */
    private function mutateStore(callable $mutator): void
    {
        $path = $this->storePath();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return;
        }

        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            return;
        }

        if (flock($handle, LOCK_EX)) {
            $size = (int)@filesize($path);
            $raw = $size > 0 ? (string)fread($handle, $size) : '';
            $decoded = json_decode($raw, true);
            $store = is_array($decoded) ? $decoded : [];

            $store = $mutator($store);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string)json_encode($store, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            fflush($handle);
            flock($handle, LOCK_UN);
        }

        fclose($handle);
    }

    private function writeJson(string $path, array $payload): bool
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return false;
        }
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return @file_put_contents($path, (string)$encoded) !== false;
    }

    /** @return array<int, array{offset:int, depth:int, title:string}> */
    private function buildHeadingIndex(string $markdown): array
    {
        $headings = [];
        $offset = 0;
        $inFence = false;

        foreach (preg_split('/\r\n|\n|\r/', $markdown) ?: [] as $line) {
            $trimmed = ltrim($line);

            if (str_starts_with($trimmed, '```') || str_starts_with($trimmed, '~~~')) {
                $inFence = !$inFence;
            } elseif (!$inFence && preg_match('/^(#{1,6})\s+(.+?)\s*#*\s*$/', $trimmed, $m)) {
                $headings[] = [
                    'offset' => $offset,
                    'depth' => strlen($m[1]),
                    'title' => trim($m[2]),
                ];
            }

            $offset += strlen($line) + 1;
        }

        return $headings;
    }

    /** @return array<int, string> */
    private function headingPathAt(array $headings, int $offset): array
    {
        $stack = [];
        foreach ($headings as $heading) {
            if ($heading['offset'] > $offset) {
                break;
            }
            $stack = array_slice($stack, 0, $heading['depth'] - 1);
            $stack[$heading['depth'] - 1] = $heading['title'];
        }

        return array_values(array_filter($stack, static fn($v) => is_string($v) && $v !== ''));
    }

    private function summarizeTopics(array $occurrences): array
    {
        $byTopic = [];
        foreach ($occurrences as $occurrence) {
            $key = (string)$occurrence['topic_key'];
            if (!isset($byTopic[$key])) {
                $byTopic[$key] = ['topic_key' => $key, 'occurrences' => [], 'total_chars' => 0];
            }
            $byTopic[$key]['occurrences'][] = (int)$occurrence['occurrence_index'];
            $byTopic[$key]['total_chars'] += (int)$occurrence['content_char_length'];
        }

        ksort($byTopic, SORT_STRING);
        return array_values($byTopic);
    }

    private function summarizeStats(array $occurrences): array
    {
        $tierCounts = [];
        $topics = [];
        $contentHashCounts = [];
        $missing = 0;

        foreach ($occurrences as $occurrence) {
            $tier = (string)$occurrence['resolved_tier'];
            $tierCounts[$tier] = ($tierCounts[$tier] ?? 0) + 1;
            $topics[(string)$occurrence['topic_key']] = true;
            $contentKey = (string)($occurrence['content_hash'] ?? '');
            if ($contentKey !== '') {
                $contentHashCounts[$contentKey] = ($contentHashCounts[$contentKey] ?? 0) + 1;
            }
            if (empty($occurrence['found_in_store'])) {
                $missing++;
            }
        }

        // Occurrences whose text is byte-identical to another occurrence: these need
        // suppression or a cross-reference, not rewriting.
        $duplicatePlacements = 0;
        foreach ($contentHashCounts as $count) {
            if ($count > 1) {
                $duplicatePlacements += $count - 1;
            }
        }

        $distinct = count($topics);
        return [
            'occurrence_count' => count($occurrences),
            'distinct_topics' => $distinct,
            'repeated_topics' => max(0, count($occurrences) - $distinct),
            'duplicate_content_placements' => $duplicatePlacements,
            'tier_counts' => $tierCounts,
            'entries_missing_from_store' => $missing,
        ];
    }
}
