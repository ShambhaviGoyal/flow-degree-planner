-- REVIEW WITH TEAM/DB OWNER FIRST. DO NOT APPLY AS PART OF IMPORT.
-- Needed for courses defined by a curriculum but not yet assigned a real class offering.
-- Existing rows are preserved. UI/backend code must tolerate NULL offering fields.
-- Coordinate a numbered migration with teammates before applying.
ALTER TABLE courses
  MODIFY COLUMN professor VARCHAR(100) NULL DEFAULT NULL,
  MODIFY COLUMN meeting_time VARCHAR(50) NULL DEFAULT NULL,
  MODIFY COLUMN location VARCHAR(100) NULL DEFAULT NULL;
