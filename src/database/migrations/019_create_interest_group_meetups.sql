-- Proposed group meetup slots store UTC wall-clock values in DATETIME columns.
CREATE TABLE interest_group_meetup_slots (
    slot_id INT NOT NULL AUTO_INCREMENT,
    group_id INT NOT NULL,
    starts_at_utc DATETIME NOT NULL,
    ends_at_utc DATETIME NOT NULL,
    created_by_student_id INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (slot_id),
    UNIQUE KEY uq_interest_group_meetup_slots_time (group_id, starts_at_utc, ends_at_utc),
    UNIQUE KEY uq_interest_group_meetup_slots_id_group (slot_id, group_id),
    KEY idx_interest_group_meetup_slots_creator (created_by_student_id),
    CONSTRAINT fk_interest_group_meetup_slots_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_meetup_slots_creator FOREIGN KEY (created_by_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL,
    CONSTRAINT chk_interest_group_meetup_slots_time CHECK (ends_at_utc > starts_at_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- The composite membership FK removes responses when a student leaves the group.
CREATE TABLE interest_group_meetup_availability (
    slot_id INT NOT NULL,
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('available','maybe','unavailable') NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (slot_id, student_id),
    KEY idx_interest_group_meetup_availability_slot_group (slot_id, group_id),
    KEY idx_interest_group_meetup_availability_member (group_id, student_id),
    CONSTRAINT fk_interest_group_meetup_availability_slot FOREIGN KEY (slot_id, group_id)
        REFERENCES interest_group_meetup_slots (slot_id, group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_meetup_availability_member FOREIGN KEY (group_id, student_id)
        REFERENCES interest_group_memberships (group_id, student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE interest_group_meetups (
    meetup_id INT NOT NULL AUTO_INCREMENT,
    group_id INT NOT NULL,
    selected_slot_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    location VARCHAR(200) NOT NULL,
    starts_at_utc DATETIME NOT NULL,
    ends_at_utc DATETIME NOT NULL,
    published_by_student_id INT DEFAULT NULL,
    published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (meetup_id),
    UNIQUE KEY uq_interest_group_meetups_slot (selected_slot_id),
    KEY idx_interest_group_meetups_group_start (group_id, starts_at_utc),
    KEY idx_interest_group_meetups_selected_group (selected_slot_id, group_id),
    KEY idx_interest_group_meetups_publisher (published_by_student_id),
    CONSTRAINT fk_interest_group_meetups_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_meetups_slot FOREIGN KEY (selected_slot_id, group_id)
        REFERENCES interest_group_meetup_slots (slot_id, group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_meetups_publisher FOREIGN KEY (published_by_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL,
    CONSTRAINT chk_interest_group_meetups_time CHECK (ends_at_utc > starts_at_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
