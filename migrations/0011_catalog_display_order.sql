ALTER TABLE publications ADD COLUMN pub_display_order INT UNSIGNED NULL DEFAULT NULL
    COMMENT 'Admin: custom position within catalog section; NULL uses default ordering' AFTER pub_pin_order;
