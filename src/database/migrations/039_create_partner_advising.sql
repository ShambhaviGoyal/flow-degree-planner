-- Partner advising does not reuse UB users or appointments.
CREATE TABLE IF NOT EXISTS partner_advising_slots (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    advisor_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    student_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NULL,
    starts_at DATETIME NOT NULL,
    status ENUM('open','pending','confirmed','denied','cancelled') NOT NULL DEFAULT 'open',
    note VARCHAR(1000) NOT NULL DEFAULT '',
    UNIQUE KEY advisor_time (school_key, advisor_id, starts_at),
    KEY school_slots (school_key, status, starts_at),
    KEY student_time (school_key, student_id, starts_at),
    FOREIGN KEY (advisor_id) REFERENCES partner_accounts (registration_id),
    FOREIGN KEY (student_id) REFERENCES partner_accounts (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
