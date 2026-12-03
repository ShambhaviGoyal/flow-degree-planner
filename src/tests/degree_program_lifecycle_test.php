<?php
/** Run with `php src/tests/degree_program_lifecycle_test.php` after applying patch. */
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {
    fwrite(STDERR,"SKIP: pdo_sqlite is not installed; test on a PHP runtime with pdo_sqlite.\n");
    exit(0);
}
require __DIR__.'/../backend/features/degree-programs/degree_programs.php';
require __DIR__.'/../backend/features/degree-programs/publishing.php';
function lifecycleCheck($ok,$message) { if (!$ok) throw new RuntimeException('FAIL: '.$message); echo "[PASS] $message\n"; }
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL,professor TEXT,meeting_time TEXT,location TEXT,description TEXT);
INSERT INTO courses VALUES(1,"CSE 115","CS Intro",4,"","","",""),(2,"CSE 116","CS II",4,"","","","");
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INTEGER,created_by INTEGER,status TEXT NOT NULL DEFAULT "draft",published_at TEXT);
CREATE UNIQUE INDEX published_identity ON degree_programs(program_name,degree_type,CASE WHEN status="published" THEN catalog_year ELSE NULL END);
CREATE TABLE degree_program_courses(program_id INTEGER REFERENCES degree_programs(program_id) ON DELETE CASCADE,course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY REFERENCES degree_programs(program_id) ON DELETE CASCADE,definition_json TEXT);
CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,year_number INTEGER,semester TEXT,FOREIGN KEY(program_id,course_id) REFERENCES degree_program_courses(program_id,course_id) ON DELETE CASCADE);
CREATE TABLE degree_program_admission_versions(program_id INTEGER REFERENCES degree_programs(program_id) ON DELETE CASCADE,admission_term TEXT,definition_json TEXT,PRIMARY KEY(program_id,admission_term));');
$input=['name'=>'Computer Science','degreeType'=>'Bachelor of Science','year'=>'2026','courseIds'=>[1],'requirements'=>[],'placements'=>[['itemId'=>'course-1','yearNumber'=>1,'semester'=>'Fall']]];
$a=saveDegreeProgram($pdo,$input,1);$b=saveDegreeProgram($pdo,$input,1);
lifecycleCheck($a['status']==='draft' && $b['status']==='draft' && $a['id']!==$b['id'],'multiple drafts for same major/year');
lifecycleCheck(count(getAdmissionVersions($pdo,$a['id']))===2,'new draft has both admissions');
$versions=getAdmissionVersions($pdo,$a['id']);
$versions['Spring']['courseIds']=[2];$versions['Spring']['placements']=[['itemId'=>'course-2','yearNumber'=>1,'semester'=>'Fall']];
saveAdmissionVersion($pdo,$a['id'],'Spring',$versions['Spring']);
lifecycleCheck(getAdmissionVersions($pdo,$a['id'])['Spring']['courseIds']===[2],'Spring changes independently');
lifecycleCheck(getAdmissionVersions($pdo,$a['id'])['Fall']['courseIds']===[1],'Fall stays unchanged');
$published=publishDraftProgram($pdo,$a['id']);
lifecycleCheck($published['status']==='published','publish draft');
try {publishDraftProgram($pdo,$b['id']);throw new RuntimeException('second publication accepted');} catch(DuplicateDegreeProgramException $e) {lifecycleCheck(true,'database unique index rejects second published');}
try {saveDegreeProgram($pdo,$input,1,$a['id']);throw new RuntimeException('published update accepted');} catch(DegreeProgramInUseException $e) {lifecycleCheck(true,'published records read-only');}
$clone=duplicatePublishedProgram($pdo,$a['id'],2027,1);
lifecycleCheck($clone['status']==='draft' && $clone['year']==='2027','duplicate creates draft in new year');
lifecycleCheck(getAdmissionVersions($pdo,$clone['id'])['Spring']['courseIds']===[2],'duplicate copies Spring cohort');
$def=getAdmissionVersions($pdo,$clone['id'])['Fall'];$def['courseIds']=[2];$def['placements']=[['itemId'=>'course-2','yearNumber'=>1,'semester'=>'Fall']];
saveAdmissionVersion($pdo,$clone['id'],'Fall',$def);
lifecycleCheck(getAdmissionVersions($pdo,$a['id'])['Fall']['courseIds']===[1],'editing duplicate does not change source');
