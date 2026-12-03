-- Apply once after migrations 012, 016 (posts), and 018. No membership FK:
-- departure retains interactions; student deletion retains comments but removes likes.
CREATE TABLE interest_group_post_comments (
    comment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    author_student_id INT DEFAULT NULL,
    request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (comment_id),
    UNIQUE KEY uq_interest_group_comment_request (post_id, author_student_id, request_key),
    KEY idx_interest_group_comments_created (post_id, created_at, comment_id),
    KEY idx_interest_group_comments_author (author_student_id),
    CONSTRAINT fk_interest_group_comments_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts (post_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_comments_author FOREIGN KEY (author_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE interest_group_post_likes (
    post_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id, student_id),
    KEY idx_interest_group_likes_student (student_id),
    CONSTRAINT fk_interest_group_likes_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts (post_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_likes_student FOREIGN KEY (student_id)
        REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
