-- Run after 006 and 011. Stores advisor-authored requirements and placements.
CREATE TABLE IF NOT EXISTS degree_program_builder (
    program_id INT NOT NULL PRIMARY KEY,
    definition_json MEDIUMTEXT NOT NULL,
    CONSTRAINT fk_degree_builder_program FOREIGN KEY (program_id)
        REFERENCES degree_programs (program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
