CREATE TABLE interest_group_attachment_contents (
 attachment_id INTEGER PRIMARY KEY REFERENCES interest_group_post_attachments(attachment_id) ON DELETE CASCADE,
 content BLOB NOT NULL);
