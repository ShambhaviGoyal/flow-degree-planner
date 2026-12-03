-- Appointment DATETIME values represent UTC. Future creation endpoints must
-- validate that ends_at is later than starts_at before inserting a row.
CREATE TABLE appointments (
    appointment_id INT NOT NULL AUTO_INCREMENT,
    advisor_user_id INT NOT NULL,
    student_id INT NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('Scheduled','Cancelled','Completed') NOT NULL DEFAULT 'Scheduled',
    location VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (appointment_id),
    KEY idx_appointments_advisor_status_start (advisor_user_id, status, starts_at),
    KEY idx_appointments_student_start (student_id, starts_at),
    CONSTRAINT fk_appointments_advisor FOREIGN KEY (advisor_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_appointments_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
