-- Additive partner-school storage. Existing UB users and profiles are unchanged.
CREATE TABLE IF NOT EXISTS partner_accounts (
    registration_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    role ENUM('student','advisor') NOT NULL,
    school_email VARCHAR(254) NOT NULL UNIQUE,
    backup_email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    profile_json JSON NOT NULL,
    code_hash VARCHAR(255) NULL,
    code_expires_at BIGINT UNSIGNED NOT NULL,
    code_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    backup_verified_at BIGINT UNSIGNED NULL,
    affiliation_approved_at BIGINT UNSIGNED NULL,
    CHECK (school_key IN ('buffalo-state', 'stony-brook', 'binghamton'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS partner_request_limits (
    bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    window_id BIGINT UNSIGNED NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (bucket, window_id),
    INDEX (window_id)
) ENGINE=InnoDB;
