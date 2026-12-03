-- STONY BROOK ONLY. Select the existing team database in phpMyAdmin.
-- Adds five school tables and one supporting index. No row updates/deletes.
-- MySQL needs this composite referenced key for school RSVP foreign keys.
SET @flow_sbu_index_sql = IF(
 (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'flow_sbu_interest_group_meetups'
    AND INDEX_NAME = 'uq_meetup_attendance_group') = 0,
 'ALTER TABLE flow_sbu_interest_group_meetups ADD UNIQUE KEY uq_meetup_attendance_group (meetup_id, group_id)',
 'SELECT 1');
PREPARE flow_sbu_index_stmt FROM @flow_sbu_index_sql;
EXECUTE flow_sbu_index_stmt;
DEALLOCATE PREPARE flow_sbu_index_stmt;

-- Metadata only; retained bytes live in configured private persistent storage.
CREATE TABLE IF NOT EXISTS flow_sbu_interest_group_post_attachments (
    attachment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    storage_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(32) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    width INT UNSIGNED NULL,
    height INT UNSIGNED NULL,
    position TINYINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attachment_id),
    UNIQUE KEY uq_post_attachment_storage (storage_key),
    UNIQUE KEY uq_post_attachment_position (post_id, position),
    CONSTRAINT sbu_fk_post_attachment_post FOREIGN KEY (post_id)
        REFERENCES flow_sbu_interest_group_posts(post_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- No FK: cleanup must survive deletion of the parent post/group.
CREATE TABLE IF NOT EXISTS flow_sbu_interest_group_attachment_cleanup (
    storage_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(200) NULL,
    last_attempt_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (storage_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Retained bytes for new attachments; migration 051 metadata and legacy files are preserved.
CREATE TABLE IF NOT EXISTS flow_sbu_interest_group_attachment_contents (
    attachment_id BIGINT UNSIGNED NOT NULL,
    content MEDIUMBLOB NOT NULL,
    PRIMARY KEY (attachment_id),
    CONSTRAINT sbu_fk_group_attachment_content FOREIGN KEY (attachment_id)
        REFERENCES flow_sbu_interest_group_post_attachments (attachment_id) ON DELETE CASCADE
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Additive: no announcements or notifications are backfilled for existing meetups.
CREATE TABLE IF NOT EXISTS flow_sbu_interest_group_meetup_announcements (
    source_slot_id INT NOT NULL,
    group_id INT NOT NULL,
    meetup_id INT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    publication_title VARCHAR(150) NOT NULL,
    publication_location VARCHAR(200) NOT NULL,
    state ENUM('published','cancelled') NOT NULL DEFAULT 'published',
    event_title VARCHAR(150) NULL,
    event_location VARCHAR(200) NULL,
    starts_at_utc DATETIME NULL,
    ends_at_utc DATETIME NULL,
    PRIMARY KEY (source_slot_id),
    UNIQUE KEY uq_meetup_announcement_meetup (meetup_id),
    UNIQUE KEY uq_meetup_announcement_post (post_id),
    KEY idx_meetup_announcement_group (group_id),
    CONSTRAINT sbu_fk_meetup_announcement_slot FOREIGN KEY (source_slot_id, group_id)
        REFERENCES flow_sbu_interest_group_meetup_slots (slot_id, group_id) ON DELETE CASCADE,
    CONSTRAINT sbu_fk_meetup_announcement_group FOREIGN KEY (group_id)
        REFERENCES flow_sbu_interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT sbu_fk_meetup_announcement_meetup FOREIGN KEY (meetup_id)
        REFERENCES flow_sbu_interest_group_meetups (meetup_id) ON DELETE SET NULL,
    CONSTRAINT sbu_fk_meetup_announcement_post FOREIGN KEY (post_id)
        REFERENCES flow_sbu_interest_group_posts (post_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS flow_sbu_interest_group_meetup_rsvps (
    meetup_id INT NOT NULL,
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (meetup_id, student_id),
    KEY idx_meetup_rsvp_group_member (group_id, student_id),
    CONSTRAINT sbu_fk_meetup_rsvp_meetup FOREIGN KEY (meetup_id, group_id)
        REFERENCES flow_sbu_interest_group_meetups (meetup_id, group_id) ON DELETE CASCADE,
    CONSTRAINT sbu_fk_meetup_rsvp_member FOREIGN KEY (group_id, student_id)
        REFERENCES flow_sbu_interest_group_memberships (group_id, student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
