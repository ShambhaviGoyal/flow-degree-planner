-- Rescheduling: an advisor can ask a student to pick a new time, and a rescheduled request links to the meeting it replaced.
-- Needs migration 027. Run ONCE per database.
ALTER TABLE appointment_requests
    ADD COLUMN reschedule_requested TINYINT(1) NOT NULL DEFAULT 0 AFTER cancel_reason,
    ADD COLUMN rescheduled_from_request_id INT NULL DEFAULT NULL AFTER reschedule_requested;
