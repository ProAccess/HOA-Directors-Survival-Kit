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
 * reach production:
 *   1. Make the schema change locally, verify the app works.
 *   2. Write it as a new numbered .sql file in /migrations/ (one statement).
 *   3. Run `php migrate.php apply` locally - this both verifies the file is
 *      correct AND records it as applied in the local schema_migrations table
 *      (so this script won't try to re-apply a change you made by hand).
 *   4. Commit the migration file and deploy the code as usual (deploy.sh).
 *   5. Run the same command against the VPS database so its schema catches
 *      up:
 *        - Local MAMP:  /Applications/MAMP/bin/php/php8.4.17/bin/php migrate.php apply
 *        - VPS (Docker): docker compose -f docker-compose.prod.yml exec web php migrate.php apply
 *
 * Usage:
 *   php migrate.php status   Show applied/pending migrations. Makes no changes.
 *   php migrate.php apply    Apply all pending migrations (default if no arg given).
 *
 * Each migration file must contain exactly one SQL statement. MySQL/InnoDB
 * DDL (ALTER/CREATE/DROP TABLE) auto-commits and cannot be rolled back, so
 * this script does not pretend otherwise - if a migration fails partway,
 * fix the underlying issue and re-run; already-applied files are skipped.
 */

require_once __DIR__ . '/hoa_kit_db.php'; // Provides $conn (mysqli)

$migrationsDir = __DIR__ . '/migrations';
$command = $argv[1] ?? 'apply';

if (!in_array($command, ['status', 'apply'], true)) {
    fwrite(STDERR, "Usage: php migrate.php [status|apply]\n");
    exit(1);
}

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
