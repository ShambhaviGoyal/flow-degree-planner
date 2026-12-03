-- Existing database upgrade: upload the updated API first, then run this ONCE.
-- The previous table is preserved under course_requisite_rules_code_backup_20261026.
USE `cse442_2026_fall_team_d_db`;
SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE TABLE course_requisite_rules_by_id_migration (
 course_id INT NOT NULL PRIMARY KEY,
 definition_json JSON NOT NULL,
 CONSTRAINT fk_requisite_rule_course FOREIGN KEY (course_id)
 REFERENCES courses(course_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO course_requisite_rules_by_id_migration(course_id,definition_json)
SELECT c.course_id,r.definition_json
FROM course_requisite_rules r JOIN courses c
 ON c.course_code COLLATE utf8mb4_0900_ai_ci=r.course_code COLLATE utf8mb4_0900_ai_ci;

-- Stop rather than discard rules whose owning course cannot be matched.
CREATE TEMPORARY TABLE requisite_rule_migration_guard (ok INT NOT NULL CHECK(ok=1));
INSERT INTO requisite_rule_migration_guard
SELECT IF((SELECT COUNT(*) FROM course_requisite_rules) =
          (SELECT COUNT(*) FROM course_requisite_rules_by_id_migration),1,0);

-- Convert each prerequisite alternative to an ID when that course exists.
-- Courses not imported yet retain a catalog code, so their rules are not lost.
CREATE TEMPORARY TABLE requisite_migration_groups (
 course_id INT, group_number INT, group_json JSON,
 PRIMARY KEY(course_id,group_number)
);
INSERT INTO requisite_migration_groups
SELECT r.course_id,g.group_number,g.group_json
FROM course_requisite_rules_by_id_migration r
JOIN JSON_TABLE(r.definition_json,'$.allOf[*]' COLUMNS(
 group_number FOR ORDINALITY,group_json JSON PATH '$'
)) g;

CREATE TEMPORARY TABLE requisite_migration_choices (
 course_id INT, group_number INT, reference_json JSON
);
INSERT INTO requisite_migration_choices
SELECT g.course_id,g.group_number,
 CASE WHEN c.course_id IS NULL THEN JSON_OBJECT('courseCode',a.course_code)
 ELSE JSON_OBJECT('courseId',c.course_id) END
FROM requisite_migration_groups g
JOIN JSON_TABLE(g.group_json,'$.anyOf[*]' COLUMNS(
 course_code VARCHAR(20) PATH '$'
)) a
LEFT JOIN courses c
 ON c.course_code COLLATE utf8mb4_0900_ai_ci=a.course_code COLLATE utf8mb4_0900_ai_ci;

UPDATE requisite_migration_groups g
JOIN (SELECT course_id,group_number,JSON_ARRAYAGG(reference_json) AS alternatives
 FROM requisite_migration_choices GROUP BY course_id,group_number) a
 ON a.course_id=g.course_id AND a.group_number=g.group_number
SET g.group_json=JSON_SET(g.group_json,'$.anyOf',a.alternatives);

UPDATE course_requisite_rules_by_id_migration r
JOIN (SELECT course_id,JSON_ARRAYAGG(group_json) AS groups_json
 FROM requisite_migration_groups GROUP BY course_id) g ON g.course_id=r.course_id
SET r.definition_json=JSON_SET(r.definition_json,'$.allOf',g.groups_json);

-- Atomic swap: all copying and checks finish before the live table changes.
RENAME TABLE course_requisite_rules TO course_requisite_rules_code_backup_20261026,
 course_requisite_rules_by_id_migration TO course_requisite_rules;

SELECT COUNT(*) AS migrated_rules FROM course_requisite_rules;
