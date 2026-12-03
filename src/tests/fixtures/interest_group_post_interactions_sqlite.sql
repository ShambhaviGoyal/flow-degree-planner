CREATE TABLE interest_group_post_comments (
 parent_comment_id INTEGER REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE,
 is_deleted INTEGER NOT NULL DEFAULT 0, edited_at TEXT,
    comment_id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL REFERENCES interest_group_posts(post_id) ON DELETE CASCADE,
    author_student_id INTEGER REFERENCES students(student_id) ON DELETE SET NULL,
    request_key TEXT NOT NULL COLLATE BINARY,
    body TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (post_id, author_student_id, request_key)
);
CREATE INDEX idx_interest_group_comments_created ON interest_group_post_comments(post_id, created_at, comment_id);
CREATE TABLE interest_group_post_likes (
    post_id INTEGER NOT NULL REFERENCES interest_group_posts(post_id) ON DELETE CASCADE,
    student_id INTEGER NOT NULL REFERENCES students(student_id) ON DELETE CASCADE,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id, student_id)
);

CREATE TABLE interest_group_comment_likes(comment_id INTEGER REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE, student_id INTEGER REFERENCES students(student_id) ON DELETE CASCADE, PRIMARY KEY(comment_id,student_id));
