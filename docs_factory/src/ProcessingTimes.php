<?php

namespace HOAKit;

use HOAKit\AI\AiStateDir;

/**
 * How long document runs really take on this server, so a user can be told what to expect.
 *
 * Times are kept by kind of run, publication, format, options and state, because those decide the length far more than
 * anything else. The state matters because the final AI pass smooths passages where state topics meet, and states differ
 * from 7 topics to 35. HOAs in one state share their times, so a new HOA can have an estimate on its first run.
 *
 * A publication is known by the ID its template gave it, never by a folder or file name: users rename those, and one
 * folder can hold a short guide and a long one.
 *
 * Runs made while the server was busy are not kept: they would raise every later estimate. Time spent on the AI
 * customization of topics is measured and announced separately, and is not part of these figures.
 */
final class ProcessingTimes
{
    private const FILE = 'processing_times.json';
    private const KEEP_RUNS = 12;
    private const MIN_RUNS = 3;
    private const MAX_KEYS = 2000;
    private const MAX_SECONDS = 3600;
    private const MARGIN = 1.2;

    /** A key the browser may send, or null when any part is not one the app produces. */
    public static function key(string $kind, string $publication, string $format, string $options, string $state): ?string
    {
        if (!in_array($kind, ['create', 'publish'], true) || !preg_match('/^[a-z0-9][a-z0-9_-]{0,119}$/D', $publication)
            || !preg_match('/^[a-z0-9]{1,12}$/D', $format) || !preg_match('/^[a-z+]{0,40}$/D', $options)
            || !preg_match('/^([A-Z]{2})?$/D', $state)) {
            return null;
        }
        return "{$kind}|{$publication}|{$format}|{$options}|{$state}";
    }

    /** One part of the Report For Attorney's statute check, timed apart because some parts have far more law to read. */
    public static function statuteCheckKey(string $group, string $state): string
    {
        return "check|{$group}|statutes||" . strtoupper($state);
    }

    /** The ID a folder's manifest gives the publication with this Markdown file, or '' when it has none. */
    public static function publicationId(array $manifest, string $entryFile): string
    {
        foreach ((array)($manifest['publications'] ?? []) as $publication) {
            if (is_array($publication) && $entryFile !== '' && ($publication['entry_file'] ?? null) === $entryFile) {
                return (string)($publication['id'] ?? '');
            }
        }
        return '';
    }

    /** Seconds to tell the user, with a margin so the estimate seldom disappoints; null until a few runs have been timed. */
    public static function usualSeconds(string $key): ?int
    {
        $runs = self::read()[$key]['runs'] ?? [];
        if (count($runs) < self::MIN_RUNS) {
            return null;
        }
        sort($runs);
        return (int)ceil($runs[(int)ceil(0.75 * count($runs)) - 1] * self::MARGIN);
    }

    public static function record(string $key, float $seconds): void
    {
        if ($seconds < 1 || $seconds > self::MAX_SECONDS || self::serverIsBusy()) {
            return;
        }
        $path = AiStateDir::path(self::FILE);
        $lock = @fopen($path . '.lock', 'c');
        if ($lock === false) {
            return;
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                return;
            }
            $times = self::read();
            $runs = [...($times[$key]['runs'] ?? []), round($seconds, 1)];
            unset($times[$key]);
            $times[$key] = ['runs' => array_slice($runs, -self::KEEP_RUNS), 'at' => date('c')];
            $temporary = $path . '.' . bin2hex(random_bytes(6));
            if (@file_put_contents($temporary, json_encode(array_slice($times, -self::MAX_KEYS, null, true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false) {
                @rename($temporary, $path);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Whether more work is waiting than the processors can take, from any cause: other users, a backup, another site.
     * Only Linux reports the processor count without running a command, so other systems are never called busy.
     */
    public static function serverIsBusy(): bool
    {
        $processors = is_readable('/proc/cpuinfo') ? preg_match_all('/^processor\s*:/m', (string)@file_get_contents('/proc/cpuinfo')) : 0;
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        return is_array($load) && self::isBusy((float)$load[0], (int)$processors);
    }

    public static function isBusy(float $load, int $processors): bool
    {
        return $processors > 0 && $load >= $processors;
    }

    private static function read(): array
    {
        $path = AiStateDir::path(self::FILE);
        $times = is_file($path) ? json_decode((string)@file_get_contents($path), true) : null;
        return is_array($times) ? $times : [];
    }
}
