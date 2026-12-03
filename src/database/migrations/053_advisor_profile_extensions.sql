-- Extend the existing advisor profiles; no new advisor or assignment table.
ALTER TABLE advisor_profiles
 ADD COLUMN about_me TEXT NULL,
 ADD COLUMN interests_json JSON NULL,
 ADD COLUMN inspiration_message TEXT NULL,
 ADD COLUMN inspiration_published_at DATETIME NULL,
 ADD COLUMN profile_revision INT UNSIGNED NOT NULL DEFAULT 0;
