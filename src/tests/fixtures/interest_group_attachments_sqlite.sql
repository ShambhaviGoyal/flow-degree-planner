CREATE TABLE interest_group_post_attachments (
 attachment_id INTEGER PRIMARY KEY AUTOINCREMENT,
 post_id INTEGER NOT NULL REFERENCES interest_group_posts(post_id) ON DELETE CASCADE,
 storage_key TEXT NOT NULL UNIQUE, original_filename TEXT NOT NULL, mime_type TEXT NOT NULL,
 size_bytes INTEGER NOT NULL, width INTEGER, height INTEGER, position INTEGER NOT NULL,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE(post_id,position));
CREATE TABLE interest_group_attachment_cleanup (
 storage_key TEXT PRIMARY KEY, attempts INTEGER NOT NULL DEFAULT 0, last_error TEXT,
 last_attempt_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
