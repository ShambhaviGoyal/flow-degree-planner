<?php
// Run only against a disposable localhost flow_profile_validation_<hex> database.
$dsn=getenv('FLOW_PROFILE_TEST_DSN');
if(!$dsn){echo "SKIP: set FLOW_PROFILE_TEST_DSN to a disposable localhost profile test database.\n";exit;}
if(!preg_match('/\Amysql:host=127\.0\.0\.1;port=[0-9]+;dbname=flow_profile_validation_[a-f0-9]{8};charset=utf8mb4\z/D',$dsn))throw new RuntimeException('Use a disposable localhost profile database.');
require_once __DIR__.'/../backend/features/advisor-profile/profile.php';
require_once __DIR__.'/../backend/features/student-profile/experience.php';
$p=new PDO($dsn,'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$checks=0;$ok=function($v,$why)use(&$checks){if(!$v)throw new RuntimeException($why);$checks++;echo "PASS $why\n";};
$p->exec("INSERT INTO users(id,email,password_hash,role) VALUES(1,'one@buffalo.edu','test-only','student'),(2,'two@buffalo.edu','test-only','student'),(10,'advisor@buffalo.edu','test-only','advisor'),(11,'other@buffalo.edu','test-only','advisor');
INSERT INTO students(student_id,user_id,first_name,last_name,email,class_year,expected_graduation_term) VALUES(101,1,'Alex','Morgan','one@buffalo.edu','Junior','Spring 2028'),(102,2,'Other','Student','two@buffalo.edu','Junior','Spring 2028');
INSERT INTO student_programs(student_id,program_type,program_name,catalog_year,status) VALUES(101,'Major','Business Administration','2026','Active'),(102,'Major','Mathematics','2026','Active');
INSERT INTO advisor_profiles(user_id,first_name,last_name,department,office_number) VALUES(10,'Emily','Chen','School of Management','204'),(11,'Other','Advisor','Other department','300');
INSERT INTO student_advisor_relationships(student_id,advisor_user_id) VALUES(101,10),(102,11);
INSERT INTO courses(course_id,course_code,title,credits,description) VALUES(1,'MAT 161','Calculus I',4,'Functions and introductory calculus'),(2,'ECO 182','Microeconomics',4,'Microeconomic principles');
INSERT INTO student_degree_plan(student_id,course_id,term,year,status) VALUES(101,1,'Fall',2026,'in-progress'),(102,2,'Fall',2026,'in-progress');
INSERT INTO interest_groups(group_id,group_name,interest_name,created_by_student_id) VALUES(1,'Data Analytics Society','Analytics',101),(2,'Another student group','Other',102);
INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(1,101,'admin'),(2,102,'admin');
INSERT INTO student_profile_extensions(student_id,revision,backup_email,education_json) VALUES(101,0,'backup@example.com','[]');");
// Recreate the pre-extension profile columns, preserving existing identity rows.
$p->exec('ALTER TABLE student_profile_extensions DROP COLUMN resume_filename,DROP COLUMN resume_data,DROP COLUMN resume_uploaded_at,DROP COLUMN internships_json');
$p->exec('ALTER TABLE advisor_profiles DROP COLUMN about_me,DROP COLUMN interests_json,DROP COLUMN inspiration_message,DROP COLUMN inspiration_published_at,DROP COLUMN profile_revision');
$p->exec('CREATE TABLE flow_bfs_student_profile_extensions LIKE student_profile_extensions');
$p->exec('CREATE TABLE flow_bfs_advisor_profiles LIKE advisor_profiles');
$before=(int)$p->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn();
foreach(['student-profile-experience','advisor-profile-extensions'] as $name){
 $script=__DIR__.'/../scripts/apply-'.$name.'.php';
 foreach([false,true,true] as $apply){
  $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).($apply?' --apply':'');$lines=[];exec($command,$lines,$status);$result=json_decode(implode("\n",$lines),true);
  $ok($status===0&&!empty($result['success']),'migration check/apply/repeat '.$name);
  if(!$apply)$ok(count($result['columns'])>0,'dry run identifies missing fields');
 }
}
$after=(int)$p->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn();
$ok($before===$after,'profile migration creates no new tables');
$ok($p->query('SELECT first_name FROM students WHERE student_id=101')->fetchColumn()==='Alex','student identity preserved');
$ok($p->query('SELECT department FROM advisor_profiles WHERE user_id=10')->fetchColumn()==='School of Management','existing advisor information preserved');
$ok($p->query('SELECT backup_email FROM student_profile_extensions WHERE student_id=101')->fetchColumn()==='backup@example.com','existing extended profile fields preserved');
$x=readStudentExperience($p,101);$ok(count($x['experience']['currentClasses'])===1&&$x['experience']['currentClasses'][0]['code']==='MAT 161','MySQL current classes are own in-progress records');
$ok(count($x['experience']['joinedGroups'])===1,'MySQL groups are actual memberships');
$x=saveAdvisorAccountProfile($p,10,0,'save_profile',['aboutMe'=>'I help students plan.','interests'=>['Analytics','Careers']]);
$ok($x['revision']===1,'MySQL profile transaction saves');
$x=saveAdvisorAccountProfile($p,10,1,'publish_message',['message'=>'Your progress matters.']);
$ok(profileAssignedAdvisor($p,101)['inspiration']['message']==='Your progress matters.','MySQL assigned student sees published encouragement');
$ok(profileAssignedAdvisor($p,102)['inspiration']===null,'other advisor student does not inherit message');
$x=saveStudentExperience($p,101,0,'save_internships',[['company'=>'Example','role'=>'Intern','start'=>'2025-06','end'=>'2025-08','description'=>'Reporting']]);
$ok($x['revision']===1&&count($x['experience']['internships'])===1,'MySQL internship JSON saved');
try{saveStudentExperience($p,101,0,'remove_resume');throw new LogicException('stale accepted');}catch(StudentProfileConflict $e){$ok(true,'MySQL stale revision rejects lost update');}
$ok(readStudentExperience($p,101)['revision']===1,'MySQL failed write rolled back');
echo "$checks MySQL profile/migration checks passed\n";
