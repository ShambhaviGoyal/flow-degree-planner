USE `cse442_2026_fall_team_d_db`;
SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;
START TRANSACTION;
UPDATE degree_programs SET program_id=program_id WHERE program_id=15 AND program_name='Accounting';
SET @included_builder=(SELECT b.definition_json FROM degree_program_builder b JOIN degree_programs p ON p.program_id=b.program_id WHERE b.program_id=15 AND p.program_name='Accounting');
SET @included_requirements=(SELECT JSON_ARRAYAGG(
 CASE
 WHEN r.item_id LIKE 'requirement-pathway-global-%' THEN JSON_SET(r.obj,'$.description','Choose one course from Included. Complete all three Global Pathway lists using different courses within one coherent topic. Topic membership is retained in the pathway catalog. Language-track exceptions and area coverage need advisor review.')
 WHEN r.item_id LIKE 'requirement-pathway-thematic-%' THEN JSON_SET(r.obj,'$.description','Choose one course from Included. Complete all three Thematic Pathway lists using different courses within one coherent topic. Topic membership is retained in the pathway catalog. Area coverage needs advisor review.')
 WHEN r.item_id IN ('requirement-accounting-science-1','requirement-accounting-science-2') THEN JSON_SET(r.obj,'$.description','Choose one approved lecture from Included for this slot. Across both science lecture slots, choose different courses and complete at least seven total science credits including a matching-subject lab. Some lectures include a lab; do not double-count those credits. Course pairing exceptions need advisor review. https://catalogs.buffalo.edu/content.php?catoid=21&navoid=1179')
 WHEN r.item_id='requirement-accounting-science-lab' THEN JSON_SET(r.obj,'$.description','Choose an approved lab from Included matching the subject of a science lecture. The paired half-credit chemistry labs must both be completed to satisfy one lab credit. A lecture with an integrated lab can satisfy this requirement without counting its credits twice. https://catalogs.buffalo.edu/content.php?catoid=21&navoid=1179')
 WHEN r.item_id='requirement-accounting-finance' THEN JSON_SET(r.obj,'$.description','Choose one approved finance elective from Included. Three credits; course prerequisites still apply.')
 ELSE r.obj END)
 FROM JSON_TABLE(@included_builder,'$.requirements[*]' COLUMNS(obj JSON PATH '$',item_id VARCHAR(100) PATH '$.id')) r);
UPDATE degree_program_builder SET definition_json=JSON_SET(@included_builder,'$.requirements',CAST(@included_requirements AS JSON)) WHERE program_id=15 AND @included_builder IS NOT NULL;
UPDATE degree_programs SET updated_at=CURRENT_TIMESTAMP WHERE program_id=15 AND program_name='Accounting' AND @included_builder IS NOT NULL;
COMMIT;
SELECT 'Descriptions shortened. Course inclusions, exclusions, credits and semester placements are unchanged. Refresh the editor before submitting again.' AS result;
