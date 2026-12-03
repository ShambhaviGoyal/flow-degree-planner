-- Tasks #129 / #130. Apply once AFTER 014_create_student_degree_plan.sql.
-- Review numbering against current dev migrations before deploying.
-- Existing plan rows are preserved and both new fields are optional.
ALTER TABLE student_degree_plan
    ADD COLUMN grade VARCHAR(2) NULL DEFAULT NULL AFTER status,
    ADD COLUMN comments TEXT NULL AFTER grade;
