-- Apply once after migration 045. No existing group or membership rows change.
CREATE TABLE interest_group_membership_requests (
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, student_id),
    KEY idx_group_requests_student (student_id),
    CONSTRAINT fk_group_requests_group FOREIGN KEY (group_id) REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_group_requests_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
