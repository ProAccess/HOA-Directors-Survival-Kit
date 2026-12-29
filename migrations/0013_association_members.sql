CREATE TABLE association_members (
    assn_id VARCHAR(128) NOT NULL,
    uid INT NOT NULL,
    role VARCHAR(16) NOT NULL DEFAULT 'director',
    added_by INT NULL,
    added_at BIGINT NOT NULL,
    PRIMARY KEY (assn_id, uid),
    KEY member_uid (uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
