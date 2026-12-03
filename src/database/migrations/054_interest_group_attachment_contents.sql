-- Retained bytes for new attachments; migration 051 metadata and legacy files are preserved.
CREATE TABLE interest_group_attachment_contents (
    attachment_id BIGINT UNSIGNED NOT NULL,
    content MEDIUMBLOB NOT NULL,
    PRIMARY KEY (attachment_id),
    CONSTRAINT fk_group_attachment_content FOREIGN KEY (attachment_id)
        REFERENCES interest_group_post_attachments (attachment_id) ON DELETE CASCADE
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
