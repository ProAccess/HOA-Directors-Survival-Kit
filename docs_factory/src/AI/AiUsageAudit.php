<?php

namespace HOAKit\AI;

/**
 * An independent autocommit connection makes start records survive a caller's rollback/crash.
 * Write failures stop AI work explicitly; only fixed messages leave this class.
 */
final class AiUsageAudit
{
    private static ?\mysqli $connection = null;

    private static function connection(): \mysqli
    {
        if (self::$connection === null) {
            self::$connection = new \mysqli(
                getenv('DB_HOST') ?: 'localhost',
                getenv('DB_USER') ?: 'root',
                getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : 'root',
                getenv('DB_NAME') ?: 'hoa_kit'
            );
            self::$connection->set_charset('utf8mb4');
            self::$connection->query("SET time_zone = '+00:00'");
            self::$connection->autocommit(true);
        }
        return self::$connection;
    }

    private static function query(string $sql, array $params = []): \mysqli_stmt
    {
        try {
            $stmt = self::connection()->prepare($sql);
            if ($stmt === false) throw new \RuntimeException();
            if ($params) {
                $types = '';
                foreach ($params as $p) $types .= is_int($p) ? 'i' : (is_float($p) ? 'd' : 's');
                if (!$stmt->bind_param($types, ...$params)) throw new \RuntimeException();
            }
            if (!$stmt->execute()) throw new \RuntimeException();
            return $stmt;
        } catch (\Throwable $e) {
            error_log('AI usage audit unavailable: database operation failed.');
            throw new \RuntimeException('AI usage audit unavailable. AI requests are stopped; check the audit migrations and database.');
        }
    }

    public static function start(string $endpoint, string $model, string $feature): int
    {
        if (!in_array($endpoint, ['messages', 'models'], true)) throw new \InvalidArgumentException('Unsupported audit endpoint.');
        $feature = in_array($feature, ['provider_client', 'provider_probe', 'governing_documents', 'governing_advisory', 'legal_maintenance', 'source_discovery', 'source_reader'], true)
            ? $feature : 'provider_client';
        $uid = PHP_SAPI === 'cli' ? null : (int)($_SESSION['uid'] ?? 0);
        $stmt = self::query(
            'INSERT INTO ai_usage_audit (started_at, source, user_id, feature, endpoint, model) VALUES (UTC_TIMESTAMP(6), ?, ?, ?, ?, ?)',
            [PHP_SAPI === 'cli' ? 'cli' : 'web', $uid > 0 ? $uid : null, $feature, $endpoint, self::model($model)]
        );
        $id = (int)self::connection()->insert_id;
        $stmt->close();
        return $id;
    }

    public static function model(string $model): string
    {
        return preg_match('/^claude-[a-z0-9-]{1,90}$/D', $model) ? $model : 'unknown';
    }

    public static function finish(int $id, string $endpoint, string $model, int $status, string $requestId, ?array $json, bool $transportFailed): void
    {
        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
        $tokens = AiSpendLedger::measuredUsage($usage);
        $usageState = $endpoint === 'models' ? 'not_applicable' : ($tokens === null ? 'unknown' : 'measured');
        $usd = $endpoint === 'models' ? 0.0 : ($tokens === null ? null : AiSpendLedger::estimateResponseUsd($usage, $model));
        $outcome = $transportFailed ? 'transport_failure'
            : ($status < 200 || $status >= 300 ? 'http_error' : ($json === null ? 'invalid_response' : 'success'));
        $requestId = preg_match('/^req_[a-zA-Z0-9_-]{1,120}$/D', $requestId) ? $requestId : '';
        $stmt = self::query(
            'UPDATE ai_usage_audit SET finished_at = UTC_TIMESTAMP(6), outcome = ?, http_status = ?, request_id = ?, usage_state = ?, input_tokens = ?, output_tokens = ?, cache_write_tokens = ?, cache_read_tokens = ?, web_search_requests = ?, estimated_usd = ? WHERE id = ? AND outcome = ?',
            [$outcome, max(0, min(599, $status)), $requestId, $usageState, ...($tokens ?? [null, null, null, null, null]), $usd, $id, 'pending']
        );
        if ($stmt->affected_rows !== 1) {
            $stmt->close();
            error_log('AI usage audit unavailable: completion record not updated.');
            throw new \RuntimeException('AI usage audit could not finish a request record.');
        }
        $stmt->close();
    }

    public static function feature(): string
    {
        $features = [
            'GovdocModifiedService.php' => 'governing_documents',
            'GoverningDocumentAdvisoryService.php' => 'governing_advisory',
            'legal_maint.php' => 'legal_maintenance',
            'source_discovery.php' => 'source_discovery',
            'ai_excerpt.php' => 'source_reader',
        ];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 24) as $frame) {
            $file = basename($frame['file'] ?? '');
            if (isset($features[$file])) return $features[$file];
        }
        return 'provider_client';
    }

    public static function coverage(): string
    {
        $stmt = self::query('SELECT coverage_started_at FROM ai_usage_audit_coverage LIMIT 1');
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) throw new \RuntimeException('AI audit coverage metadata is missing.');
        return $row['coverage_started_at'];
    }

    public static function periods(?\DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        $today = $now->setTime(0, 0);
        return [
            'today' => $today->format('Y-m-d H:i:s'),
            '7days' => $today->modify('-6 days')->format('Y-m-d H:i:s'),
            'month' => $today->modify('first day of this month')->format('Y-m-d H:i:s'),
        ];
    }

    public static function summary(string $since): array
    {
        $stmt = self::query(
            "SELECT COUNT(*) AS calls, COALESCE(SUM(outcome = 'pending'), 0) AS pending,
             COALESCE(SUM(outcome NOT IN ('pending', 'success')), 0) AS failures,
             COALESCE(SUM(usage_state = 'unknown'), 0) AS unknown_usage,
             COALESCE(SUM(estimated_usd IS NULL), 0) AS unknown_cost,
             COALESCE(SUM(input_tokens + output_tokens + cache_write_tokens + cache_read_tokens), 0) AS measured_tokens,
             COALESCE(SUM(estimated_usd), 0) AS estimated_usd
             FROM ai_usage_audit WHERE started_at >= ? AND started_at <= UTC_TIMESTAMP(6)", [$since]
        );
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row;
    }

    public static function prune(?\DateTimeImmutable $now = null): int
    {
        $cutoff = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->modify('-1 year')->format('Y-m-d H:i:s.u');
        $stmt = self::query('DELETE FROM ai_usage_audit WHERE started_at < ?', [$cutoff]);
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    public static function csvCell(mixed $value): string
    {
        $value = (string)($value ?? '');
        return preg_match('/^[\s]*[=+@-]/u', $value) || preg_match('/^[\t\r\n]/', $value) ? "'" . $value : $value;
    }

    /** Keyset pages bound memory; only fixed database columns are exported. */
    public static function exportCsv($stream, string $since): void
    {
        $fields = ['id', 'started_at', 'finished_at', 'source', 'user_id', 'feature', 'endpoint', 'model', 'outcome', 'http_status', 'request_id', 'usage_state', 'input_tokens', 'output_tokens', 'cache_write_tokens', 'cache_read_tokens', 'web_search_requests', 'estimated_usd'];
        fputcsv($stream, $fields, ',', '"', '');
        $lastId = 0;
        $until = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        do {
            $stmt = self::query('SELECT ' . implode(', ', $fields) . ' FROM ai_usage_audit WHERE started_at >= ? AND started_at <= ? AND id > ? ORDER BY id LIMIT 500', [$since, $until, $lastId]);
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            foreach ($rows as $row) {
                fputcsv($stream, array_map([self::class, 'csvCell'], $row), ',', '"', '');
                $lastId = (int)$row['id'];
            }
        } while (count($rows) === 500);
    }
}
