<?php
require __DIR__.'/../backend/features/courses/csv_import.php';
function expectCourse($ok,$message) {if (!$ok) throw new RuntimeException($message);echo "[PASS] $message\n";}
function badCourse(callable $fn) {try {$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('Invalid input accepted');}
function csvText(array $rows): string {$f=fopen('php://temp','r+');fputcsv($f,COURSE_CSV_COLUMNS,',','"','');foreach($rows as $row)fputcsv($f,$row,',','"','');rewind($f);return stream_get_contents($f);}
$rule=['allOf'=>[['anyOf'=>['cse115','MTH 141'],'timing'=>'before','minimumGrade'=>'C']],'minimumCredits'=>30,'minimumGrade'=>'C','reviewNotes'=>'Advisor approval'];
$valid=validateCourseRule($rule,'CSE 116');
expectCourse($valid['allOf'][0]['anyOf']===['CSE 115','MTH 141'],'normalizes alternatives and supports grade/credit requirements');
foreach ([['allOf'=>[['anyOf'=>['CSE 116']]]],['allOf'=>[['anyOf'=>[]]]],['minimumGrade'=>'Z'],['minimumCredits'=>-1],['minimumCredits'=>2.5],['sourceUrl'=>'javascript:alert(1)'],['allOf'=>[['anyOf'=>['CSE 115'],'timing'=>'later']]],['allOf'=>[['anyOf'=>['CSE 115'],'minimumGrade'=>'F']]]] as $bad) badCourse(fn()=>validateCourseRule($bad,'CSE 116'));
expectCourse(true,'rejects self-references, empty alternatives, invalid grades, timing, credits and unsafe source URLs');
$model=courseCsvModel(csvText([['CSE 116','Computer science II','4','Quoted, multiline' . "\n" . 'description',json_encode($rule)],['CSE 115','Computer science I','4','','']]));
expectCourse(count($model)===2 && $model[1]['rule']===null,'parses quoted CSV and preserves rules for blank requirements');
badCourse(fn()=>courseCsvModel(csvText([['CSE 115','Intro','4','','{bad}']])));
badCourse(fn()=>courseCsvModel(csvText([['CSE115','Intro','4','',''],['cse 115','Duplicate','4','','']])));
badCourse(fn()=>courseCsvModel("course_code,title\nCSE 115,Intro\n"));
badCourse(fn()=>courseCsvModel(csvText([['CSE 115','Intro','4','','[]']])));
badCourse(fn()=>courseCsvModel("\"unclosed"));
expectCourse(true,'rejects malformed JSON, duplicate codes, wrong headers and malformed quotes');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON; CREATE TABLE courses(course_id INTEGER PRIMARY KEY AUTOINCREMENT,course_code TEXT UNIQUE,title TEXT,credits INTEGER,description TEXT,professor TEXT,meeting_time TEXT,location TEXT,created_by INTEGER); CREATE TABLE course_requisite_rules(course_id INTEGER PRIMARY KEY REFERENCES courses(course_id) ON DELETE CASCADE,definition_json TEXT);');
importCourseCsv($pdo,$model,7);
$loaded=loadCourseRequisiteRules($pdo)['rules']['CSE 116'];
expectCourse($loaded['allOf'][0]['anyOf']===['CSE 115','MTH 141'] && $loaded['allOf'][0]['minimumGrade']==='C','imports forward references and reloads grade rules');
$raw=json_decode($pdo->query('SELECT definition_json FROM course_requisite_rules')->fetchColumn(),true);
expectCourse(isset($raw['allOf'][0]['anyOf'][0]['courseId']),'persists known prerequisite references by ID');
$pdo->exec("UPDATE courses SET professor='Existing professor' WHERE course_code='CSE 116'");
importCourseCsv($pdo,courseCsvModel(csvText([['CSE 116','Updated title','3','','']])),7);
expectCourse($pdo->query("SELECT professor FROM courses WHERE course_code='CSE 116'")->fetchColumn()==='Existing professor','updating CSV preserves offering details');
expectCourse(loadCourseRequisiteRules($pdo)['rules']['CSE 116']['minimumGrade']==='C','blank rules preserve saved requirements');
$id=(int)$pdo->query("SELECT course_id FROM courses WHERE course_code='CSE 116'")->fetchColumn();
saveCourseRule($pdo,$id,validateCourseRule([],'CSE 116'));
expectCourse(loadCourseRequisiteRules($pdo)['rules']['CSE 116']['allOf']===[],'explicit empty definition removes prerequisites');
$pdo->exec("CREATE TRIGGER reject_bad BEFORE INSERT ON courses WHEN NEW.course_code='CSE 999' BEGIN SELECT RAISE(ABORT,'test rejection'); END");
try {importCourseCsv($pdo,courseCsvModel(csvText([['CSE 200','Must roll back','4','',''],['CSE 999','Rejected','4','','']])),7);throw new RuntimeException('Expected failure');} catch (DuplicateCourseException $e) {}
expectCourse(!$pdo->query("SELECT 1 FROM courses WHERE course_code='CSE 200'")->fetchColumn(),'failed import rolls back earlier rows');
expectCourse(courseAccessStatus([])===401 && courseAccessStatus(['user_id'=>1,'role'=>'student'])===403,'course management remains advisor/admin only');
