-- Complete the Accounting curricular layout after the pathway import.
-- Adds ENG 105 in Year 1 Fall and ECO 182 in Year 1 Spring.
-- Existing course placements and all seven requirement definitions are preserved.
USE `cse442_2026_fall_team_d_db`;
CREATE TABLE IF NOT EXISTS degree_program_layout_backup_20261026 LIKE degree_program_builder;
START TRANSACTION;
UPDATE degree_programs SET program_id=program_id
WHERE program_id=15 AND program_name='Accounting' AND catalog_year=2026;
INSERT INTO degree_program_layout_backup_20261026 (program_id,definition_json)
SELECT b.program_id,b.definition_json FROM degree_program_builder b
JOIN degree_programs p ON p.program_id=b.program_id
WHERE p.program_id=15 AND p.program_name='Accounting' AND p.catalog_year=2026
ON DUPLICATE KEY UPDATE program_id=VALUES(program_id);
INSERT INTO degree_program_courses (program_id,course_id)
SELECT p.program_id,c.course_id FROM degree_programs p CROSS JOIN courses c
WHERE p.program_id=15 AND p.program_name='Accounting' AND p.catalog_year=2026
AND c.course_code IN ('ENG 105','ECO 182')
ON DUPLICATE KEY UPDATE course_id=VALUES(course_id);
INSERT INTO degree_program_course_layout (program_id,course_id,year_number,semester)
SELECT pc.program_id,pc.course_id,1,IF(c.course_code='ENG 105','Fall','Spring')
FROM degree_program_courses pc JOIN courses c ON c.course_id=pc.course_id
WHERE pc.program_id=15 AND c.course_code IN ('ENG 105','ECO 182')
ON DUPLICATE KEY UPDATE year_number=VALUES(year_number),semester=VALUES(semester);
UPDATE degree_program_builder b JOIN courses c ON c.course_code='ENG 105'
SET b.definition_json=JSON_ARRAY_APPEND(b.definition_json,'$.placements',JSON_OBJECT('itemId',CONCAT('course-',c.course_id),'yearNumber',1,'semester','Fall'))
WHERE b.program_id=15 AND JSON_SEARCH(b.definition_json,'one',CONCAT('course-',c.course_id),NULL,'$.placements[*].itemId') IS NULL;
UPDATE degree_program_builder b JOIN courses c ON c.course_code='ECO 182'
SET b.definition_json=JSON_ARRAY_APPEND(b.definition_json,'$.placements',JSON_OBJECT('itemId',CONCAT('course-',c.course_id),'yearNumber',1,'semester','Spring'))
WHERE b.program_id=15 AND JSON_SEARCH(b.definition_json,'one',CONCAT('course-',c.course_id),NULL,'$.placements[*].itemId') IS NULL;
UPDATE degree_programs SET updated_at=CURRENT_TIMESTAMP WHERE program_id=15 AND program_name='Accounting';
COMMIT;
SELECT c.course_code,l.year_number,l.semester,c.credits
FROM degree_program_course_layout l JOIN courses c ON c.course_id=l.course_id
WHERE l.program_id=15 AND c.course_code IN ('ENG 105','ECO 182');
