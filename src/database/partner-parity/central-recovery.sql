-- Run once in the EXISTING central partner-account database. No UB records change.
CREATE TABLE IF NOT EXISTS partner_password_recovery (
 recovery_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 registration_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 code_hash VARCHAR(255) NOT NULL,
 expires_at BIGINT UNSIGNED NOT NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 used_at BIGINT UNSIGNED NULL,
 KEY recovery_account (registration_id),
 FOREIGN KEY (registration_id) REFERENCES partner_accounts(registration_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
