<?php

namespace HOAKit;

/**
 * Centralized data-access wrapper around the shared mysqli connection
 * (hoa_kit_db.php's $conn). Every method uses a prepared statement with
 * auto-inferred bind types - no page should build a SQL string by
 * concatenating/escaping request data by hand.
 */
class Db
{
    private static ?\mysqli $conn = null;

    public static function connection(): \mysqli
    {
        if (self::$conn instanceof \mysqli) {
            return self::$conn;
        }
        if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof \mysqli) {
            self::$conn = $GLOBALS['conn'];
            return self::$conn;
        }
        require __DIR__ . '/../../hoa_kit_db.php'; // Defines $conn
        self::$conn = $conn;
        return self::$conn;
    }

    /**
     * @param array<int,mixed> $params
     * @return list<array<string,mixed>>
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::prepareAndExecute($sql, $params);
        $result = $stmt->get_result();
        $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        return self::fetchAll($sql, $params)[0] ?? null;
    }

    /** Run an INSERT/UPDATE/DELETE. Returns the affected row count. */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::prepareAndExecute($sql, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    /** Run an INSERT and return the new auto-increment id. */
    public static function insertGetId(string $sql, array $params = []): int
    {
        $stmt = self::prepareAndExecute($sql, $params);
        $stmt->close();
        return (int)self::connection()->insert_id;
    }

    /**
     * Run $fn inside a transaction. Commits on normal return, rolls back and
     * re-throws on any exception.
     */
    public static function transaction(callable $fn): mixed
    {
        $conn = self::connection();
        $conn->begin_transaction();
        try {
            $result = $fn();
            $conn->commit();
            return $result;
        } catch (\Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    private static function prepareAndExecute(string $sql, array $params): \mysqli_stmt
    {
        $conn = self::connection();
        $stmt = $conn->prepare($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Prepare failed: ' . $conn->error . ' | SQL: ' . $sql);
        }
        if (!empty($params)) {
            $stmt->bind_param(self::bindTypes($params), ...$params);
        }
        $stmt->execute();
        return $stmt;
    }

    /** @param array<int,mixed> $params */
    private static function bindTypes(array $params): string
    {
        $types = '';
        foreach ($params as $param) {
            if (is_int($param) || is_bool($param)) {
                $types .= 'i'; // mysqli has no bool bind type - store as 0/1 int
            } elseif (is_float($param)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }
        return $types;
    }
}
