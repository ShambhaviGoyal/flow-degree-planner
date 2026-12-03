-- Add profile-only details without rewriting student identity, plans or snapshots.
CREATE TABLE IF NOT EXISTS student_profile_extensions (
 student_id INT NOT NULL PRIMARY KEY,
 backup_email VARCHAR(254) NULL,
 started_at DATE NULL,
 graduation_date DATE NULL,
 career_details TEXT NULL,
 education_json JSON NULL,
 photo_mime VARCHAR(32) NULL,
 photo_data MEDIUMBLOB NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 CONSTRAINT fk_profile_extension_student FOREIGN KEY (student_id)
   REFERENCES students(student_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
