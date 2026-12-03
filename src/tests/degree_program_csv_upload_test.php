<?php
require __DIR__.'/../backend/features/degree-programs/csv_upload.php';
$failures=0;
function uploadCheck(bool $ok,string $label):void {global $failures;echo ($ok?'[PASS] ':'[FAIL] ').$label."\n";$failures+=!$ok;}
function uploadReject(callable $call,string $label,string $class=InvalidArgumentException::class):void {try {$call();uploadCheck(false,$label);}catch(Throwable $e){uploadCheck($e instanceof $class,$label.' ('.$e->getMessage().')');}}
$csv=file_get_contents(__DIR__.'/fixtures/degree_program_upload.csv');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE users(id INTEGER PRIMARY KEY);INSERT INTO users VALUES(1);
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits INTEGER,professor TEXT,meeting_time TEXT,location TEXT,description TEXT);
INSERT INTO courses VALUES(1,"CSE 115","Intro CS",4,"Advisor","MWF","Davis","Preserve description"),(2,"CSE 116","CS II",4,NULL,NULL,NULL,NULL),(3,"MTH 141","Calculus",4,NULL,NULL,NULL,NULL);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INTEGER,created_by INTEGER REFERENCES users(id),UNIQUE(program_name,degree_type,catalog_year));
CREATE TABLE degree_program_courses(program_id INTEGER REFERENCES degree_programs(program_id),course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY REFERENCES degree_programs(program_id),definition_json TEXT);
CREATE TABLE degree_program_course_layout(program_id INTEGER REFERENCES degree_programs(program_id),course_id INTEGER REFERENCES courses(course_id),year_number INTEGER,semester TEXT);');
$meta=programCsvMetadata(['name'=>'  CSV   Test  ','degreeType'=>'Bachelor of Science','year'=>'2026']);
$model=programCsvModel($pdo,$meta,programCsvRecords($csv));$before=$pdo->query('SELECT * FROM courses')->fetchAll();
uploadCheck($model['name']==='CSV Test' && $model['courseIds']===[1] && count($model['placements'])===2,'sample format resolves shared course IDs and placements');
uploadCheck($model['requirements'][0]['name']==='Science, laboratory elective' && $model['requirements'][0]['excludedCourseIds']===[3],'quoted commas, included courses, exclusions and credit bounds survive');
programCsvPreview($pdo,$model);uploadCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn()===0,'validation preview creates no records');
$saved=importProgramCsv($pdo,$model,1);
uploadCheck(count($saved['requirements'])===1 && count($saved['placements'])===2 && count($saved['courses'])===1,'import creates a standard editable program and builder');
uploadCheck($pdo->query('SELECT * FROM courses')->fetchAll()===$before,'existing course titles, scheduling and descriptions are never overwritten');
uploadCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_program_course_layout')->fetchColumn()===1,'shared concrete-course layout is saved');
$duplicate=array_replace($model,['name'=>'csv test','degreeType'=>'Bachelor of Arts']);
uploadReject(fn()=>programCsvPreview($pdo,$duplicate),'same name and year rejected across degree types',DuplicateDegreeProgramException::class);
uploadReject(fn()=>importProgramCsv($pdo,$duplicate,1),'duplicate rejected at save, not only preview',DuplicateDegreeProgramException::class);
uploadCheck(importProgramCsv($pdo,array_replace($model,['year'=>'2027']),1)['year']==='2027','different catalog year may be imported');
$pdo->exec("CREATE TRIGGER fail_csv_layout BEFORE INSERT ON degree_program_course_layout BEGIN SELECT RAISE(ABORT,'forced layout failure'); END;");
uploadReject(fn()=>importProgramCsv($pdo,array_replace($model,['name'=>'Rollback Test']),1),'database failure is reported',PDOException::class);
uploadCheck((int)$pdo->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn()===2 && (int)$pdo->query('SELECT COUNT(*) FROM degree_program_builder')->fetchColumn()===2 && (int)$pdo->query('SELECT COUNT(*) FROM degree_program_courses')->fetchColumn()===2,'database failure rolls back program, links and builder');
$pdo->exec('DROP TRIGGER fail_csv_layout');
foreach (['empty'=>'','header only'=>implode(',',PROGRAM_CSV_COLUMNS),'wrong header'=>str_replace('row_type','row_kind',$csv),'extra column'=>str_replace('course,CSE 115','course,extra,CSE 115',$csv),'unclosed quote'=>$csv.'"broken','binary'=>"PK\0ZIP",'too large'=>str_repeat('x',PROGRAM_CSV_MAX_BYTES+1),'invalid UTF-8'=>"\xff".$csv] as $label=>$bad) uploadReject(fn()=>programCsvRecords($bad),'rejects '.$label);
uploadCheck(count(programCsvRecords("\xEF\xBB\xBF".str_replace("\n","\r\n",$csv)))===2,'UTF-8 BOM and Windows line endings are accepted');
$invalids=[
 'unknown course'=>str_replace('CSE 115','CSE 999',$csv),
 'incomplete course code'=>str_replace('CSE 115','115',$csv),
 'duplicate course'=>$csv."course,cse115,,,,,,,2,Fall\n",
 'invalid row type'=>str_replace('course,CSE','other,CSE',$csv),
 'invalid year'=>str_replace(',1,Fall',',5,Fall',$csv),
 'partial placement'=>str_replace(',1,Fall',',,Fall',$csv),
 'invalid semester'=>str_replace(',1,Fall',',1,Summer',$csv),
 'invalid credits'=>str_replace(',4,4,2,Spring',',5,4,2,Spring',$csv),
 'invalid exclusions'=>str_replace('MTH 141,4,4','CSE 115,4,4',$csv),
 'empty eligible list'=>str_replace('CSE 116;MTH 141','',$csv),
 'duplicate requirement'=>$csv.explode("\n",trim($csv))[2]."\n",
];
foreach ($invalids as $label=>$bad) uploadReject(fn()=>programCsvModel($pdo,$meta,programCsvRecords($bad)),'rejects '.$label);
uploadReject(fn()=>programCsvRecords($csv.str_repeat("course,CSE 115,,,,,,,1,Fall\n",199)),'rejects more than 200 rows');
uploadCheck(count(programCsvModel($pdo,$meta,programCsvRecords(str_replace(',1,Fall',',,',$csv)))['placements'])===1,'unplaced rows stay unplaced');
exit($failures?1:0);
