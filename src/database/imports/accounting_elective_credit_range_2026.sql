USE `cse442_2026_fall_team_d_db`;
SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
START TRANSACTION;
UPDATE degree_programs SET program_id=program_id WHERE program_id=15 AND program_name='Accounting';
SET @elective_choices=(SELECT JSON_ARRAYAGG(c.course_id) FROM courses c
 WHERE c.credits>=2 AND c.course_code NOT LIKE 'PLAN %' AND c.course_code<>'MGM 101'
 AND NOT EXISTS(SELECT 1 FROM degree_program_courses pc WHERE pc.program_id=15 AND pc.course_id=c.course_id));
SET @elective_max=(SELECT GREATEST(2,COALESCE(MAX(c.credits),2)) FROM courses c
 WHERE c.credits>=2 AND c.course_code NOT LIKE 'PLAN %' AND c.course_code<>'MGM 101'
 AND NOT EXISTS(SELECT 1 FROM degree_program_courses pc WHERE pc.program_id=15 AND pc.course_id=c.course_id));
SET @elective_index=(SELECT r.item_number-1 FROM degree_program_builder b,
 JSON_TABLE(b.definition_json,'$.requirements[*]' COLUMNS(item_number FOR ORDINALITY,item_id VARCHAR(100) PATH '$.id')) r
 WHERE b.program_id=15 AND r.item_id='requirement-accounting-elective');
UPDATE degree_program_builder b JOIN degree_programs p ON p.program_id=b.program_id
 SET b.definition_json=JSON_SET(b.definition_json,
 CONCAT('$.requirements[',@elective_index,'].name'),'Elective (at least 2 credits)',
 CONCAT('$.requirements[',@elective_index,'].creditMinimum'),2,
 CONCAT('$.requirements[',@elective_index,'].creditMaximum'),CAST(@elective_max AS DECIMAL(4,1)),
 CONCAT('$.requirements[',@elective_index,'].courseIds'),CAST(@elective_choices AS JSON),
 CONCAT('$.requirements[',@elective_index,'].excludedCourseIds'),JSON_ARRAY())
 WHERE b.program_id=15 AND p.program_name='Accounting' AND @elective_index IS NOT NULL AND @elective_choices IS NOT NULL;
UPDATE degree_programs SET updated_at=CURRENT_TIMESTAMP WHERE program_id=15 AND program_name='Accounting' AND @elective_index IS NOT NULL;
COMMIT;
SELECT IF(@elective_index IS NULL,'Elective requirement not found; no requirement changed.','Elective updated. Refresh the editor without submitting the old open page.') AS result,2 AS minimum_planned_credits,@elective_max AS maximum_planned_credits;
