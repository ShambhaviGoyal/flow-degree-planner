-- Student-to-advisor request and active advising relationship support.
-- Depends on users, students, and advisor_profiles.

CREATE TABLE IF NOT EXISTS student_advisor_requests (
    request_id INT NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    status ENUM('Pending','Accepted','Declined') NOT NULL DEFAULT 'Pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (request_id),
    KEY idx_student_advisor_requests_student_status (student_id, status),
    KEY idx_student_advisor_requests_advisor_status (advisor_user_id, status),
    CONSTRAINT fk_student_advisor_request_student
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_advisor_request_advisor
        FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS student_advisor_relationships (
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id),
    KEY idx_student_advisor_relationships_advisor (advisor_user_id),
    CONSTRAINT fk_student_advisor_relationship_student
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_advisor_relationship_advisor
        FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
);
