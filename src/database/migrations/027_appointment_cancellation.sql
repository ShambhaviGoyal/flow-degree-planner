-- Let a student or advisor cancel a pending or accepted meeting. Run ONCE per database.
ALTER TABLE appointment_requests
    MODIFY COLUMN status ENUM('pending','accepted','denied','cancelled') NOT NULL DEFAULT 'pending',
    ADD COLUMN cancelled_by ENUM('student','advisor') NULL DEFAULT NULL AFTER status,
    ADD COLUMN cancelled_at TIMESTAMP NULL DEFAULT NULL AFTER cancelled_by,
    ADD COLUMN cancel_reason VARCHAR(500) NULL DEFAULT NULL AFTER cancelled_at;
