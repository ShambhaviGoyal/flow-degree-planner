-- Additive: no announcements or notifications are backfilled for existing meetups.
CREATE TABLE interest_group_meetup_announcements (
    source_slot_id INT NOT NULL,
    group_id INT NOT NULL,
    meetup_id INT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    publication_title VARCHAR(150) NOT NULL,
    publication_location VARCHAR(200) NOT NULL,
    state ENUM('published','cancelled') NOT NULL DEFAULT 'published',
    PRIMARY KEY (source_slot_id),
    UNIQUE KEY uq_meetup_announcement_meetup (meetup_id),
    UNIQUE KEY uq_meetup_announcement_post (post_id),
    KEY idx_meetup_announcement_group (group_id),
    CONSTRAINT fk_meetup_announcement_slot FOREIGN KEY (source_slot_id, group_id)
        REFERENCES interest_group_meetup_slots (slot_id, group_id) ON DELETE CASCADE,
    CONSTRAINT fk_meetup_announcement_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_meetup_announcement_meetup FOREIGN KEY (meetup_id)
        REFERENCES interest_group_meetups (meetup_id) ON DELETE SET NULL,
    CONSTRAINT fk_meetup_announcement_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts (post_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
