<?php
require __DIR__.'/../backend/features/degree-programs/degree_programs.php';
$failures=0;
function degreeCheck(bool $ok,string $label):void {global $failures; echo ($ok?'[PASS] ':'[FAIL] ').$label."\n"; $failures+=!$ok;}
$data=['name'=>'Computer Science','degreeType'=>'Bachelor of Science','year'=>'2026','courseIds'=>[1,1]];
foreach (['name'=>' ','degreeType'=>'Invalid','year'=>'abcd','courseIds'=>['bad']] as $key=>$value) {
    try {validateDegreeProgram(array_replace($data,[$key=>$value]));degreeCheck(false,"rejects $key");}
    catch(InvalidArgumentException $e){degreeCheck(true,"rejects $key");}
}
degreeCheck(degreeProgramAccessStatus([])===401,'rejects anonymous access');
degreeCheck(degreeProgramAccessStatus(['user_id'=>1,'role'=>'student'])===403,'rejects students');
degreeCheck(degreeProgramAccessStatus(['user_id'=>1,'role'=>'advisor'])===null,'allows advisors');
degreeCheck(degreeProgramAccessStatus(['user_id'=>1,'role'=>'admin'])===null,'allows admins');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE users(id INTEGER PRIMARY KEY);
INSERT INTO users VALUES(1);
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits INTEGER,professor TEXT,meeting_time TEXT,location TEXT,description TEXT);
INSERT INTO courses VALUES(1,"CSE 115","Intro CS",4,"Jane","MWF","Davis",NULL),(2,"CSE 116","Intro CS II",4,"Henry","MWF","Baldy",NULL);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INTEGER,created_by INTEGER REFERENCES users(id),UNIQUE(program_name,degree_type,catalog_year));
CREATE TABLE degree_program_courses(program_id INTEGER REFERENCES degree_programs(program_id),course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));');
$program=saveDegreeProgram($pdo,$data,1);
$id=$program['id'];
degreeCheck($program['name']==='Computer Science' && $program['year']==='2026','creates and reads program details');
degreeCheck(count($program['courses'])===1,'deduplicates selected courses');
try{saveDegreeProgram($pdo,array_replace($data,['name'=>'computer science']),1);degreeCheck(false,'rejects duplicate');}catch(DuplicateDegreeProgramException $e){degreeCheck(true,'rejects duplicate');}
$updated=saveDegreeProgram($pdo,array_replace($data,['name'=>'Computer Engineering','courseIds'=>[2]]),1,$id);
degreeCheck($updated['name']==='Computer Engineering' && $updated['courses'][0]['id']===2,'updates details and replaces courses');
degreeCheck(count(listDegreePrograms($pdo))===1,'update does not create a duplicate record');
try{saveDegreeProgram($pdo,array_replace($data,['courseIds'=>[999]]),1,$id);degreeCheck(false,'rejects nonexistent course');}catch(InvalidArgumentException $e){degreeCheck(true,'rejects nonexistent course');}
degreeCheck(getDegreeProgram($pdo,$id)['name']==='Computer Engineering','invalid course leaves original intact');
$pdo->exec("UPDATE courses SET description='Course description from the catalog' WHERE course_id=2");
$reloaded=getDegreeProgram($pdo,$id);
degreeCheck($reloaded['courses'][0]['description']==='Course description from the catalog','reload returns the shared catalog description');
saveDegreeProgram($pdo,array_replace($data,['name'=>'Computer Engineering','courseIds'=>[]]),1,$id);
degreeCheck(getDegreeProgram($pdo,$id)['courses']===[],'course removal persists after reload');
saveDegreeProgram($pdo,array_replace($data,['name'=>'Computer Engineering','courseIds'=>[2]]),1,$id);
$pdo->exec("CREATE TRIGGER fail_course BEFORE INSERT ON degree_program_courses BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
try{saveDegreeProgram($pdo,array_replace($data,['name'=>'Rollback','courseIds'=>[1]]),1,$id);degreeCheck(false,'reports database failure');}catch(PDOException $e){degreeCheck(true,'reports database failure');}
$after=getDegreeProgram($pdo,$id);
degreeCheck($after['name']==='Computer Engineering' && $after['courses'][0]['id']===2,'rolls back both details and course relationships');
try{getDegreeProgram($pdo,999);degreeCheck(false,'missing program rejected');}catch(DegreeProgramNotFoundException $e){degreeCheck(true,'missing program rejected');}
degreeCheck((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn()===2,'preserves course catalog');
exit($failures?1:0);
