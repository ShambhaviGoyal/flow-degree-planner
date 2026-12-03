<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/provision.php';
function db():PDO{
 $p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $p->exec('PRAGMA foreign_keys=ON;
 CREATE TABLE users(id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT UNIQUE,password_hash TEXT,role TEXT);
 CREATE TABLE students(student_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INT UNIQUE,first_name TEXT,last_name TEXT,preferred_name TEXT,university_id TEXT UNIQUE,email TEXT,password_hash TEXT,class_year TEXT,expected_graduation_term TEXT,profile_summary TEXT,career_goals TEXT,additional_comments TEXT);
 CREATE TABLE advisor_profiles(user_id INT UNIQUE,first_name TEXT,last_name TEXT,department TEXT,office_number TEXT,availability TEXT);
 CREATE TABLE student_profile_extensions(student_id INT PRIMARY KEY,backup_email TEXT);
 CREATE TABLE student_interests(student_id INT,interest_name TEXT);
 CREATE TABLE student_career_tags(student_id INT,tag_name TEXT);
 CREATE TABLE student_programs(student_id INT,program_type TEXT,program_name TEXT,catalog_year TEXT,status TEXT);
 CREATE TABLE degree_programs(program_id INT PRIMARY KEY,program_name TEXT,catalog_year INT,status TEXT);
 CREATE TABLE school_runtime_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT);
 CREATE TABLE school_account_links(registration_id TEXT PRIMARY KEY,user_id INT UNIQUE REFERENCES users(id));');return $p;
}
$n=0;function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
$a=['registration_id'=>str_repeat('a',48),'school_key'=>'buffalo-state','role'=>'student','school_email'=>'student@buffalostate.edu','backup_verified_at'=>1,'affiliation_approved_at'=>1,'password_hash'=>password_hash('ParityTest123!',PASSWORD_DEFAULT),'backup_email'=>'backup@example.com','profile_json'=>json_encode(['firstName'=>'Alex','lastName'=>'Student','classYear'=>'Junior','universityId'=>'S001','graduationSeason'=>'Spring','graduationYear'=>'2028','interests'=>['Research'],'careerInterests'=>['Teaching']])];
$p=db();$p->exec("INSERT INTO degree_programs VALUES(42,'Mathematics',2026,'published');INSERT INTO school_runtime_settings VALUES('default_program_id','42')");
$i=provisionSchoolRuntimeAccount($p,$a,'buffalo-state');
ok($i['user_id']===1&&$i['role']==='student','Provision actual identity');
ok($p->query('SELECT first_name FROM students')->fetchColumn()==='Alex','Profile copied once');
ok($p->query('SELECT program_name FROM student_programs')->fetchColumn()==='Mathematics','School default program mapped by setting');
ok($p->query('SELECT interest_name FROM student_interests')->fetchColumn()==='Research','Interest preserved');
$p->exec("UPDATE students SET first_name='Edited';UPDATE student_programs SET program_name='Advisor Changed Major'");
provisionSchoolRuntimeAccount($p,$a,'buffalo-state');
ok((int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn()===1,'Repeat login is idempotent');
ok($p->query('SELECT first_name FROM students')->fetchColumn()==='Edited','Repeat login preserves edited profile');
ok($p->query('SELECT program_name FROM student_programs')->fetchColumn()==='Advisor Changed Major','Repeat login preserves advisor major change');
$other=db();try{provisionSchoolRuntimeAccount($other,$a,'binghamton');throw new LogicException('Cross-school accepted');}catch(DomainException $e){ok((int)$other->query('SELECT COUNT(*) FROM users')->fetchColumn()===0,'Cross-school login writes nothing');}
$b=$a;$b['registration_id']=str_repeat('b',48);$b['school_email']='other@buffalostate.edu';
try{provisionSchoolRuntimeAccount($p,$b,'buffalo-state');throw new LogicException('Duplicate student ID accepted');}catch(PDOException $e){ok((int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn()===1,'Profile insert failure rolls back orphan user');}
$b=$a;$b['registration_id']=str_repeat('c',48);$b['school_email']='advisor@buffalostate.edu';$b['role']='advisor';
provisionSchoolRuntimeAccount($p,$b,'buffalo-state');ok((int)$p->query('SELECT COUNT(*) FROM advisor_profiles')->fetchColumn()===1,'Advisor profile provisioned');
$b=$a;$b['password_hash']=password_hash('NewPassword123!',PASSWORD_DEFAULT);provisionSchoolRuntimeAccount($p,$b,'buffalo-state');
ok(password_verify('NewPassword123!',$p->query("SELECT password_hash FROM users WHERE id=1")->fetchColumn()),'Central password refresh updates canonical hash');
echo "$n account provisioning checks passed\n";
