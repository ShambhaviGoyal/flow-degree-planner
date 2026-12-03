<?php
declare(strict_types=1);
require __DIR__.'/../backend/features/degree-plan/degree_plan.php';
require __DIR__.'/../backend/features/student-flowsheet/v5_student_plan.php';
$p = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec('PRAGMA foreign_keys=ON;
CREATE TABLE courses(course_id INTEGER PRIMARY KEY);
CREATE TABLE student_degree_plan(student_id INT,course_id INT,term TEXT,year INT,status TEXT,grade TEXT,comments TEXT,PRIMARY KEY(student_id,course_id));
CREATE TABLE advisor_final_grades(student_id INT,course_id INT);
CREATE TABLE student_requirement_choices(student_id INT,program_id INT,requirement_key TEXT,course_id INT,PRIMARY KEY(student_id,program_id,requirement_key));
CREATE TABLE student_requirement_plan_sources(student_id INT,course_id INT,program_id INT,requirement_key TEXT,term TEXT,year INT,PRIMARY KEY(student_id,course_id),FOREIGN KEY(student_id,course_id) REFERENCES student_degree_plan(student_id,course_id) ON DELETE CASCADE);
INSERT INTO courses VALUES(1),(2),(3);');
$snapshot=['courses'=>[], 'requirements'=>[['id'=>'slot','yearNumber'=>1,'semester'=>'Fall','eligibleCourses'=>[['id'=>1],['id'=>2],['id'=>3]]]]];
$count=0;
function checkChoice(bool $ok,string $message): void { global $count; if (!$ok) throw new RuntimeException($message); $count++; echo "[PASS] $message\n"; }
function choose(PDO $p,array $s,array $change): void { $p->beginTransaction(); try { v5SaveChoices($p,1,10,$s,$change,2090,'Fall'); $p->commit(); } catch(Throwable $e) { $p->rollBack(); throw $e; } }
function ids(PDO $p): array { return $p->query('SELECT course_id FROM student_degree_plan WHERE student_id=1 ORDER BY course_id')->fetchAll(PDO::FETCH_COLUMN); }
choose($p,$snapshot,['slot'=>1]);
checkChoice(ids($p)===[1], 'initial choice creates one plan entry');
choose($p,$snapshot,['slot'=>2]);
checkChoice(ids($p)===[2] && v5Choices($p,1,10)===['slot'=>2], 'replacement removes only previous automatic course');
choose($p,$snapshot,['slot'=>2]);
checkChoice(ids($p)===[2], 'repeated save is idempotent');
choose($p,$snapshot,['slot'=>null]);
checkChoice(ids($p)===[] && v5Choices($p,1,10)===[], 'removal clears automatic course and choice');
choose($p,$snapshot,['slot'=>1]);
checkChoice(ids($p)===[1], 'removed option can be selected again');
saveDegreePlanEntry($p,1,[1,'Fall',2090,'planned',null,''],true);
choose($p,$snapshot,['slot'=>null]);
checkChoice(ids($p)===[1], 'explicit independent plan save preserves even an otherwise identical course');
choose($p,$snapshot,['slot'=>1]); choose($p,$snapshot,['slot'=>2]);
checkChoice(ids($p)===[1,2], 'preexisting independent entry is not adopted or removed');
$p->exec("UPDATE student_degree_plan SET comments='Keep my note' WHERE course_id=2");
choose($p,$snapshot,['slot'=>null]);
checkChoice(ids($p)===[1,2], 'course with comments is preserved');
choose($p,$snapshot,['slot'=>3]);
$p->exec('INSERT INTO advisor_final_grades VALUES(1,3)');
choose($p,$snapshot,['slot'=>null]);
checkChoice(ids($p)===[1,2,3], 'advisor-finalized course is preserved');
try { choose($p,$snapshot,['slot'=>999]); checkChoice(false,'invalid choice must fail'); } catch(InvalidArgumentException) {}
checkChoice(v5Choices($p,1,10)===[] && ids($p)===[1,2,3], 'invalid choice rolls back without changing plan');
$p->exec("INSERT INTO student_requirement_choices VALUES(2,10,'slot',1)");
checkChoice(v5Choices($p,2,10)===['slot'=>1], 'other student choices remain isolated');
echo "$count lifecycle checks passed\n";
