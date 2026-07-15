<?php

namespace HOAKit;

class AutoInferOccurrenceCache
{
    public static function normalizeContextKey(string $contextKey): string
    {
        $clean = strtolower(trim($contextKey));
        if ($clean === '') return 'general.standard';
        $clean = preg_replace('/[^a-z0-9._\-]/', '', $clean);
        if ($clean === '' || $clean === '.' || $clean === '-') {
            return 'general.standard';
        }
        return $clean;
    }

    public static function buildOccurrenceKey(
        string $documentId,
        int $lineNumber,
        string $topicKey,
        string $contextKey = 'general.standard',
        string $jurisdiction = '',
        string $defaultJurisdiction = 'global/default'
    ): string {
        $doc = strtolower(trim($documentId));
        $line = max(1, $lineNumber);
        $topic = strtolower(trim($topicKey));
        $context = self::normalizeContextKey($contextKey);
        $jKey = strtolower(trim($jurisdiction));
        if ($jKey === '') {
            $jKey = strtolower(trim($defaultJurisdiction));
            if ($jKey === '') {
                $jKey = 'global/default';
            }
        }
        $payload = $doc . '|' . $line . '|' . $topic . '|ctx:' . $context . '|j:' . $jKey;
        return 'occ_' . substr(hash('sha256', $payload), 0, 24);
    }

    public static function cacheDir(string $legalPackagesBase): string
    {
        $dir = rtrim($legalPackagesBase, '/') . '/cache/auto_infer_occurrence';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public static function cacheFile(string $legalPackagesBase, string $occurrenceKey): string
    {
        $safe = preg_replace('/[^a-z0-9_\-]/', '', strtolower(trim($occurrenceKey)));
        if ($safe === '') {
            $safe = 'occ_invalid';
        }
        return self::cacheDir($legalPackagesBase) . '/' . $safe . '.json';
    }

    public static function load(string $legalPackagesBase, string $occurrenceKey): array
    {
        $path = self::cacheFile($legalPackagesBase, $occurrenceKey);
        if (!is_file($path)) return [];
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') return [];
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function save(string $legalPackagesBase, string $occurrenceKey, array $record): void
    {
        $path = self::cacheFile($legalPackagesBase, $occurrenceKey);
        @file_put_contents($path, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public static function isUsable(array $cached, array $expected): bool
    {
        if (empty($cached) || empty($expected)) return false;
        foreach (['topic_key', 'jurisdiction', 'line_hash', 'template_path', 'context_key', 'version', 'source_hash'] as $key) {
            if (!isset($cached[$key]) || !isset($expected[$key])) return false;
            if ((string)$cached[$key] !== (string)$expected[$key]) return false;
        }
        return isset($cached['resolved_content']) && is_string($cached['resolved_content']);
    }
}
