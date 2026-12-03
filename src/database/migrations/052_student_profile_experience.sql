-- Existing table only. For repeat-safe UB/partner updates use the accompanying CLI script.
ALTER TABLE student_profile_extensions
 ADD COLUMN resume_filename VARCHAR(255) NULL,
 ADD COLUMN resume_data MEDIUMBLOB NULL,
 ADD COLUMN resume_uploaded_at DATETIME NULL,
 ADD COLUMN internships_json JSON NULL;
