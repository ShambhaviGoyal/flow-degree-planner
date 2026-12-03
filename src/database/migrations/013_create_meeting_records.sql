-- Additive only: existing appointments, availability, and profile notes are unchanged.
-- meeting_source distinguishes appointment_requests from legacy appointments IDs.
-- Parent access is checked through the original appointment on every request.
CREATE TABLE IF NOT EXISTS meeting_private_notes (
    meeting_source VARCHAR(20) NOT NULL,
    meeting_id INT NOT NULL,
    owner_user_id INT NOT NULL,
    body TEXT NOT NULL,
    revision INT NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (meeting_source, meeting_id, owner_user_id),
    CONSTRAINT fk_meeting_notes_owner FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS meeting_summaries (
    meeting_source VARCHAR(20) NOT NULL,
    meeting_id INT NOT NULL,
    draft_body TEXT NOT NULL,
    draft_actions TEXT NOT NULL,
    published_body TEXT NULL,
    published_actions TEXT NULL,
    published_at DATETIME NULL,
    revision INT NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (meeting_source, meeting_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
