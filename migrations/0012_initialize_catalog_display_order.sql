UPDATE publications p
JOIN (
    SELECT pub_id, ROW_NUMBER() OVER (
        PARTITION BY pub_kind
        ORDER BY pub_pin_order IS NULL, pub_pin_order, pub_title, pub_id
    ) AS position
    FROM publications
) ordered ON ordered.pub_id = p.pub_id
SET p.pub_display_order = ordered.position;
