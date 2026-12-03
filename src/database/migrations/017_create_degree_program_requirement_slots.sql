-- Stores non-course degree requirements such as Pathways and electives.
-- These are not fabricated catalog courses.
-- OR alternatives must not be double-counted toward graduation.
-- Apply once, after degree_programs exists.

CREATE TABLE IF NOT EXISTS degree_program_requirement_slots (
    requirement_slot_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    program_id INT NOT NULL,
    year_number TINYINT UNSIGNED NOT NULL,
    semester ENUM('Fall', 'Spring') NOT NULL,
    slot_position TINYINT UNSIGNED NOT NULL,
    requirement_name VARCHAR(180) NOT NULL,
    credits_if_fixed TINYINT UNSIGNED NULL,
    notes VARCHAR(600) NOT NULL,

    UNIQUE KEY unique_program_requirement_slot (
        program_id, year_number, semester, slot_position
    ),

    CONSTRAINT fk_degree_requirement_slot_program
        FOREIGN KEY (program_id)
        REFERENCES degree_programs (program_id)
        ON DELETE CASCADE,

    CONSTRAINT chk_degree_requirement_slot_year
        CHECK (year_number BETWEEN 1 AND 4)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_0900_ai_ci;
