-- Partner-school curriculum only. No existing UB table is altered.
CREATE TABLE IF NOT EXISTS partner_courses (
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    course_code VARCHAR(24) NOT NULL,
    title VARCHAR(255) NOT NULL,
    credits DECIMAL(5,2) NOT NULL,
    source_url VARCHAR(1000) NOT NULL,
    PRIMARY KEY (school_key, catalog_year, course_code),
    CHECK (school_key IN ('buffalo-state', 'stony-brook', 'binghamton')),
    CHECK (credits >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS partner_degree_programs (
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    program_name VARCHAR(150) NOT NULL,
    degree_type VARCHAR(50) NOT NULL,
    source_url VARCHAR(1000) NOT NULL,
    definition_json JSON NOT NULL,
    PRIMARY KEY (school_key, catalog_year),
    CHECK (school_key IN ('buffalo-state', 'stony-brook', 'binghamton'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS partner_degree_course_layout (
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    course_code VARCHAR(24) NOT NULL,
    year_number TINYINT UNSIGNED NOT NULL,
    semester ENUM('Fall','Spring') NOT NULL,
    placement_source ENUM('official','suggested') NOT NULL,
    PRIMARY KEY (school_key, catalog_year, course_code),
    FOREIGN KEY (school_key, catalog_year)
        REFERENCES partner_degree_programs (school_key, catalog_year),
    FOREIGN KEY (school_key, catalog_year, course_code)
        REFERENCES partner_courses (school_key, catalog_year, course_code),
    CHECK (year_number BETWEEN 1 AND 4)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A separate row per student and catalog year keeps moves private.
CREATE TABLE IF NOT EXISTS partner_student_plans (
    account_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    placements_json JSON NOT NULL,
    revision INT UNSIGNED NOT NULL,
    PRIMARY KEY (account_id, school_key, catalog_year),
    FOREIGN KEY (school_key, catalog_year)
        REFERENCES partner_degree_programs (school_key, catalog_year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
