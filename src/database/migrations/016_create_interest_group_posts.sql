-- Posts remain after an author leaves a group or their student record is deleted.
CREATE TABLE interest_group_posts (
    post_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id INT NOT NULL,
    author_student_id INT DEFAULT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id),
    KEY idx_interest_group_posts_group_created (group_id, created_at, post_id),
    KEY idx_interest_group_posts_author (author_student_id),
    CONSTRAINT fk_interest_group_posts_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_posts_author FOREIGN KEY (author_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
