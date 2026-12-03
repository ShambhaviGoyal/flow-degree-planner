-- Apply once after migration 030, before deploying comment interactions.
-- Existing comments become live top-level comments; post likes are unchanged.
ALTER TABLE interest_group_post_comments
    ADD COLUMN parent_comment_id BIGINT UNSIGNED DEFAULT NULL,
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN edited_at TIMESTAMP NULL DEFAULT NULL,
    ADD KEY idx_comment_parent (parent_comment_id),
    ADD CONSTRAINT fk_comment_parent FOREIGN KEY (parent_comment_id)
        REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE;
CREATE TABLE interest_group_comment_likes (
    comment_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    PRIMARY KEY (comment_id, student_id),
    KEY idx_comment_likes_student (student_id),
    CONSTRAINT fk_comment_likes_comment FOREIGN KEY (comment_id) REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_likes_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
