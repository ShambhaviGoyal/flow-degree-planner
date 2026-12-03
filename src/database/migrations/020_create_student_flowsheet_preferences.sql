-- CSE442 Flow: one admission term/year per student. Does not change existing plans.
-- Run ONCE on the team's configured MySQL database before deploying V4.
CREATE TABLE IF NOT EXISTS student_flowsheet_preferences (
  student_id INT NOT NULL PRIMARY KEY,
  admission_term ENUM('Fall', 'Spring') NOT NULL,
  admission_year SMALLINT UNSIGNED NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_flowsheet_prefs_student
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
