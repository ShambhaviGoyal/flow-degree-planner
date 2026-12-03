<?php
require (getenv('DEGREE_PROGRAM_FEATURE') ?: __DIR__.'/../backend/features/degree-programs/degree_programs.php');
function deletionCheck($condition,$message) {if(!$condition)throw new RuntimeException($message);echo "[PASS] $message\n";}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY);
CREATE TABLE courses(course_id INTEGER PRIMARY KEY);
CREATE TABLE degree_program_courses(program_id INTEGER REFERENCES degree_programs(program_id) ON DELETE CASCADE,course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY REFERENCES degree_programs(program_id) ON DELETE CASCADE,definition_json TEXT);
CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,FOREIGN KEY(program_id,course_id) REFERENCES degree_program_courses(program_id,course_id) ON DELETE CASCADE);
CREATE TABLE student_degree_plan(student_id INTEGER,course_id INTEGER REFERENCES courses(course_id));
CREATE TABLE student_flowsheet_snapshots(student_id INTEGER,program_id INTEGER);
INSERT INTO degree_programs VALUES(1),(2);
INSERT INTO courses VALUES(10);
INSERT INTO degree_program_courses VALUES(1,10),(2,10);
INSERT INTO degree_program_builder VALUES(1,"{}"),(2,"{}");
INSERT INTO degree_program_course_layout VALUES(1,10),(2,10);
INSERT INTO student_degree_plan VALUES(5,10);
INSERT INTO student_flowsheet_snapshots VALUES(5,2);');
deleteDegreeProgram($pdo,1);
deletionCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_programs WHERE program_id=1')->fetchColumn()===0,'selected program is deleted');
foreach(['degree_program_courses','degree_program_builder','degree_program_course_layout'] as $table) deletionCheck((int)$pdo->query("SELECT COUNT(*) FROM $table WHERE program_id=1")->fetchColumn()===0,"$table links are removed");
deletionCheck((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn()===1 && (int)$pdo->query('SELECT COUNT(*) FROM student_degree_plan')->fetchColumn()===1,'catalog course and personal plan remain intact');
try {deleteDegreeProgram($pdo,2);throw new RuntimeException('In-use program deleted');}catch(DegreeProgramInUseException $e){deletionCheck(true,'existing student flowsheet prevents program deletion');}
deletionCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_program_courses WHERE program_id=2')->fetchColumn()===1,'another program and its links are preserved');
try {deleteDegreeProgram($pdo,999);throw new RuntimeException('Missing program accepted');}catch(DegreeProgramNotFoundException $e){deletionCheck(true,'missing program reports not found');}
$pdo->exec('DROP TABLE student_flowsheet_snapshots;INSERT INTO degree_programs VALUES(3)');
deleteDegreeProgram($pdo,3);
deletionCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_programs WHERE program_id=3')->fetchColumn()===0,'deletion works before optional student snapshot migration');
