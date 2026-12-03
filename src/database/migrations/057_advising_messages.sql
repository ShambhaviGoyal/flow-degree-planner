-- Existing database only. Dedicated storage; the legacy demo messages table is untouched.
CREATE TABLE IF NOT EXISTS advising_messages (
    message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    sender_user_id INT NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    edited_at DATETIME(6) NULL,
    PRIMARY KEY (message_id),
    KEY idx_advising_messages_thread (student_id, advisor_user_id, message_id),
    CONSTRAINT fk_advising_message_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_message_advisor FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS advising_message_versions (
    message_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (message_id, version_number),
    CONSTRAINT fk_advising_version_message FOREIGN KEY (message_id) REFERENCES advising_messages(message_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS advising_message_requests (
    sender_user_id INT NOT NULL,
    request_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    operation VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    PRIMARY KEY (sender_user_id, request_key),
    CONSTRAINT fk_advising_request_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_request_message FOREIGN KEY (message_id) REFERENCES advising_messages(message_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
