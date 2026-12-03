-- Accounting BS 2026 / Course Catalog support.
-- Apply after deploying the nullable-offerings frontend/backend.
-- Existing course rows and offering information are preserved.
-- Apply once; MySQL DDL commits implicitly.

ALTER TABLE courses
    MODIFY COLUMN professor VARCHAR(100) NULL DEFAULT NULL,
    MODIFY COLUMN meeting_time VARCHAR(50) NULL DEFAULT NULL,
    MODIFY COLUMN location VARCHAR(100) NULL DEFAULT NULL;
