-- Apply once after 024. Back up the database and stop old application writers first.
-- Existing JSON is retained for recovery; the backfill script converts it without
-- changing grades, choices, admission preferences or the initialization timestamp.
ALTER TABLE student_flowsheet_snapshots
  MODIFY snapshot_json LONGTEXT NULL,
  ADD admission_term VARCHAR(6) NULL,
  ADD normalized_at DATETIME NULL;

-- Frozen catalog facts deliberately do not reference the mutable live catalog:
-- deleting/editing a catalog course must not destroy an existing curriculum.
CREATE TABLE student_flowsheet_snapshot_courses (
  student_id INT NOT NULL,
  program_id INT NOT NULL,
  course_id INT NOT NULL,
  course_code VARCHAR(255) NULL,
  title TEXT NULL,
  credits DECIMAL(8,3) NULL,
  professor TEXT NULL,
  meeting_time TEXT NULL,
  location TEXT NULL,
  description MEDIUMTEXT NULL,
  prerequisites MEDIUMTEXT NULL,
  created_by INT NULL,
  catalog_created_at VARCHAR(40) NULL,
  catalog_updated_at VARCHAR(40) NULL,
  required_position INT NULL,
  year_number INT NULL,
  semester VARCHAR(6) NULL,
  required_fields INT NOT NULL DEFAULT 0,
  PRIMARY KEY(student_id,program_id,course_id),
  UNIQUE KEY snapshot_course_order(student_id,program_id,required_position),
  FOREIGN KEY(student_id,program_id) REFERENCES student_flowsheet_snapshots(student_id,program_id) ON DELETE CASCADE,
  CHECK(course_id > 0),
  CHECK(year_number IS NULL OR year_number BETWEEN 1 AND 4),
  CHECK(semester IS NULL OR semester IN ('Fall','Spring'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE student_flowsheet_snapshot_requirements (
  student_id INT NOT NULL,
  program_id INT NOT NULL,
  requirement_key VARCHAR(190) NOT NULL,
  position INT NOT NULL,
  name TEXT NULL,
  description MEDIUMTEXT NULL,
  credits DECIMAL(8,3) NULL,
  credit_minimum DECIMAL(8,3) NULL,
  credit_maximum DECIMAL(8,3) NULL,
  status VARCHAR(40) NULL,
  year_number INT NULL,
  semester VARCHAR(6) NULL,
  present_fields INT NOT NULL,
  PRIMARY KEY(student_id,program_id,requirement_key),
  UNIQUE KEY snapshot_requirement_order(student_id,program_id,position),
  FOREIGN KEY(student_id,program_id) REFERENCES student_flowsheet_snapshots(student_id,program_id) ON DELETE CASCADE,
  CHECK(year_number IS NULL OR year_number BETWEEN 1 AND 4),
  CHECK(semester IS NULL OR semester IN ('Fall','Spring'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE student_flowsheet_snapshot_options (
  student_id INT NOT NULL,
  program_id INT NOT NULL,
  requirement_key VARCHAR(190) NOT NULL,
  option_kind VARCHAR(10) NOT NULL,
  position INT NOT NULL,
  course_id INT NOT NULL,
  present_fields INT NOT NULL,
  PRIMARY KEY(student_id,program_id,requirement_key,option_kind,position),
  UNIQUE KEY snapshot_option_course(student_id,program_id,requirement_key,option_kind,course_id),
  FOREIGN KEY(student_id,program_id,requirement_key)
    REFERENCES student_flowsheet_snapshot_requirements(student_id,program_id,requirement_key) ON DELETE CASCADE,
  FOREIGN KEY(student_id,program_id,course_id)
    REFERENCES student_flowsheet_snapshot_courses(student_id,program_id,course_id) ON DELETE CASCADE,
  CHECK(option_kind IN ('eligible','included','excluded'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
