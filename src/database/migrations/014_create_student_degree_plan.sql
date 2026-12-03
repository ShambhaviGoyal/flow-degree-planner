-- Card #124: student degree plan.
CREATE TABLE student_degree_plan (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    term VARCHAR(6) NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    status VARCHAR(11) NOT NULL DEFAULT 'planned',
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
