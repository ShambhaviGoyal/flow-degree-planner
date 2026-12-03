-- READ ONLY: run via an approved DB client; do not edit shared records.
-- Verify against the 2026 degree catalog and the live database.
SELECT
    dp.program_id, dp.program_name, dp.degree_type, dp.catalog_year,
    (SELECT COUNT(*) FROM degree_program_courses dpc
     WHERE dpc.program_id = dp.program_id) AS linked_courses,
    (SELECT COUNT(*) FROM degree_program_course_layout l
     WHERE l.program_id = dp.program_id) AS placed_courses
FROM degree_programs dp
ORDER BY dp.program_name, dp.catalog_year, dp.degree_type;
