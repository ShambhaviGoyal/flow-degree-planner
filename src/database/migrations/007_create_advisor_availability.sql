CREATE TABLE advisor_schedules (
    advisor_id INT NOT NULL,
    version INT NOT NULL DEFAULT 0,
    PRIMARY KEY (advisor_id),
    FOREIGN KEY (advisor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE advisor_availability (
    advisor_id INT NOT NULL,
    available_date DATE NOT NULL,
    block_index TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (advisor_id, available_date, block_index),
    FOREIGN KEY (advisor_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE appointment_requests (
    request_id INT NOT NULL AUTO_INCREMENT,
    advisor_id INT NOT NULL,
    student_user_id INT NOT NULL,
    meeting_date DATE NOT NULL,
    start_block TINYINT UNSIGNED NOT NULL,
    end_block TINYINT UNSIGNED NOT NULL,
    meeting_mode ENUM('online','in-person') NOT NULL,
    building VARCHAR(150) DEFAULT NULL,
    room VARCHAR(100) DEFAULT NULL,
    notes VARCHAR(1000) NOT NULL DEFAULT '',
    status ENUM('pending','accepted','denied') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    KEY advisor_date_status (advisor_id, meeting_date, status),
    KEY student_date_status (student_user_id, meeting_date, status),
    FOREIGN KEY (advisor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (student_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
