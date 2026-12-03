-- Keep 055 intact. Preserve current published details, including on cancellation.
ALTER TABLE interest_group_meetup_announcements
    ADD COLUMN event_title VARCHAR(150) NULL,
    ADD COLUMN event_location VARCHAR(200) NULL,
    ADD COLUMN starts_at_utc DATETIME NULL,
    ADD COLUMN ends_at_utc DATETIME NULL;
UPDATE interest_group_meetup_announcements a
    JOIN interest_group_meetups m ON m.meetup_id=a.meetup_id AND m.group_id=a.group_id
    SET a.event_title=m.title, a.event_location=m.location,
        a.starts_at_utc=m.starts_at_utc, a.ends_at_utc=m.ends_at_utc;
ALTER TABLE interest_group_meetups
    ADD UNIQUE KEY uq_meetup_attendance_group (meetup_id, group_id);
CREATE TABLE interest_group_meetup_rsvps (
    meetup_id INT NOT NULL,
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (meetup_id, student_id),
    KEY idx_meetup_rsvp_group_member (group_id, student_id),
    CONSTRAINT fk_meetup_rsvp_meetup FOREIGN KEY (meetup_id, group_id)
        REFERENCES interest_group_meetups (meetup_id, group_id) ON DELETE CASCADE,
    CONSTRAINT fk_meetup_rsvp_member FOREIGN KEY (group_id, student_id)
        REFERENCES interest_group_memberships (group_id, student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
