<?php

/**
 * Create Analytics Tables - Direct Approach
 */

$conn = new mysqli('localhost', 'root', 'root', 'hoa_kit');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "Creating associations table...\n";

$sql_associations = "CREATE TABLE IF NOT EXISTS associations (
    assn_id VARCHAR(25) PRIMARY KEY,
    assn_name VARCHAR(255),
    assn_type VARCHAR(50),
    created_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_activity DATETIME,
    total_downloads INT DEFAULT 0,
    INDEX idx_created (created_date),
    INDEX idx_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($sql_associations)) {
    echo "✓ associations table created\n";
} else {
    echo "Error creating associations: " . $conn->error . "\n";
}

echo "\nCreating published table...\n";

$sql_published = "CREATE TABLE IF NOT EXISTS published (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id MEDIUMINT NOT NULL,
    pub_id INT,
    pub_title VARCHAR(255),
    pub_category VARCHAR(100),
    assn_id VARCHAR(25),
    author_id MEDIUMINT,
    origin ENUM('user', 'author') DEFAULT 'user',
    output_format VARCHAR(20),
    download_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    file_size INT,
    ip_address VARCHAR(45),
    INDEX idx_user (user_id),
    INDEX idx_author (author_id),
    INDEX idx_assn (assn_id),
    INDEX idx_date (download_date),
    INDEX idx_pub (pub_id),
    INDEX idx_category (pub_category),
    INDEX idx_format (output_format),
    INDEX idx_origin (origin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if ($conn->query($sql_published)) {
    echo "✓ published table created\n";
} else {
    echo "Error creating published: " . $conn->error . "\n";
}

echo "\nVerifying tables:\n";
$result = $conn->query("SHOW TABLES LIKE 'associations'");
echo "associations: " . ($result->num_rows > 0 ? "EXISTS" : "NOT FOUND") . "\n";

$result = $conn->query("SHOW TABLES LIKE 'published'");
echo "published: " . ($result->num_rows > 0 ? "EXISTS" : "NOT FOUND") . "\n";

$conn->close();
echo "\nDone!\n";
