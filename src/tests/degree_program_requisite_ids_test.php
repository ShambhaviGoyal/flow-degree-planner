<?php
require (getenv('DEGREE_PROGRAM_FEATURE') ?: __DIR__.'/../backend/features/degree-programs/degree_programs.php');
function idCheck($condition,$message) {if (!$condition) throw new RuntimeException($message);echo "[PASS] $message\n";}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT UNIQUE);
INSERT INTO courses VALUES(1,"MGA 301"),(2,"MGA 201");
CREATE TABLE course_requisite_rules(course_id INTEGER PRIMARY KEY REFERENCES courses(course_id) ON DELETE CASCADE,definition_json TEXT);');
$rule=['allOf'=>[['anyOf'=>[['courseId'=>2],['courseCode'=>'EXTERNAL 100']],'timing'=>'before']],'minimumCredits'=>0];
$pdo->prepare('INSERT INTO course_requisite_rules VALUES(?,?)')->execute([1,json_encode($rule)]);
$loaded=loadCourseRequisiteRules($pdo);
idCheck($loaded['rules']['MGA 301']['allOf'][0]['anyOf']===['MGA 201','EXTERNAL 100'],'ID references resolve to course codes and external alternatives remain visible');
$pdo->exec('UPDATE courses SET course_code="MGA 999" WHERE course_id=1; UPDATE courses SET course_code="MGA 998" WHERE course_id=2');
$loaded=loadCourseRequisiteRules($pdo);
idCheck(isset($loaded['rules']['MGA 999']) && !isset($loaded['rules']['MGA 301']),'owning rule follows its course ID after a code change');
idCheck($loaded['rules']['MGA 999']['allOf'][0]['anyOf'][0]==='MGA 998','prerequisite ID follows a prerequisite course code change');
try {$pdo->exec('INSERT INTO course_requisite_rules VALUES(999,"{}")');throw new RuntimeException('orphan accepted');} catch(PDOException $e) {idCheck(true,'foreign key rejects a rule for a nonexistent course');}
$pdo->exec('DELETE FROM courses WHERE course_id=1');
idCheck(loadCourseRequisiteRules($pdo)['rules']===[],'deleting the owning course cascades its rule');
