-- V5: frozen curriculum per (student, program), independent requirement choices.
-- This is the FIRST-DEPLOY schema. Do not rerun over an older 023 variant.
-- Requires 014, 015 (grades), 020 (admission prefs), 021 (requisite rules),
-- degree_program_course_layout and degree_program_builder. Back up before applying.
CREATE TABLE IF NOT EXISTS student_flowsheet_snapshots (
 student_id INT NOT NULL,
 program_id INT NOT NULL,
 snapshot_json LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 plan_initialized_at TIMESTAMP NULL DEFAULT NULL,
 PRIMARY KEY (student_id, program_id),
 CONSTRAINT fk_v5_snapshot_student FOREIGN KEY (student_id)
   REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS student_requirement_choices (
 student_id INT NOT NULL,
 program_id INT NOT NULL,
 requirement_key VARCHAR(190) NOT NULL,
 course_id INT NOT NULL,
 PRIMARY KEY (student_id, program_id, requirement_key),
 CONSTRAINT fk_v5_choice_snapshot FOREIGN KEY (student_id, program_id)
   REFERENCES student_flowsheet_snapshots(student_id, program_id) ON DELETE CASCADE,
 CONSTRAINT fk_v5_choice_course FOREIGN KEY (course_id)
   REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
