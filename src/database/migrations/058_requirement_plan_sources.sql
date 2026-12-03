-- Tracks only newly created requirement-owned planned entries. Do not infer
-- ownership for legacy courses: existing personal history must be preserved.
CREATE TABLE IF NOT EXISTS student_requirement_plan_sources (
 student_id INT NOT NULL,
 course_id INT NOT NULL,
 program_id INT NOT NULL,
 requirement_key VARCHAR(190) NOT NULL,
 term VARCHAR(10) NOT NULL,
 year INT NOT NULL,
 PRIMARY KEY (student_id, course_id),
 CONSTRAINT fk_requirement_source_plan FOREIGN KEY (student_id, course_id)
   REFERENCES student_degree_plan(student_id, course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
