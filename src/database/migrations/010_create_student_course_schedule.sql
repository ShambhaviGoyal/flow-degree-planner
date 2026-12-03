-- Student courses that have been placed on the student's schedule.
-- A scheduled course belongs to the authenticated student; the client never supplies
-- another student's ID when retrieving a flowsheet.

CREATE TABLE student_course_schedule (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    term_label VARCHAR(50) NOT NULL,
    academic_year SMALLINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id, course_id),
    KEY idx_student_course_schedule_course (course_id),
    CONSTRAINT fk_student_course_schedule_student
        FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_course_schedule_course
        FOREIGN KEY (course_id) REFERENCES courses (course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
