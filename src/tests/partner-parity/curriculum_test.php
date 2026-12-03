<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/curriculum.php';
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
require_once __DIR__.'/../../backend/features/school-runtime/curriculum_readiness.php';
require_once __DIR__.'/../../backend/features/student-flowsheet/student_flowsheet.php';
require_once __DIR__.'/../../backend/features/degree-programs/publishing.php';
$file=tempnam(sys_get_temp_dir(),'school-degree-');
register_shutdown_function(static function()use($file){if(is_file($file))unlink($file);});
$raw=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$raw->exec("CREATE TABLE flow_partner_schools(school_key TEXT PRIMARY KEY,table_prefix TEXT,active INT);INSERT INTO flow_partner_schools VALUES('buffalo-state','flow_bfs_',1); CREATE TABLE degree_programs(program_id INT,program_name TEXT);INSERT INTO degree_programs VALUES(1,'UB original program'); CREATE TABLE flow_bing_degree_programs(program_id INT,program_name TEXT);INSERT INTO flow_bing_degree_programs VALUES(1,'Binghamton original program');");
$p=new SchoolScopedPDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC],'buffalo-state');
$p->exec("PRAGMA foreign_keys=ON;
CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT);INSERT INTO users VALUES(1,'advisor'),(2,'student');
CREATE TABLE school_runtime_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT);INSERT INTO school_runtime_settings VALUES('school_key','buffalo-state');
CREATE TABLE courses(course_id INTEGER PRIMARY KEY AUTOINCREMENT,course_code TEXT UNIQUE,title TEXT,credits INT,professor TEXT,meeting_time TEXT,location TEXT,description TEXT,created_by INT REFERENCES users(id));
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INT,created_by INT REFERENCES users(id),status TEXT DEFAULT 'draft',published_at TEXT);
CREATE TABLE degree_program_courses(program_id INT REFERENCES degree_programs(program_id),course_id INT REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_builder(program_id INT PRIMARY KEY REFERENCES degree_programs(program_id),definition_json TEXT);
CREATE TABLE degree_program_course_layout(program_id INT,course_id INT,year_number INT,semester TEXT,FOREIGN KEY(program_id,course_id) REFERENCES degree_program_courses(program_id,course_id));
CREATE TABLE degree_program_admission_versions(program_id INT REFERENCES degree_programs(program_id),admission_term TEXT,definition_json TEXT);
CREATE TABLE course_requisite_rules(course_id INT PRIMARY KEY REFERENCES courses(course_id),definition_json TEXT);
CREATE TABLE school_curriculum_sources(program_id INT PRIMARY KEY REFERENCES degree_programs(program_id),source_url TEXT,source_edition TEXT,review_status TEXT,bundle_json TEXT);");
$bundle=['school'=>'buffalo-state','catalogYear'=>2026,'programName'=>'Parity Test Program','degreeType'=>'Bachelor of Arts','sourceUrl'=>'https://undergraduate.catalog.buffalostate.edu/programs','sourceEdition'=>'Test-only fixture; not an official curriculum','courses'=>[
 ['courseCode'=>'MAT 161','title'=>'Calculus I','credits'=>'4','required'=>true],
 ['courseCode'=>'MAT 202','title'=>'Introduction to Linear Algebra','credits'=>'3','required'=>false],
],'requirements'=>[['key'=>'elective','name'=>'Test elective','includedCourseCodes'=>['MAT 202'],'creditMinimum'=>3,'creditMaximum'=>3]],'placements'=>[['courseCode'=>'MAT 161','yearNumber'=>1,'semester'=>'Fall','source'=>'suggested'],['requirementKey'=>'elective','yearNumber'=>2,'semester'=>'Spring','source'=>'suggested']]];
$n=0;function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
function reject(callable $fn,string $why):void{try{$fn();}catch(InvalidArgumentException|DomainException|DuplicateDegreeProgramException $e){ok(true,$why);return;}throw new RuntimeException($why);}
$bad=$bundle;$bad['requirements'][0]['includedCourseCodes']=['MAT 999'];reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bad,1),'Unknown requirement rejected');
ok((int)$p->query('SELECT COUNT(*) FROM courses')->fetchColumn()===0,'Requirement error rolls back course inserts');
$bad=$bundle;$bad['courses'][0]['title']=null;reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bad,1),'Missing source title rejected without fabrication');
reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bundle,2),'Student cannot import curriculum');
$bad=$bundle;$bad['school']='binghamton';reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bad,1),'Cross-school curriculum rejected');
$before=(int)$p->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn();
$dry=importSchoolCurriculumBundle($p,'buffalo-state',$bundle,1,false);
ok($dry['status']==='validated' && (int)$p->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn()===$before,'Dry-run performs full validation and rolls back all saved records');
$r=importSchoolCurriculumBundle($p,'buffalo-state',$bundle,1);
ok($r['courses']===2&&$r['requirements']===1&&$r['placements']===2,'Full course and requirement model imported');
ok($p->query('SELECT status FROM degree_programs')->fetchColumn()==='draft','Import never silently publishes');
ok((int)$p->query('SELECT COUNT(*) FROM degree_program_admission_versions')->fetchColumn()===2,'Both admission templates saved');
ok((int)$p->query('SELECT COUNT(*) FROM degree_program_course_layout')->fetchColumn()===1,'Concrete semester layout saved alongside requirement placement');
ok($p->query('SELECT review_status FROM school_curriculum_sources')->fetchColumn()==='unverified','Source review status preserved');
reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bundle,1),'Existing program cannot be overwritten');
$p->exec("UPDATE courses SET title='Advisor edited title' WHERE course_code='MAT 161'");$bundle['programName']='Another Test Degree';
importSchoolCurriculumBundle($p,'buffalo-state',$bundle,1);
ok($p->query("SELECT title FROM courses WHERE course_code='MAT 161'")->fetchColumn()==='Advisor edited title','Another import preserves shared catalog edits');
$full=getDegreeProgram($p,$r['programId']);
ok(count($full['courses'])===1&&$full['courses'][0]['courseCode']==='MAT 161','Existing editor reads linked required courses');
ok(count($full['requirements'])===1&&count($full['placements'])===2,'Existing editor reads full builder and semester placements');
$groups=programRequirementGroups($p,$full);
ok(count($groups[0]['eligibleCourses'])===1&&$groups[0]['eligibleCourses'][0]['courseCode']==='MAT 202','Requirement alternatives resolve from school catalog');
$p->prepare('UPDATE courses SET description=?,location=? WHERE course_code=?')->execute(['Updated school description','Room 204','MAT 161']);
$full=getDegreeProgram($p,$r['programId']);
ok($full['courses'][0]['description']==='Updated school description'&&$full['courses'][0]['location']==='Room 204','Catalog edits appear in program without copying course records');
ok($raw->query('SELECT program_name FROM degree_programs')->fetchColumn()==='UB original program','UB program unchanged');
ok($raw->query('SELECT program_name FROM flow_bing_degree_programs')->fetchColumn()==='Binghamton original program','Other school program unchanged');
try{flowsheetPublishedTemplate($p,$r['programId'],'Fall');throw new RuntimeException('Draft was visible');}catch(DegreeProgramNotFoundException $e){ok(true,'Unpublished draft is not served as a student curriculum');}
$readiness=schoolCurriculumReadiness($p,'buffalo-state',$r['programId']);
ok($readiness['ready']&&!empty($readiness['warnings']),'Optional missing descriptions remain visible warnings and editable');
$p->exec("UPDATE courses SET title='' WHERE course_code='MAT 202'");
ok(!schoolCurriculumReadiness($p,'buffalo-state',$r['programId'])['ready'],'A missing required course title still blocks publication readiness');
$p->exec("UPDATE courses SET title='Test elective' WHERE course_code='MAT 202'");
$p->exec("UPDATE courses SET description='Test-only course description' WHERE description='' OR description IS NULL");
ok(schoolCurriculumReadiness($p,'buffalo-state',$r['programId'])['ready'],'Saved full model passes structural readiness');
$published=publishDraftProgram($p,$r['programId']);
ok($published['status']==='published','Shared publishing operation publishes school curriculum');
foreach(['Fall','Spring'] as $term){
 $template=flowsheetPublishedTemplate($p,$r['programId'],$term);
 ok(count($template['courses'])===1&&$template['courses'][0]['course_code']==='MAT 161','Student '.$term.' template receives published required course');
 ok(count($template['requirements'])===1,'Student '.$term.' template receives requirement model');
}
$variable=$bundle;$variable['programName']='Variable Credit Fixture';$variable['courses'][0]['courseCode']='TST 303';$variable['courses'][0]['credits']='0';$variable['courses'][0]['creditMinimum']=0;$variable['courses'][0]['creditMaximum']=3;$variable['courses'][0]['rule']=['allOf'=>[],'reviewNotes'=>'Not approved by an advisor.'];$variable['placements'][0]['courseCode']='TST 303';
importSchoolCurriculumBundle($p,'buffalo-state',$variable,1);
ok((float)$p->query("SELECT credits FROM courses WHERE course_code='TST 303'")->fetchColumn()===0.0,'Sourced zero-credit lower bound is preserved instead of fabricated');
ok(loadCourseRequisiteRules($p)['rules']['TST 303']['status']==='unverified','Import does not falsely approve prerequisite rules');
$bad=$variable;$bad['programName']='Invalid Zero Fixture';unset($bad['courses'][0]['creditMaximum']);reject(fn()=>importSchoolCurriculumBundle($p,'buffalo-state',$bad,1),'Zero without a documented variable range is rejected');

$systemBundle=$bundle;$systemBundle['programName']='CLI import without fake advisor';$before=(int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn();$system=importSchoolCurriculumBundle($p,'buffalo-state',$systemBundle,null);
ok($p->query('SELECT created_by FROM degree_programs WHERE program_id='.(int)$system['programId'])->fetchColumn()===null && (int)$p->query('SELECT COUNT(*) FROM users')->fetchColumn()===$before,'CLI seed import stores null ownership instead of creating an unapproved advisor');
echo "$n curriculum checks passed\n";
