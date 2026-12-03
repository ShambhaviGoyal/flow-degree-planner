-- Phase 1: introduce draft/published state without changing existing student program IDs.
-- IMPORTANT: run on a backed-up MySQL 8 database only after review.
-- Legacy programs remain published; new programs default to draft.
ALTER TABLE degree_programs
  ADD COLUMN status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  ADD COLUMN published_at DATETIME NULL;

-- Existing programs were the live templates before this migration.
UPDATE degree_programs SET status='published', published_at=created_at;

-- MySQL UNIQUE indexes allow multiple NULL values (drafts).
ALTER TABLE degree_programs
  ADD COLUMN published_catalog_year SMALLINT UNSIGNED
    GENERATED ALWAYS AS (CASE WHEN status='published' THEN catalog_year ELSE NULL END) STORED;

-- Replace old all-program uniqueness with published-only uniqueness.
-- Preserve the same key name to minimize migration drift.
ALTER TABLE degree_programs DROP INDEX unique_degree_program;
ALTER TABLE degree_programs
  ADD UNIQUE KEY unique_published_degree_program
    (program_name, degree_type, published_catalog_year);

-- Admission cohorts are separate from a course's semester placement.
CREATE TABLE degree_program_admission_versions (
  program_id INT NOT NULL,
  admission_term ENUM('Fall','Spring') NOT NULL,
  definition_json MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(program_id, admission_term),
  CONSTRAINT fk_degree_admission_program FOREIGN KEY(program_id)
    REFERENCES degree_programs(program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Existing programs have one shared legacy builder; backfill both admissions.
INSERT INTO degree_program_admission_versions(program_id,admission_term,definition_json)
SELECT p.program_id, terms.admission_term,
       COALESCE(b.definition_json,'{"requirements":[],"placements":[]}')
FROM degree_programs p
CROSS JOIN (SELECT 'Fall' admission_term UNION ALL SELECT 'Spring') terms
LEFT JOIN degree_program_builder b ON b.program_id=p.program_id;
