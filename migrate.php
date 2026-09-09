<?php

/**
 * Lightweight database migration runner.
 *
 * Applies pending *.sql files from /migrations/ (one statement per file, in
 * filename order - use zero-padded numeric prefixes like 0001_, 0002_...) and
 * records each applied filename in a `schema_migrations` table, so re-running
 * is always safe: already-applied migrations are skipped.
 *
 * This is the ONE required step, on BOTH environments, whenever a change on
 * the local MAMP dev database (a new column, table, index, etc.) needs to
 * reach production. Recommended flow - compare the two live databases
 * directly instead of relying on a point-in-time snapshot you have to
 * remember to take before every change:
 *   1. On the VPS: dump its current schema to a file.
 *        docker compose -f docker-compose.prod.yml exec web php migrate.php dump-schema /tmp/vps_schema.json
 *   2. Copy that file to your local machine.
 *        scp root@<host>:/tmp/vps_schema.json /tmp/vps_schema.json
 *   3. On local: diff your live (already-changed) local schema against it.
 *        php migrate.php diff /tmp/vps_schema.json
 *      This prints ready-to-paste SQL for whatever your local database has
 *      that the VPS doesn't yet - i.e. exactly what the VPS needs to catch
 *      up. Nothing is written or executed by this command.
 *   4. For each suggested statement: `php migrate.php make <description>`
 *      creates the next correctly-numbered file - paste the statement in
 *      (one statement per file).
 *   5. Run `php migrate.php apply` locally - this both verifies the file's
 *      SQL is correct AND records it as applied in the local
 *      schema_migrations table (so this script won't try to re-apply a
 *      change you made by hand).
 *   6. Commit the migration file(s), deploy the code as usual (deploy.sh),
 *      then run the same command against the VPS so its schema catches up:
 *        docker compose -f docker-compose.prod.yml exec web php migrate.php apply
 *
 * Usage:
 *   php migrate.php status              Show applied/pending migrations. No changes made.
 *   php migrate.php apply               Apply all pending migrations (default if no arg given).
 *   php migrate.php dump-schema [file]  Write the current live schema as JSON to [file],
 *                                       or stdout if omitted. Run on either environment.
 *   php migrate.php diff <file>         Compare THIS environment's live schema against a
 *                                       schema dump from dump-schema; print suggested SQL.
 *                                       No changes made, nothing written.
 *   php migrate.php make <name>         Create migrations/000N_<name>.sql with the next
 *                                       correct number - you fill in the SQL (or paste in
 *                                       a statement suggested by `diff`).
 *
 * Each migration file must contain exactly one SQL statement. MySQL/InnoDB
 * DDL (ALTER/CREATE/DROP TABLE) auto-commits and cannot be rolled back, so
 * this script does not pretend otherwise - if a migration fails partway,
 * fix the underlying issue and re-run; already-applied files are skipped.
 */

$migrationsDir = __DIR__ . '/migrations';
$command = $argv[1] ?? 'apply';

if (!in_array($command, ['status', 'apply', 'dump-schema', 'diff', 'make'], true)) {
    fwrite(STDERR, "Usage: php migrate.php [status|apply|dump-schema [file]|diff <file>|make <name>]\n");
    exit(1);
}

if ($command === 'make') {
    $description = trim((string)($argv[2] ?? ''));
    if ($description === '') {
        fwrite(STDERR, "Usage: php migrate.php make <short_description>\n");
        exit(1);
    }
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $description));
    $slug = trim($slug, '_');

    $existing = glob($migrationsDir . '/*.sql') ?: [];
    $maxNumber = 0;
    foreach ($existing as $file) {
        if (preg_match('/^(\d+)_/', basename($file), $m)) {
            $maxNumber = max($maxNumber, (int)$m[1]);
        }
    }
    $nextNumber = str_pad((string)($maxNumber + 1), 4, '0', STR_PAD_LEFT);
    $newFile = "{$migrationsDir}/{$nextNumber}_{$slug}.sql";

    if (file_exists($newFile)) {
        fwrite(STDERR, "$newFile already exists.\n");
        exit(1);
    }
    file_put_contents($newFile, "-- One SQL statement only. See Server_Deployment_Technical_Reference.md \"Ongoing Schema Changes\".\n");
    echo "Created " . basename($newFile) . " - edit it, then run: php migrate.php apply\n";
    exit(0);
}

require_once __DIR__ . '/hoa_kit_db.php'; // Provides $conn (mysqli)

function dumpLiveSchema(mysqli $conn): array
{
    $conn->query('SET SESSION information_schema_stats_expiry = 0');
    $columns = $conn->query(
        "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
         ORDER BY TABLE_NAME, ORDINAL_POSITION"
    );
    $schema = [];
    while ($row = $columns->fetch_assoc()) {
        $schema[$row['TABLE_NAME']][$row['COLUMN_NAME']] = [
            'type' => $row['COLUMN_TYPE'],
            'nullable' => $row['IS_NULLABLE'],
            'default' => $row['COLUMN_DEFAULT'],
            'extra' => $row['EXTRA'],
        ];
    }
    return $schema;
}

if ($command === 'dump-schema') {
    $outFile = $argv[2] ?? null;
    $json = json_encode(dumpLiveSchema($conn), JSON_PRETTY_PRINT);
    if ($outFile) {
        file_put_contents($outFile, $json);
        fwrite(STDERR, "Schema dumped to {$outFile}\n");
    } else {
        echo $json . "\n";
    }
    exit(0);
}

if ($command === 'diff') {
    $compareFile = $argv[2] ?? null;
    if (!$compareFile || !file_exists($compareFile)) {
        fwrite(STDERR, "Usage: php migrate.php diff <schema-dump-file>\n" .
            "Get that file by running `php migrate.php dump-schema <file>` on the OTHER environment first.\n");
        exit(1);
    }
    $before = json_decode((string)file_get_contents($compareFile), true) ?: [];
    $after = dumpLiveSchema($conn);

    $suggestions = [];
    $warnings = [];

    // New tables: the CREATE TABLE statement itself IS the exact migration needed.
    foreach (array_diff(array_keys($after), array_keys($before)) as $newTable) {
        $createRow = $conn->query('SHOW CREATE TABLE `' . $newTable . '`')->fetch_assoc();
        $suggestions[] = "-- New table: {$newTable}\n" . $createRow['Create Table'] . ';';
    }
    foreach (array_diff(array_keys($before), array_keys($after)) as $droppedTable) {
        $warnings[] = "Table `{$droppedTable}` exists in the comparison file but not here - if intentional, write a DROP TABLE migration by hand (not auto-suggested).";
    }

    foreach ($after as $table => $afterColumns) {
        if (!isset($before[$table])) {
            continue; // Already handled as a new table above.
        }
        $beforeColumns = $before[$table];

        foreach (array_diff(array_keys($afterColumns), array_keys($beforeColumns)) as $addedCol) {
            $def = columnDefinitionSql($afterColumns[$addedCol]);
            $suggestions[] = "-- New column: {$table}.{$addedCol}\nALTER TABLE {$table} ADD COLUMN {$addedCol} {$def};";
        }
        foreach (array_diff(array_keys($beforeColumns), array_keys($afterColumns)) as $droppedCol) {
            $warnings[] = "Column `{$table}`.`{$droppedCol}` exists in the comparison file but not here - if intentional, write a DROP COLUMN migration by hand (not auto-suggested).";
        }
        foreach ($afterColumns as $col => $afterDef) {
            if (isset($beforeColumns[$col]) && $beforeColumns[$col] !== $afterDef) {
                $def = columnDefinitionSql($afterDef);
                $suggestions[] = "-- Changed column (review carefully): {$table}.{$col}\nALTER TABLE {$table} MODIFY COLUMN {$col} {$def};";
            }
        }
    }

    if (empty($suggestions) && empty($warnings)) {
        echo "No schema differences detected.\n";
        exit(0);
    }
    foreach ($suggestions as $s) {
        echo $s . "\n\n";
    }
    foreach ($warnings as $w) {
        echo "WARNING: {$w}\n";
    }
    echo "\nNothing was written. For each statement above: php migrate.php make <description>, then paste it in.\n";
    exit(0);
}

function columnDefinitionSql(array $col): string
{
    $sql = $col['type'];
    $sql .= ($col['nullable'] === 'NO') ? ' NOT NULL' : ' NULL';
    if ($col['default'] !== null) {
        $sql .= " DEFAULT '{$col['default']}'";
    }
    if (!empty($col['extra'])) {
        $sql .= ' ' . strtoupper($col['extra']);
    }
    return $sql;
}

// Only 'status' and 'apply' reach this point - dump-schema/diff/make all exit() above.
$conn->query(
    "CREATE TABLE IF NOT EXISTS schema_migrations (
        filename VARCHAR(255) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

$applied = [];
$result = $conn->query('SELECT filename FROM schema_migrations');
while ($row = $result->fetch_assoc()) {
    $applied[$row['filename']] = true;
}

$files = glob($migrationsDir . '/*.sql') ?: [];
sort($files); // Filename order = execution order (zero-padded numeric prefixes)

$pending = [];
foreach ($files as $file) {
    if (!isset($applied[basename($file)])) {
        $pending[] = $file;
    }
}

echo count($applied) . " migration(s) already applied.\n";
echo count($pending) . " migration(s) pending";
echo empty($pending) ? ".\n" : ":\n";
foreach ($pending as $file) {
    echo '  - ' . basename($file) . "\n";
}

if ($command === 'status' || empty($pending)) {
    exit(0);
}

echo "\nApplying pending migrations...\n";
foreach ($pending as $file) {
    $name = basename($file);
    $sql = trim((string)file_get_contents($file));
    echo "-> $name ... ";
    try {
        $conn->query($sql);
        $stmt = $conn->prepare('INSERT INTO schema_migrations (filename) VALUES (?)');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->close();
        echo "OK\n";
    } catch (Throwable $e) {
        echo 'FAILED: ' . $e->getMessage() . "\n";
        fwrite(STDERR, "Migration failed, stopping. Fix the file or the DB state, then re-run.\n");
        exit(1);
    }
}

echo "\nAll pending migrations applied.\n";
