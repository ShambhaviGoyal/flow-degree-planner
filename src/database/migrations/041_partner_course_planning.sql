CREATE TABLE IF NOT EXISTS partner_course_entries (
    account_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    course_code VARCHAR(24) NOT NULL,
    favorite TINYINT NOT NULL DEFAULT 0,
    plan JSON NULL,
    PRIMARY KEY (account_id, school_key, catalog_year, course_code),
    FOREIGN KEY (account_id) REFERENCES partner_accounts (registration_id),
    FOREIGN KEY (school_key, catalog_year, course_code)
        REFERENCES partner_courses (school_key, catalog_year, course_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS partner_course_details (
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    course_code VARCHAR(24) NOT NULL,
    details JSON NOT NULL,
    PRIMARY KEY (school_key, catalog_year, course_code),
    FOREIGN KEY (school_key, catalog_year, course_code)
        REFERENCES partner_courses (school_key, catalog_year, course_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
