-- Flow schema snapshot, structure only. No student data or password hashes.
-- For an EMPTY MySQL 8 database. Historical migrations are already reflected here.
SET NAMES utf8mb4;

CREATE TABLE `courses` (
  `course_id` int NOT NULL,
  `course_code` varchar(20) NOT NULL,
  `title` varchar(150) NOT NULL,
  `credits` tinyint UNSIGNED NOT NULL,
  `professor` varchar(100) NOT NULL,
  `meeting_time` varchar(50) NOT NULL,
  `location` varchar(100) NOT NULL,
  `description` text,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `messages` (
  `id` int NOT NULL,
  `message` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `password_reset_otps` (
  `otp_id` bigint UNSIGNED NOT NULL,
  `student_id` int NOT NULL,
  `otp_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `invalidated_at` datetime DEFAULT NULL,
  `failed_attempts` tinyint UNSIGNED NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `students` (
  `student_id` int NOT NULL,
  `user_id` int DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `preferred_name` varchar(100) DEFAULT NULL,
  `university_id` varchar(50) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `class_year` enum('Freshman','Sophomore','Junior','Senior','Graduate') DEFAULT 'Freshman',
  `expected_graduation_term` varchar(50) DEFAULT NULL,
  `profile_summary` text,
  `career_goals` text,
  `additional_comments` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `student_career_tags` (
  `tag_id` int NOT NULL,
  `student_id` int NOT NULL,
  `tag_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `student_course_favorites` (
  `student_id` int NOT NULL,
  `course_id` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `student_interests` (
  `interest_id` int NOT NULL,
  `student_id` int NOT NULL,
  `interest_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `student_notes` (
  `note_id` int NOT NULL,
  `student_id` int NOT NULL,
  `note_text` text NOT NULL,
  `visibility` enum('Student','Advisor','Both') DEFAULT 'Both',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `student_programs` (
  `program_id` int NOT NULL,
  `student_id` int NOT NULL,
  `program_type` enum('Major','Minor','Certificate') NOT NULL,
  `program_name` varchar(150) NOT NULL,
  `department` varchar(150) DEFAULT NULL,
  `catalog_year` varchar(20) DEFAULT NULL,
  `status` enum('Active','Considering','Completed','Dropped') DEFAULT 'Active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `users` (
  `id` int NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('student','advisor','admin') NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE `courses`
  ADD PRIMARY KEY (`course_id`),
  ADD UNIQUE KEY `course_code` (`course_code`),
  ADD KEY `created_by` (`created_by`);

ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `password_reset_otps`
  ADD PRIMARY KEY (`otp_id`),
  ADD KEY `idx_password_reset_otps_student_created` (`student_id`,`created_at`),
  ADD KEY `idx_password_reset_otps_expires` (`expires_at`);

ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `university_id` (`university_id`);

ALTER TABLE `student_career_tags`
  ADD PRIMARY KEY (`tag_id`);

ALTER TABLE `student_course_favorites`
  ADD PRIMARY KEY (`student_id`, `course_id`),
  ADD KEY `idx_student_course_favorites_course` (`course_id`);

ALTER TABLE `student_interests`
  ADD PRIMARY KEY (`interest_id`),
  ADD KEY `student_id` (`student_id`);

ALTER TABLE `student_notes`
  ADD PRIMARY KEY (`note_id`),
  ADD KEY `student_id` (`student_id`);

ALTER TABLE `student_programs`
  ADD PRIMARY KEY (`program_id`),
  ADD KEY `student_id` (`student_id`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

ALTER TABLE `courses`
  MODIFY `course_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `messages`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `password_reset_otps`
  MODIFY `otp_id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

ALTER TABLE `students`
  MODIFY `student_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_career_tags`
  MODIFY `tag_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_interests`
  MODIFY `interest_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_notes`
  MODIFY `note_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `student_programs`
  MODIFY `program_id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

ALTER TABLE `courses`
  ADD CONSTRAINT `fk_courses_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

ALTER TABLE `password_reset_otps`
  ADD CONSTRAINT `fk_password_reset_otps_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

ALTER TABLE `student_course_favorites`
  ADD CONSTRAINT `fk_student_course_favorites_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_student_course_favorites_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`course_id`) ON DELETE CASCADE;

ALTER TABLE `student_interests`
  ADD CONSTRAINT `student_interests_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

ALTER TABLE `student_notes`
  ADD CONSTRAINT `student_notes_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

ALTER TABLE `student_programs`
  ADD CONSTRAINT `student_programs_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE;

-- Run after migrations 003 and 004. Creates degree programs without changing student programs.
CREATE TABLE degree_programs (
    program_id INT NOT NULL AUTO_INCREMENT,
    program_name VARCHAR(150) NOT NULL,
    degree_type VARCHAR(50) NOT NULL,
    catalog_year SMALLINT UNSIGNED NOT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (program_id),
    UNIQUE KEY unique_degree_program (program_name, degree_type, catalog_year),
    CONSTRAINT fk_degree_program_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE degree_program_courses (
    program_id INT NOT NULL,
    course_id INT NOT NULL,
    PRIMARY KEY (program_id, course_id),
    CONSTRAINT fk_degree_program_course_program FOREIGN KEY (program_id) REFERENCES degree_programs (program_id) ON DELETE CASCADE,
    CONSTRAINT fk_degree_program_course_course FOREIGN KEY (course_id) REFERENCES courses (course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Appointment DATETIME values represent UTC. Future creation endpoints must
-- validate that ends_at is later than starts_at before inserting a row.
CREATE TABLE appointments (
    appointment_id INT NOT NULL AUTO_INCREMENT,
    advisor_user_id INT NOT NULL,
    student_id INT NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('Scheduled','Cancelled','Completed') NOT NULL DEFAULT 'Scheduled',
    location VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (appointment_id),
    KEY idx_appointments_advisor_status_start (advisor_user_id, status, starts_at),
    KEY idx_appointments_student_start (student_id, starts_at),
    CONSTRAINT fk_appointments_advisor FOREIGN KEY (advisor_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_appointments_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Advisor availability and appointment request support.
-- Requires migration 007. Appointment and availability times are UTC.
CREATE TABLE advisor_availability (
 slot_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 advisor_user_id INT NOT NULL,
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 UNIQUE KEY advisor_slot (advisor_user_id, starts_at),
 CONSTRAINT fk_availability_advisor FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
ALTER TABLE appointments
 MODIFY status ENUM('Requested','Scheduled','Denied','Cancelled','Completed') NOT NULL DEFAULT 'Requested',
 ADD slot_id INT NULL,
 ADD meeting_mode ENUM('Online','In person') NOT NULL DEFAULT 'Online',
 ADD student_note TEXT NULL,
 ADD CONSTRAINT fk_appointment_slot FOREIGN KEY (slot_id) REFERENCES advisor_availability(slot_id) ON DELETE SET NULL;

-- Student interest groups (migration 012).
CREATE TABLE interest_groups (
    visibility ENUM('Public','Private') NOT NULL DEFAULT 'Public',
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
    `role` ENUM('member','admin') NOT NULL DEFAULT 'member',
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, student_id),
    KEY idx_interest_group_memberships_student (student_id),
    KEY idx_interest_group_memberships_group_role (group_id, `role`),
    CONSTRAINT fk_interest_group_memberships_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_memberships_student FOREIGN KEY (student_id)
        REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Group posts (migration 016).
CREATE TABLE interest_group_posts (
    post_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id INT NOT NULL,
    author_student_id INT DEFAULT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id),
    KEY idx_interest_group_posts_group_created (group_id, created_at, post_id),
    KEY idx_interest_group_posts_author (author_student_id),
    CONSTRAINT fk_interest_group_posts_group FOREIGN KEY (group_id)
        REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_posts_author FOREIGN KEY (author_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Group meetup proposals, member responses, and published meetings (migration 019).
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
    UNIQUE KEY uq_meetup_attendance_group (meetup_id, group_id),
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

-- Card #124: student degree plan.
CREATE TABLE student_degree_plan (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    term VARCHAR(6) NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    status VARCHAR(11) NOT NULL DEFAULT 'planned',
    grade VARCHAR(2) NULL DEFAULT NULL,
    comments TEXT NULL,
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Post comments and likes (migration 030).
-- Apply once after migrations 012, 016 (posts), and 018. No membership FK:
-- departure retains interactions; student deletion retains comments but removes likes.
CREATE TABLE interest_group_post_comments (
    comment_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    post_id BIGINT UNSIGNED NOT NULL,
    author_student_id INT DEFAULT NULL,
    request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (comment_id),
    UNIQUE KEY uq_interest_group_comment_request (post_id, author_student_id, request_key),
    KEY idx_interest_group_comments_created (post_id, created_at, comment_id),
    KEY idx_interest_group_comments_author (author_student_id),
    CONSTRAINT fk_interest_group_comments_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts (post_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_comments_author FOREIGN KEY (author_student_id)
        REFERENCES students (student_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE interest_group_post_likes (
    post_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (post_id, student_id),
    KEY idx_interest_group_likes_student (student_id),
    CONSTRAINT fk_interest_group_likes_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts (post_id) ON DELETE CASCADE,
    CONSTRAINT fk_interest_group_likes_student FOREIGN KEY (student_id)
        REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Meetup management (migration 042).
-- Apply once after migration 019. Retain slots and their availability relationships.
ALTER TABLE interest_group_meetup_slots
    ADD COLUMN publication_state ENUM('proposed','consumed') NOT NULL DEFAULT 'proposed';
ALTER TABLE interest_group_meetups
    ADD COLUMN version INT NOT NULL DEFAULT 1;
UPDATE interest_group_meetup_slots AS slot
SET publication_state = 'consumed'
WHERE EXISTS (SELECT 1 FROM interest_group_meetups AS meetup
    WHERE meetup.selected_slot_id = slot.slot_id AND meetup.group_id = slot.group_id);
-- Previously deleted meetups leave no evidence in this schema: those former
-- publications cannot be reconstructed automatically. Review external audit records.

-- Group detail versioning (migration 043).
-- Apply once after migration 012, before deploying versioned group management.
-- ALTER supplies version 1 for existing populated groups as well as new groups.
ALTER TABLE interest_groups ADD COLUMN version INT NOT NULL DEFAULT 1;

-- Apply once after migration 045. No existing group or membership rows change.
CREATE TABLE interest_group_membership_requests (
    group_id INT NOT NULL,
    student_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (group_id, student_id),
    KEY idx_group_requests_student (student_id),
    CONSTRAINT fk_group_requests_group FOREIGN KEY (group_id) REFERENCES interest_groups (group_id) ON DELETE CASCADE,
    CONSTRAINT fk_group_requests_student FOREIGN KEY (student_id) REFERENCES students (student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Apply once after migration 030, before deploying comment interactions.
-- Existing comments become live top-level comments; post likes are unchanged.
ALTER TABLE interest_group_post_comments
    ADD COLUMN parent_comment_id BIGINT UNSIGNED DEFAULT NULL,
    ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN edited_at TIMESTAMP NULL DEFAULT NULL,
    ADD KEY idx_comment_parent (parent_comment_id),
    ADD CONSTRAINT fk_comment_parent FOREIGN KEY (parent_comment_id)
        REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE;
CREATE TABLE interest_group_comment_likes (
    comment_id BIGINT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    PRIMARY KEY (comment_id, student_id),
    KEY idx_comment_likes_student (student_id),
    CONSTRAINT fk_comment_likes_comment FOREIGN KEY (comment_id) REFERENCES interest_group_post_comments(comment_id) ON DELETE CASCADE,
    CONSTRAINT fk_comment_likes_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Student-to-advisor request and active advising relationship support.
-- Depends on users, students, and advisor_profiles.

CREATE TABLE IF NOT EXISTS student_advisor_requests (
    request_id INT NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    status ENUM('Pending','Accepted','Declined') NOT NULL DEFAULT 'Pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (request_id),
    KEY idx_student_advisor_requests_student_status (student_id, status),
    KEY idx_student_advisor_requests_advisor_status (advisor_user_id, status),
    CONSTRAINT fk_student_advisor_request_student
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_advisor_request_advisor
        FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS student_advisor_relationships (
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id),
    KEY idx_student_advisor_relationships_advisor (advisor_user_id),
    CONSTRAINT fk_student_advisor_relationship_student
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_student_advisor_relationship_advisor
        FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Grade entry uses the current relationship established by migration 049.
CREATE TABLE advisor_final_grades (
    student_id INT NOT NULL,
    course_id INT NOT NULL,
    credits DECIMAL(4,1) UNSIGNED NOT NULL,
    advisor_user_id INT NOT NULL,
    finalized_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (student_id, course_id),
    FOREIGN KEY (student_id, course_id) REFERENCES student_degree_plan(student_id, course_id) ON DELETE RESTRICT,
    FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Metadata only; new bytes live in interest_group_attachment_contents; old private files remain compatible.
CREATE TABLE interest_group_post_attachments (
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
    CONSTRAINT fk_post_attachment_post FOREIGN KEY (post_id)
        REFERENCES interest_group_posts(post_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Retained bytes for new attachments; migration 051 metadata and legacy files are preserved.
CREATE TABLE interest_group_attachment_contents (
    attachment_id BIGINT UNSIGNED NOT NULL,
    content MEDIUMBLOB NOT NULL,
    PRIMARY KEY (attachment_id),
    CONSTRAINT fk_group_attachment_content FOREIGN KEY (attachment_id)
        REFERENCES interest_group_post_attachments (attachment_id) ON DELETE CASCADE
) ENGINE=InnoDB ROW_FORMAT=DYNAMIC DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- No FK: cleanup must survive deletion of the parent post/group.
CREATE TABLE interest_group_attachment_cleanup (
    storage_key VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(200) NULL,
    last_attempt_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (storage_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Additive: no announcements or notifications are backfilled for existing meetups.
CREATE TABLE interest_group_meetup_announcements (
    source_slot_id INT NOT NULL,
    group_id INT NOT NULL,
    meetup_id INT NULL,
    post_id BIGINT UNSIGNED NOT NULL,
    event_title VARCHAR(150) NULL,
    event_location VARCHAR(200) NULL,
    starts_at_utc DATETIME NULL,
    ends_at_utc DATETIME NULL,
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
-- Existing database only. Dedicated storage; the legacy demo messages table is untouched.
CREATE TABLE IF NOT EXISTS advising_messages (
    message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    sender_user_id INT NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    edited_at DATETIME(6) NULL,
    PRIMARY KEY (message_id),
    KEY idx_advising_messages_thread (student_id, advisor_user_id, message_id),
    CONSTRAINT fk_advising_message_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_message_advisor FOREIGN KEY (advisor_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS advising_message_versions (
    message_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY (message_id, version_number),
    CONSTRAINT fk_advising_version_message FOREIGN KEY (message_id) REFERENCES advising_messages(message_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS advising_message_requests (
    sender_user_id INT NOT NULL,
    request_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    operation VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    student_id INT NOT NULL,
    advisor_user_id INT NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    PRIMARY KEY (sender_user_id, request_key),
    CONSTRAINT fk_advising_request_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_advising_request_message FOREIGN KEY (message_id) REFERENCES advising_messages(message_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
