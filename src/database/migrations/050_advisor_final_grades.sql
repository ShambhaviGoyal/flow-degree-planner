-- Grade entry uses the current relationship established by migration 049.
CREATE TABLE IF NOT EXISTS advisor_final_grades (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    credits DECIMAL(4,1) UNSIGNED NOT NULL,
    advisor_user_id INT NOT NULL,
    finalized_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id, course_id) REFERENCES student_degree_plan(student_id, course_id) ON DELETE RESTRICT,
    FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Upgrade databases that applied the earlier draft migration with integer credits.
ALTER TABLE advisor_final_grades MODIFY credits DECIMAL(4,1) UNSIGNED NOT NULL;
