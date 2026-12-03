-- Requires migration 007. Appointment and availability times are UTC.
CREATE TABLE advisor_availability (
 slot_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 advisor_user_id INT NOT NULL,
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 UNIQUE KEY advisor_slot (advisor_user_id, starts_at),
 CONSTRAINT fk_availability_advisor FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
ALTER TABLE appointments
 MODIFY status ENUM('Requested','Scheduled','Denied','Cancelled','Completed') NOT NULL DEFAULT 'Requested',
 ADD slot_id INT NULL,
 ADD meeting_mode ENUM('Online','In person') NOT NULL DEFAULT 'Online',
 ADD student_note TEXT NULL,
 ADD CONSTRAINT fk_appointment_slot FOREIGN KEY (slot_id) REFERENCES advisor_availability(slot_id) ON DELETE SET NULL;
