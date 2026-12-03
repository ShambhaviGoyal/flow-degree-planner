<?php
require __DIR__.'/../backend/features/student-profile/profile.php';
$failures=0;
function profileCheck(bool $ok,string $label):void {global $failures;echo ($ok?'[PASS] ':'[FAIL] ').$label."\n";$failures+=!$ok;}
function profileReject(callable $call,string $label,string $type=InvalidArgumentException::class):void {try{$call();profileCheck(false,$label);}catch(Throwable $e){profileCheck($e instanceof $type,$label);}}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE students(student_id INTEGER PRIMARY KEY,user_id INTEGER,email TEXT,university_id TEXT,first_name TEXT,last_name TEXT,preferred_name TEXT,class_year TEXT,expected_graduation_term TEXT,profile_summary TEXT,career_goals TEXT,additional_comments TEXT);
INSERT INTO students VALUES(7,1,"student@buffalo.edu","10000001","Alex","Student",NULL,"Junior","Spring 2028","Original summary","Consulting","Original comments"),(8,2,"other@buffalo.edu","10000002","Other","Student",NULL,"Senior","Spring 2027","Private summary","Other goal","Private comments");
CREATE TABLE student_programs(program_id INTEGER PRIMARY KEY,student_id INTEGER,program_type TEXT,program_name TEXT,department TEXT,catalog_year TEXT,status TEXT);
INSERT INTO student_programs VALUES(11,7,"Major","Accounting BS",NULL,"2026","Active"),(12,7,"Minor","Entrepreneurship",NULL,"2026","Active"),(13,8,"Major","Computer Science BS",NULL,"2026","Active");
CREATE TABLE student_interests(student_id INTEGER,interest_name TEXT);INSERT INTO student_interests VALUES(7,"Market research"),(8,"Private interest");
CREATE TABLE student_career_tags(student_id INTEGER,tag_name TEXT);INSERT INTO student_career_tags VALUES(7,"Consulting");
CREATE TABLE student_profile_extensions(student_id INTEGER PRIMARY KEY REFERENCES students(student_id),backup_email TEXT,started_at TEXT,graduation_date TEXT,career_details TEXT,education_json TEXT,photo_mime TEXT,photo_data BLOB,revision INTEGER DEFAULT 0);
CREATE TABLE student_degree_plan(student_id INTEGER,course_id INTEGER,status TEXT,grade TEXT);INSERT INTO student_degree_plan VALUES(7,54,"completed","A");
CREATE TABLE student_flowsheet_snapshots(student_id INTEGER,program_id INTEGER,snapshot_json TEXT);INSERT INTO student_flowsheet_snapshots VALUES(7,15,"saved snapshot");');
profileCheck(profileStudentId($pdo,1,'student@buffalo.edu')===7,'session identity resolves own student');
profileCheck(profileStudentId($pdo,999,'other@buffalo.edu')===null,'cannot claim another account through matching email');
$original=readStudentProfile($pdo,7);$draft=array_replace($original,['backupEmail'=>'alex.backup@example.com','firstName'=>'Hailey','preferredName'=>'H','summary'=>'Updated profile summary','careerGoal'=>'Explore analytics','careerDetails'=>'Talk with my advisor','comments'=>'Updated comments','startedAt'=>'2024-08-26','graduationDate'=>'2028-05-20','previousEducation'=>[['type'=>'AP','institution'=>'Sample High School','course'=>'AP Calculus AB','credits'=>'4','result'=>'5','notes'=>'Self-reported history']],'interests'=>['Analytics','analytics','Research'],'careerTags'=>['Consulting','Data']]);
$data=validateProfileUpdate($draft);profileCheck(count($data['interests'])===2,'duplicate interests are normalized');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6nWQAAAAASUVORK5CYII=');$photo=validateProfilePhoto($png);
profileCheck($photo['mime']==='image/png','valid PNG is recognized by contents');
$saved=saveStudentProfile($pdo,7,$data,$photo);
profileCheck($saved['studentName']==='H Student'&&$saved['revision']===1&&$saved['summary']==='Updated profile summary','profile update persists names and existing fields');
profileCheck($saved['startedAt']==='2024-08-26'&&$saved['graduationDate']==='2028-05-20'&&$saved['previousEducation'][0]['course']==='AP Calculus AB','dates and previous education survive reload');
profileCheck($saved['photoUrl']!==null&&profileExtension($pdo,7)['photo_data']===$png,'picture is stored privately without an upload directory');
profileCheck($saved['email']===$original['email']&&$saved['universityId']===$original['universityId'],'login email and UBID stay unchanged');
foreach(['ubit'=>'someoneelse','universityId'=>'99999999','email'=>'someoneelse@buffalo.edu'] as $key=>$value){$tampered=validateProfileUpdate(array_replace($saved,[$key=>$value]));profileReject(fn()=>saveStudentProfile($pdo,7,$tampered),'student cannot change '.$key);}
profileCheck(readStudentProfile($pdo,7)['ubit']==='student','UBIT remains derived from the saved university email');
profileCheck($saved['backupEmail']==='alex.backup@example.com','backup email persists');
profileReject(fn()=>validateProfileUpdate(array_replace($saved,['backupEmail'=>'invalid-email'])),'invalid backup email rejected');
profileCheck($saved['programs']===$original['programs'],'student academic program records remain unchanged');
profileCheck(readStudentProfile($pdo,8)['summary']==='Private summary','another student profile is untouched');
profileCheck($pdo->query('SELECT grade FROM student_degree_plan')->fetchColumn()==='A'&&$pdo->query('SELECT snapshot_json FROM student_flowsheet_snapshots')->fetchColumn()==='saved snapshot','education history never grants credit or modifies saved grades and snapshots');
profileReject(fn()=>saveStudentProfile($pdo,7,$data),'stale tab update rejected',StudentProfileConflict::class);
foreach(['name'=>['firstName'=>''],'invalid date'=>['startedAt'=>'2024-02-30'],'date order'=>['startedAt'=>'2029-01-01'],'graduation year mismatch'=>['graduationDate'=>'2027-05-20'],'invalid class'=>['classYear'=>'Invalid'],'bad revision'=>['revision'=>'1'],'oversized comments'=>['comments'=>str_repeat('x',10001)],'invalid education credits'=>['previousEducation'=>[['type'=>'AP','institution'=>'School','credits'=>'-1']]],'missing institution'=>['previousEducation'=>[['type'=>'Transfer','institution'=>'']]],'invalid education type'=>['previousEducation'=>[['type'=>'Other','institution'=>'School']]]] as $label=>$change)profileReject(fn()=>validateProfileUpdate(array_replace($saved,$change)),'rejects '.$label);
foreach(['major rename'=>function($p){$p[0]['name']='Computer Science BS';return $p;},'program removal'=>fn($p)=>array_slice($p,1),'program status'=>function($p){$p[0]['status']='Inactive';return $p;},'foreign program ID'=>function($p){$p[0]['id']=13;return $p;}] as $label=>$modify){$tampered=validateProfileUpdate(array_replace($saved,['programs'=>$modify($saved['programs'])]));profileReject(fn()=>saveStudentProfile($pdo,7,$tampered),'student cannot change '.$label);}
profileCheck(profilePrograms($pdo,7)===$original['programs'],'tampered requests leave major and minor unchanged');
profileReject(fn()=>validateProfilePhoto('<svg onload="alert(1)"></svg>'),'rejects SVG and executable markup');
profileReject(fn()=>validateProfilePhoto('not an image'),'rejects fake image contents');
profileReject(fn()=>validateProfilePhoto(str_repeat('x',STUDENT_PHOTO_LIMIT+1)),'rejects oversized image');
$current=readStudentProfile($pdo,7);$current['comments']='Should roll back';$pdo->exec("CREATE TRIGGER fail_profile_interest BEFORE INSERT ON student_interests BEGIN SELECT RAISE(ABORT,'fixture failure'); END;");
profileReject(fn()=>saveStudentProfile($pdo,7,validateProfileUpdate($current)),'database failure is reported',PDOException::class);
profileCheck(readStudentProfile($pdo,7)['comments']==='Updated comments'&&readStudentProfile($pdo,7)['revision']===1,'failed update rolls back all sections and revision');$pdo->exec('DROP TRIGGER fail_profile_interest');
$clear=readStudentProfile($pdo,7);$clear['backupEmail']='';
$removed=saveStudentProfile($pdo,7,validateProfileUpdate($clear),null,true);profileCheck($removed['photoUrl']===null&&profileExtension($pdo,7)['photo_data']===null,'photo removal persists');
profileCheck($removed['backupEmail']==='','backup email can be removed');
$pdo->exec('DROP TABLE student_profile_extensions');profileCheck(readStudentProfile($pdo,7)['extensionsAvailable']===false,'existing profile stays readable before additive migration');
exit($failures?1:0);
