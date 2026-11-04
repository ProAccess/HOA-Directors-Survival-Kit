ALTER TABLE publications
    ADD COLUMN pub_author_withdrawn TINYINT(1) NOT NULL DEFAULT 0
    COMMENT 'Author withdrawal; independent of administrator visibility';
