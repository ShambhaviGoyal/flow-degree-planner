-- Run after migrations 003 and 004. Creates degree programs without changing student programs.
CREATE TABLE degree_programs (
    program_id INT NOT NULL AUTO_INCREMENT,
    program_name VARCHAR(150) NOT NULL,
    degree_type VARCHAR(50) NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (program_id),
    UNIQUE KEY unique_degree_program (program_name, degree_type, catalog_year),
    CONSTRAINT fk_degree_program_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE degree_program_courses (
    program_id INT NOT NULL,
    course_id INT NOT NULL,
    PRIMARY KEY (program_id, course_id),
    CONSTRAINT fk_degree_program_course_program FOREIGN KEY (program_id) REFERENCES degree_programs (program_id) ON DELETE CASCADE,
    CONSTRAINT fk_degree_program_course_course FOREIGN KEY (course_id) REFERENCES courses (course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
