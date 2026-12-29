ALTER TABLE users ADD COLUMN is_suspended TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Account suspended by admin (blocks login)' AFTER user_type;
