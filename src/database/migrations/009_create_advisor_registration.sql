-- Advisor registration database support.
-- The users table must exist before this migration is run.

CREATE TABLE IF NOT EXISTS approved_advisors (
    advisor_id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    department VARCHAR(255),
    active BOOLEAN NOT NULL DEFAULT TRUE,
    registered BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS advisor_profiles (
    advisor_profile_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    department VARCHAR(255),
    office_number VARCHAR(100),
    availability TEXT,
    CONSTRAINT fk_advisor_profile_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS advisor_registration_otps (
    verification_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    department VARCHAR(255),
    office_number VARCHAR(100),
    availability TEXT,
    otp_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL
);

-- Example approved advisors for development/testing only.
INSERT INTO approved_advisors
    (first_name, last_name, email, department, active, registered)
VALUES
    ('Emily', 'Chen', 'emily.chen@buffalo.edu', 'School of Management', TRUE, FALSE),
    ('Daniel', 'Smith', 'daniel.smith@buffalo.edu', 'Finance', TRUE, FALSE),
    ('Angela', 'Fu', 'angela.fu@buffalo.edu', 'Accounting and Law', TRUE, FALSE),
    ('Michael', 'Brown', 'michael.brown@buffalo.edu', 'Management Science', TRUE, FALSE),
    ('Sophia', 'Lee', 'sophia.lee@buffalo.edu', 'School of Management', TRUE, FALSE)
ON DUPLICATE KEY UPDATE
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    department = VALUES(department);