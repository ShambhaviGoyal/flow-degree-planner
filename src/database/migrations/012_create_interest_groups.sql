-- Student-created groups are independent of student_interests rows, which may be replaced.
CREATE TABLE interest_groups (
    group_id INT NOT NULL AUTO_INCREMENT,
    group_name VARCHAR(150) NOT NULL,
    interest_name VARCHAR(100) NOT NULL,
    created_by_student_id INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    normalized_group_name VARCHAR(150) GENERATED ALWAYS AS (LOWER(TRIM(group_name))) STORED,
    normalized_interest_name VARCHAR(100) GENERATED ALWAYS AS (LOWER(TRIM(interest_name))) STORED,
    PRIMARY KEY (group_id),
    UNIQUE KEY uq_interest_groups_normalized_names (normalized_interest_name, normalized_group_name),
    KEY idx_interest_groups_creator (created_by_student_id),
    CONSTRAINT fk_interest_groups_creator FOREIGN KEY (created_by_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE interest_group_memberships (
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, student_id),
    KEY idx_interest_group_memberships_student (student_id),
    CONSTRAINT fk_interest_group_memberships_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_memberships_student FOREIGN KEY (student_id)
        REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
