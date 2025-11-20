-- ============================================================================
-- HOA Directors' Survival Kit - Analytics Tables Migration
-- ============================================================================
-- Created: November 2025
-- Purpose: Track document downloads and association metadata for analytics
--
-- Tables:
--   - associations: Store association metadata
--   - published: Track all document downloads/publications
--
-- Usage:
--   mysql -u root -p hoa_kit < 001_create_analytics_tables.sql
-- ============================================================================

-- Create associations table
-- Stores metadata about each HOA/Association for analytics
CREATE TABLE IF NOT EXISTS associations (
    assn_id VARCHAR(25) PRIMARY KEY,
    assn_name VARCHAR(255),
    assn_type VARCHAR(50),              -- e.g., 'Condo', 'HOA', 'Co-op'
    created_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    last_activity DATETIME,             -- Updated on each document download
    total_downloads INT DEFAULT 0,      -- Cached count for performance
    INDEX idx_created (created_date),
    INDEX idx_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create published table
-- Tracks every document download for comprehensive analytics
CREATE TABLE IF NOT EXISTS published (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id MEDIUMINT NOT NULL,         -- Who downloaded it
    pub_id INT,                          -- Links to publications table (template used)
    pub_title VARCHAR(255),              -- Document title from YAML
    pub_category VARCHAR(100),           -- Category for analytics
    assn_id VARCHAR(25),                 -- Association profile ID
    author_id MEDIUMINT,                 -- Template author uid
    origin ENUM('user', 'author') DEFAULT 'user',  -- Download context (user vs author shortcut)
    output_format VARCHAR(20),           -- pdf, docx, html, etc.
    download_date DATETIME DEFAULT CURRENT_TIMESTAMP,  -- When downloaded
    file_size INT,                       -- Optional: track file size in bytes
    ip_address VARCHAR(45),              -- Optional: IPv4 or IPv6 address
    
    -- Indexes for fast queries
    INDEX idx_user (user_id),
    INDEX idx_author (author_id),
    INDEX idx_assn (assn_id),
    INDEX idx_date (download_date),
    INDEX idx_pub (pub_id),
    INDEX idx_category (pub_category),
    INDEX idx_format (output_format),
    INDEX idx_origin (origin),
    
    -- Foreign key to associations (optional - won't fail if assn doesn't exist)
    FOREIGN KEY (assn_id) REFERENCES associations(assn_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add trigger to update associations table on document download
DELIMITER //

CREATE TRIGGER update_association_activity 
AFTER INSERT ON published
FOR EACH ROW
BEGIN
    -- Update or insert association record
    INSERT INTO associations (assn_id, last_activity, total_downloads)
    VALUES (NEW.assn_id, NEW.download_date, 1)
    ON DUPLICATE KEY UPDATE
        last_activity = NEW.download_date,
        total_downloads = total_downloads + 1;
END//

DELIMITER ;

-- Create view for dashboard statistics (optional - for performance)
CREATE OR REPLACE VIEW dashboard_stats AS
SELECT 
    (SELECT COUNT(*) FROM users) as total_users,
    (SELECT COUNT(*) FROM associations) as total_associations,
    (SELECT COUNT(*) FROM user_info WHERE enable_author_mode = 1) as total_authors,
    (SELECT COUNT(*) FROM publications) as total_templates,
    (SELECT COUNT(*) FROM published) as total_documents_published,
    (SELECT COUNT(*) FROM published WHERE download_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as docs_this_month,
    (SELECT COUNT(*) FROM published WHERE download_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as docs_this_week;

-- ============================================================================
-- Migration complete
-- ============================================================================
