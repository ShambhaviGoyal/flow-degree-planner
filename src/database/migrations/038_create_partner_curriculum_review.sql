-- Review data is intentionally separate from courses used by the degree audit.
CREATE TABLE IF NOT EXISTS partner_curriculum_review (
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    course_code VARCHAR(24) NOT NULL,
    title VARCHAR(255) NULL,
    credits DECIMAL(5,2) NULL,
    suggested_year TINYINT UNSIGNED NULL,
    suggested_semester ENUM('Fall','Spring') NULL,
    source_url VARCHAR(1000) NOT NULL,
    note VARCHAR(1000) NOT NULL DEFAULT '',
    verification_status ENUM('unverified','reviewed') NOT NULL DEFAULT 'unverified',
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (school_key, catalog_year, course_code),
    CHECK (school_key IN ('buffalo-state', 'stony-brook', 'binghamton')),
    CHECK (credits IS NULL OR credits >= 0),
    CHECK ((suggested_year IS NULL AND suggested_semester IS NULL) OR
        (suggested_year IS NOT NULL AND suggested_year BETWEEN 1 AND 4 AND suggested_semester IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
