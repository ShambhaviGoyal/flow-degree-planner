<?php
require (getenv('DEGREE_PROGRAM_FEATURE') ?: __DIR__.'/../backend/features/degree-programs/degree_programs.php');
function requisiteCheck($value,$label) {if (!$value) throw new RuntimeException($label);echo "[PASS] $label\n";}
$rules=json_decode(file_get_contents(__DIR__.'/fixtures/accounting_requisite_rules.json'),true);
$catalog=[];
foreach (array_keys($rules) as $i=>$code) $catalog[]=['id'=>$i+1,'courseCode'=>$code,'credits'=>3];
$id=fn($code)=>array_values(array_filter($catalog,fn($c)=>$c['courseCode']===$code))[0]['id'];
$placed=fn($code,$year,$sem)=>['itemId'=>'course-'.$id($code),'yearNumber'=>$year,'semester'=>$sem];
$program=['courses'=>$catalog,'requirements'=>[],'placements'=>[$placed('MGA 301',1,'Fall')]];
$report=evaluateProgramRequisites($program,$catalog,$rules);
requisiteCheck(count($report[0]['messages'])===3,'advanced freshman course warns about both prerequisites and its concurrent pair');
$program['placements']=[$placed('MGA 201',1,'Fall'),$placed('MGA 202',1,'Spring'),$placed('MGQ 201',1,'Fall'),$placed('MGA 301',2,'Fall'),$placed('MGA 311',2,'Fall'),$placed('MGS 351',2,'Fall')];
$report=evaluateProgramRequisites($program,$catalog,$rules);
$find=function($code) use (&$report) {return array_values(array_filter($report,fn($r)=>$r['courseCode']===$code))[0];};
requisiteCheck(!$find('MGA 301')['messages'] && !$find('MGA 311')['messages'],'earlier prerequisites plus exact concurrent pair satisfy sequence rules');
$program['placements'][4]=$placed('MGA 311',1,'Spring');
$report=evaluateProgramRequisites($program,$catalog,$rules);
requisiteCheck((bool)$find('MGA 301')['messages'],'a corequisite in an earlier semester does not satisfy same-semester registration');
$program['placements']=[$placed('MGE 302',2,'Fall'),$placed('ECO 181',1,'Fall'),$placed('MGQ 201',1,'Fall'),['itemId'=>'course-999','yearNumber'=>1,'semester'=>'Fall']];
// Alternative need not have a database row to remain visible as a missing option.
$catalog[]=['id'=>999,'courseCode'=>'MTH 141','credits'=>4];
$program['placements'][3]=['itemId'=>'course-999','yearNumber'=>1,'semester'=>'Fall'];
$program['placements'][]=$placed('MGG 150',2,'Fall');
$report=evaluateProgramRequisites($program,$catalog,$rules);
requisiteCheck(!$find('MGE 302')['messages'],'OR alternative and completion-or-concurrent registration are supported');
$program['placements']=[$placed('MGF 401',1,'Fall')];
$program['requirements']=[['id'=>'requirement-prior','name'=>'Prior choice','courseIds'=>[$id('MGF 301')],'excludedCourseIds'=>[]]];
$program['placements'][]=['itemId'=>'requirement-prior','yearNumber'=>1,'semester'=>'Fall'];
$report=evaluateProgramRequisites($program,$catalog,$rules);
requisiteCheck(count($find('MGF 401')['messages'])===2,'unfilled requirement does not satisfy direct course prerequisites');
$program['requirements'][0]['courseIds']=[$id('MGF 401'),$id('PSY 101')];
$program['requirements'][0]['excludedCourseIds']=[$id('MGF 401')];
$report=evaluateProgramRequisites($program,$catalog,$rules);
requisiteCheck(!$find('Prior choice')['messages'],'excluded options are not validated as possible requirement choices');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
requisiteCheck(loadCourseRequisiteRules($pdo)['available']===false,'missing migration is explicitly reported, not silently passed');
$pdo->exec('CREATE TABLE course_requisite_rules(course_code TEXT PRIMARY KEY,definition_json TEXT)');
$insert=$pdo->prepare('INSERT INTO course_requisite_rules VALUES (?,?)');
foreach($rules as $code=>$rule)$insert->execute([$code,json_encode($rule)]);
requisiteCheck(count(loadCourseRequisiteRules($pdo)['rules'])===39,'all reviewed catalog entries load from database');
$pdo->exec('CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits INTEGER,professor TEXT,meeting_time TEXT,location TEXT,description TEXT);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INTEGER,created_by INTEGER);
CREATE TABLE degree_program_courses(program_id INTEGER,course_id INTEGER,PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY,definition_json TEXT);
CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,year_number INTEGER,semester TEXT);');
$pdo->prepare('INSERT INTO courses VALUES(1,?,?,3,"","","","")')->execute(['MGA 301','Intermediate Accounting']);
$saved=saveDegreeProgram($pdo,['name'=>'Requisite test','degreeType'=>'Bachelor of Science','year'=>'2026','courseIds'=>[1],'requirements'=>[],'placements'=>[['itemId'=>'course-1','yearNumber'=>1,'semester'=>'Fall']], 'requisiteReport'=>['available'=>true,'warnings'=>[]]],1);
requisiteCheck(count($saved['requisiteReport']['warnings'][0]['messages'])===5 && str_contains(implode(' ', $saved['requisiteReport']['warnings'][0]['messages']), 'at least B'),'save independently recomputes server warnings; client-supplied pass is ignored');
requisiteCheck(getDegreeProgram($pdo,$saved['id'])['placements']===$saved['placements'],'incomplete plans remain saved drafts with authoritative warnings');

$creditCatalog=[['id'=>1,'courseCode'=>'EARLY 100','credits'=>25],['id'=>2,'courseCode'=>'CHOICE 100','credits'=>3],['id'=>3,'courseCode'=>'CHOICE 200','credits'=>5],['id'=>4,'courseCode'=>'TARGET 200','credits'=>3]];
$creditRules=['TARGET 200'=>['allOf'=>[],'minimumCredits'=>30]];
$creditProgram=['courses'=>$creditCatalog,'requirements'=>[
 ['id'=>'requirement-a','name'=>'A','courseIds'=>[2,3],'excludedCourseIds'=>[]],
 ['id'=>'requirement-b','name'=>'B','courseIds'=>[3],'excludedCourseIds'=>[],'creditMinimum'=>3,'creditMaximum'=>5]
],'placements'=>[
 ['itemId'=>'course-1','yearNumber'=>1,'semester'=>'Fall'],
 ['itemId'=>'requirement-a','yearNumber'=>1,'semester'=>'Spring'],
 ['itemId'=>'requirement-b','yearNumber'=>1,'semester'=>'Spring'],
 ['itemId'=>'course-4','yearNumber'=>2,'semester'=>'Fall']
]];
$targetMessages=function($p,$rules) use ($creditCatalog) {
 foreach(evaluateProgramRequisites($p,$creditCatalog,$rules) as $report) if ($report['courseCode']==='TARGET 200') return $report['messages'];
 return [];
};
requisiteCheck(!$targetMessages($creditProgram,$creditRules),'25 concrete plus two minimum 3-credit requirements meets 30 prior planned credits');
$creditProgram['placements'][2]['yearNumber']=2;
$creditProgram['placements'][2]['semester']='Fall';
requisiteCheck(count($targetMessages($creditProgram,$creditRules))===1,'same-semester requirement credits do not count as prior credits');
$creditProgram['placements'][2]['yearNumber']=1;
$creditProgram['placements'][2]['semester']='Spring';
$creditRules['TARGET 200']['allOf']=[['anyOf'=>['CHOICE 100'],'timing'=>'before']];
requisiteCheck(count($targetMessages($creditProgram,$creditRules))===1,'planned credits do not satisfy a named course prerequisite');
$optionReports=evaluateProgramRequisites($creditProgram,$creditCatalog,$creditRules);
foreach ($optionReports as $optionReport) if (str_starts_with($optionReport['itemId'],'requirement-')) requisiteCheck($optionReport['messages']===[],'unselected requirement options do not emit prerequisite warnings');
