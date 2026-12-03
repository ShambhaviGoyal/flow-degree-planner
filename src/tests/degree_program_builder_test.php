<?php
require (getenv('DEGREE_PROGRAM_FEATURE') ?: __DIR__.'/../backend/features/degree-programs/degree_programs.php');
$pdo = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits INTEGER,professor TEXT,meeting_time TEXT,location TEXT,description TEXT);
INSERT INTO courses VALUES(1,"CSE 115","Intro CS",4,"","","",""),(2,"CSE 331","Algorithms",4,"","","",""),(3,"CSE 441","Excluded",3,"","","","");
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY AUTOINCREMENT,program_name TEXT,degree_type TEXT,catalog_year INTEGER,created_by INTEGER);
CREATE TABLE degree_program_courses(program_id INTEGER,course_id INTEGER REFERENCES courses(course_id),PRIMARY KEY(program_id,course_id));
CREATE TABLE degree_program_course_layout(program_id INTEGER,course_id INTEGER,year_number INTEGER,semester TEXT,FOREIGN KEY(program_id,course_id) REFERENCES degree_program_courses(program_id,course_id) ON DELETE CASCADE);
CREATE TABLE degree_program_builder(program_id INTEGER PRIMARY KEY REFERENCES degree_programs(program_id),definition_json TEXT);');
function builderCheck($ok,$label) { if (!$ok) throw new RuntimeException($label); echo "[PASS] $label\n"; }
function builderReject($input,$label) { try { validateDegreeProgram($input); } catch (InvalidArgumentException $e) { builderCheck(true,$label); return; } throw new RuntimeException($label); }
$input=['name'=>'CS','degreeType'=>'Bachelor of Science','year'=>'2026','courseIds'=>[], 'requirements'=>[], 'placements'=>[]];
$empty=saveDegreeProgram($pdo,$input,1);
builderCheck($empty['courses']===[] && $empty['requirements']===[] && $empty['placements']===[],'new program starts empty');
$r=['id'=>'requirement-cse-elective','name'=>'CSE Elective','description'=>'Choose one','courseIds'=>[1,2,3],'excludedCourseIds'=>[3]];
$input['courseIds']=[1]; $input['requirements']=[$r];
$input['placements']=[['itemId'=>'course-1','yearNumber'=>1,'semester'=>'Fall'],['itemId'=>$r['id'],'yearNumber'=>3,'semester'=>'Spring']];
$saved=saveDegreeProgram($pdo,$input,1,$empty['id']);
builderCheck(getDegreeProgram($pdo,$saved['id'])['placements']===$input['placements'],'course and requirement semester placements survive reload');
builderCheck((int)$pdo->query('SELECT year_number FROM degree_program_course_layout')->fetchColumn()===1,'concrete courses also update existing student layout');
$groups=programRequirementGroups($pdo,$saved);
builderCheck(array_column($groups[0]['eligibleCourses'],'id')===[1,2],'explicit inclusions combine; exclusion overrides inclusion');
builderCheck($groups[0]['yearNumber']===3 && $groups[0]['credits']===null,'student requirement has no fixed units and retains its semester');
if (!getenv('DEGREE_PROGRAM_FEATURE')) {
require_once __DIR__.'/../backend/features/student-flowsheet/student_flowsheet.php';
$pdo->exec('CREATE TABLE student_programs(program_id INTEGER,student_id INTEGER,program_name TEXT,catalog_year TEXT,program_type TEXT,status TEXT);
INSERT INTO student_programs VALUES(1,17,"CS","2026","Major","Active");
CREATE TABLE student_course_schedule(student_id INTEGER,course_id INTEGER,term_label TEXT,academic_year INTEGER);
CREATE TABLE advisor_final_grades (student_id INTEGER, course_id INTEGER, credits INTEGER);
CREATE TABLE student_degree_plan(student_id INTEGER,course_id INTEGER,term TEXT,year INTEGER,status TEXT,grade TEXT,comments TEXT);');
$student=getStudentFlowsheet($pdo,17);
builderCheck($student['requirementGroups'][0]['requirementName']==='CSE Elective' && array_column($student['requirementGroups'][0]['eligibleCourses'],'id')===[1,2],'student flowsheet returns advisor-authored requirement details and eligible choices');
}
builderReject(array_replace($input,['placements'=>[$input['placements'][0],$input['placements'][0]]]),'duplicate semester placements rejected');
builderReject(array_replace($input,['placements'=>[['itemId'=>'course-99','yearNumber'=>1,'semester'=>'Fall']]]),'unknown placement rejected');
builderReject(array_replace($input,['placements'=>[['itemId'=>'course-1','yearNumber'=>5,'semester'=>'Fall']]]),'out-of-range year rejected');
builderCheck(!array_key_exists('credits', $saved['requirements'][0]), 'requirements persist without fixed units');

builderReject(array_replace($input,['requirements'=>[array_replace($r,['includedRules'=>[],'courseIds'=>[]])]]),'empty requirement rejected');
builderReject(array_replace($input,['requirements'=>[array_replace($r,['includedRules'=>[],'courseIds'=>[3]])]]),'requirement excluding every included course rejected');
try { saveDegreeProgram($pdo,array_replace($input,['requirements'=>[array_replace($r,['courseIds'=>[999]])]]),1,$saved['id']); throw new RuntimeException('unknown course accepted'); } catch(InvalidArgumentException $e) { builderCheck(true,'requirement references must exist in catalog'); }
builderCheck(getDegreeProgram($pdo,$saved['id'])['requirements'][0]['courseIds']===[1,2,3],'invalid requirement save leaves original intact');
$legacy=$input; unset($legacy['requirements'],$legacy['placements']); $legacy['courseIds']=[];
$preserved=saveDegreeProgram($pdo,$legacy,1,$saved['id']);
builderCheck(count($preserved['requirements'])===1 && count($preserved['placements'])===1,'legacy edits retain requirements and prune removed-course placements');
$pdo->exec("CREATE TRIGGER fail_builder BEFORE INSERT ON degree_program_builder BEGIN SELECT RAISE(ABORT,'forced failure'); END;");
try { saveDegreeProgram($pdo,array_replace($input,['name'=>'Changed']),1,$saved['id']); throw new RuntimeException('forced failure not reported'); } catch(PDOException $e) { builderCheck(true,'database failure reported'); }
builderCheck(getDegreeProgram($pdo,$saved['id'])['name']==='CS' && count(getDegreeProgram($pdo,$saved['id'])['placements'])===1,'builder failure rolls back program, courses, requirements and layout atomically');
$pdo->exec('DROP TRIGGER fail_builder');
$directOnly=saveDegreeProgram($pdo,array_replace($input,['name'=>'Direct courses only','requirements'=>[],'placements'=>[$input['placements'][0]]]),1);
$legacy['name']='Direct courses only';
$cleared=saveDegreeProgram($pdo,$legacy,1,$directOnly['id']);
builderCheck($cleared['placements']===[],'legacy removal of the last direct course also clears its saved placement');

$old = ['requirements'=>[array_replace($r,['courseIds'=>[1],'credits'=>3,'includedRules'=>[['subject'=>'CSE','levels'=>[300,400]]]])],'placements'=>[]];
$converted=normalizeStoredProgramBuilder($pdo,$old);
builderCheck($converted['requirements'][0]['courseIds']===[1,2,3] && !isset($converted['requirements'][0]['credits']) && !isset($converted['requirements'][0]['includedRules']),'existing subject rules convert to explicit loaded catalog courses without fixed units');

$saved=saveDegreeProgram($pdo,['name'=>'Stale placement regression','degreeType'=>'Bachelor of Science','year'=>'2026','courseIds'=>[1],'requirements'=>[$r],'placements'=>[]],1);
$orphaned=['requirements'=>[$r],'placements'=>[
 ['itemId'=>'course-57','yearNumber'=>1,'semester'=>'Spring'],
 ['itemId'=>'course-68','yearNumber'=>1,'semester'=>'Fall'],
 ['itemId'=>'course-1','yearNumber'=>1,'semester'=>'Fall'],
 ['itemId'=>$r['id'],'yearNumber'=>4,'semester'=>'Spring']
]];
$pdo->prepare('UPDATE degree_program_builder SET definition_json=? WHERE program_id=?')->execute([json_encode($orphaned),$saved['id']]);
$loaded=getDegreeProgram($pdo,$saved['id']);
builderCheck(array_column($loaded['placements'],'itemId')===['course-1',$r['id']],'reload prunes orphaned JSON placements while retaining real courses and requirements');
$reloadInput=['name'=>$loaded['name'],'degreeType'=>$loaded['degreeType'],'year'=>$loaded['year'],'courseIds'=>array_column($loaded['courses'],'id'),'requirements'=>$loaded['requirements'],'placements'=>$loaded['placements']];
$repaired=saveDegreeProgram($pdo,$reloadInput,1,$saved['id']);
builderCheck($repaired['placements']===$loaded['placements'],'cleaned program saves successfully');
try { validateProgramBuilder(['placements'=>[$orphaned['placements'][0]]],[]); throw new RuntimeException('Expected stale placement rejection'); }
catch (InvalidArgumentException $e) { builderCheck(str_contains($e->getMessage(),'course-57') && str_contains($e->getMessage(),'no longer'),'unknown placement error identifies the orphan instead of claiming duplication'); }

$rangeInput=array_replace($input,['name'=>'Credit range persistence','requirements'=>[array_replace($r,['creditMinimum'=>3,'creditMaximum'=>5])]]);
$rangeSaved=saveDegreeProgram($pdo,$rangeInput,1);
$rangeLoaded=getDegreeProgram($pdo,$rangeSaved['id']);
builderCheck($rangeLoaded['requirements'][0]['creditMinimum']===3 && $rangeLoaded['requirements'][0]['creditMaximum']===5,'planned requirement range survives database reload');
foreach ([[5,3],[null,3],[3.25,4],[-1,4],[3,31]] as [$minimum,$maximum]) {
 builderReject(array_replace($rangeInput,['requirements'=>[array_replace($r,['creditMinimum'=>$minimum,'creditMaximum'=>$maximum])]]),'invalid planned credit bounds rejected');
}
$pdo->exec('UPDATE courses SET credits=3.5 WHERE course_id=1');
builderCheck(getDegreeProgram($pdo,$rangeSaved['id'])['courses'][0]['credits']===3.5,'degree program API preserves fractional course credits');
