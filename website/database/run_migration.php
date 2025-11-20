<?php

/**
 * Database Migration Runner
 * Run analytics tables migration
 */

$conn = new mysqli('localhost', 'root', 'root', 'hoa_kit');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "Running migration: 001_create_analytics_tables.sql\n";

$sql = file_get_contents(__DIR__ . '/migrations/001_create_analytics_tables.sql');

// Split by delimiter to handle triggers
$statements = preg_split('/;\s*$/m', $sql, -1, PREG_SPLIT_NO_EMPTY);

foreach ($statements as $statement) {
    $statement = trim($statement);
    if (empty($statement) || strpos($statement, '--') === 0) continue;

    // Handle DELIMITER changes for triggers
    if (stripos($statement, 'DELIMITER') !== false) continue;

    // Remove // at end of trigger statements
    $statement = rtrim($statement, '/');

    if (!$conn->query($statement)) {
        echo "Error: " . $conn->error . "\n";
        echo "Statement: " . substr($statement, 0, 100) . "...\n";
    }
}

echo "Migration completed successfully!\n";
echo "\nVerifying tables:\n";

// Verify tables created
$tables = ['associations', 'published'];
foreach ($tables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    if ($result->num_rows > 0) {
        echo "✓ Table '$table' created\n";

        // Show row count
        $count = $conn->query("SELECT COUNT(*) as cnt FROM $table")->fetch_assoc();
        echo "  Rows: {$count['cnt']}\n";
    } else {
        echo "✗ Table '$table' NOT found\n";
    }
}

$conn->close();
