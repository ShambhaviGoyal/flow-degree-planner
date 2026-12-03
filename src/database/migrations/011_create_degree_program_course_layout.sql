-- Applies AFTER 006_create_degree_programs.sql.
-- Before running, coordinate migration numbering with teammates.
-- Stores a recommended year/semester for each program/course combination.
-- It is intentionally separate from a student's personal planned schedule.
CREATE TABLE IF NOT EXISTS degree_program_course_layout (
    program_id INT NOT NULL,
    course_id INT NOT NULL,
    year_number TINYINT UNSIGNED NOT NULL,
    semester ENUM('Fall', 'Spring') NOT NULL,
    PRIMARY KEY (program_id, course_id),
    CONSTRAINT fk_flowsheet_layout_program_course
        FOREIGN KEY (program_id, course_id)
        REFERENCES degree_program_courses (program_id, course_id)
        ON DELETE CASCADE,
    CONSTRAINT chk_flowsheet_layout_year CHECK (year_number BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
