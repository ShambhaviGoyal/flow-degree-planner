CREATE TABLE IF NOT EXISTS partner_audit_progress (
    account_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    completed_json JSON NOT NULL,
    PRIMARY KEY (account_id, school_key, catalog_year),
    FOREIGN KEY (account_id) REFERENCES partner_accounts (registration_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
