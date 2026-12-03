<?php
require __DIR__.'/../backend/features/curriculum/curriculum.php';
function checkCurriculum(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "[PASS] $message\n";
}
checkCurriculum(curriculumAccessStatus([])===401,'Anonymous access rejected');
foreach (['student','advisor','admin'] as $role) checkCurriculum(curriculumAccessStatus(['user_id'=>1,'role'=>$role])===null,"Allows $role");
checkCurriculum(curriculumAccessStatus(['user_id'=>1,'role'=>'other'])===403,'Unknown role rejected');
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE courses(course_id INTEGER PRIMARY KEY,course_code TEXT,title TEXT,credits REAL,description TEXT);
CREATE TABLE degree_programs(program_id INTEGER PRIMARY KEY,program_name TEXT,degree_type TEXT,catalog_year INTEGER,status TEXT);
CREATE TABLE degree_program_courses(program_id INTEGER,course_id INTEGER);
CREATE TABLE degree_program_builder(program_id INTEGER,definition_json TEXT);
CREATE TABLE course_requisite_rules(course_id INTEGER,definition_json TEXT);
INSERT INTO degree_programs VALUES(1,"Computing","Bachelor of Science",2026,"published"),(2,"Secret draft","Bachelor of Science",2027,"draft"),(3,"Empty","Bachelor of Arts",2026,"published");
INSERT INTO courses VALUES(1,"CSE 400","Capstone",3.5,"Description"),(2,"CSE 300","Middle",3,NULL),(3,"CSE 200","Foundation",3,NULL),(4,"CSE 100","Intro",3,NULL),(5,"CSE 450","Option",3,NULL),(6,"CSE 499","Excluded option",3,NULL),(7,"ART 100","Unrelated",3,NULL);
INSERT INTO degree_program_courses VALUES(1,1),(2,7);');
$pdo->prepare('INSERT INTO degree_program_builder VALUES(1,?)')->execute([json_encode(['requirements'=>[['id'=>'requirement-choice','name'=>'Elective','description'=>'','courseIds'=>[5,6],'excludedCourseIds'=>[6]]],'placements'=>[]])]);
$insert=$pdo->prepare('INSERT INTO course_requisite_rules VALUES(?,?)');
foreach ([1=>['allOf'=>[['anyOf'=>[['courseId'=>2],['courseCode'=>'EXT 100']],'timing'=>'before','minimumGrade'=>'B'],['anyOf'=>[['courseId'=>5]],'timing'=>'same']]],2=>['allOf'=>[['anyOf'=>[['courseId'=>3]],'timing'=>'before_or_same']]],3=>['allOf'=>[['anyOf'=>[['courseId'=>4]]]]],4=>['allOf'=>[]]] as $id=>$rule) $insert->execute([$id,json_encode($rule)]);
checkCurriculum(count(curriculumPrograms($pdo))===2,'Only published programs listed');
$graph=curriculumGraph($pdo,1);
$nodes=array_column($graph['nodes'],null,'code');
checkCurriculum(count($nodes)===6 && isset($nodes['CSE 100']),'Full recursive prerequisite closure loaded');
checkCurriculum(!isset($nodes['CSE 499']) && !isset($nodes['ART 100']),'Excluded electives and unrelated curricula omitted');
checkCurriculum($nodes['CSE 450']['membership']==='option','Elective choices included');
checkCurriculum($nodes['EXT 100']['course']===null,'Unknown external reference preserved');
checkCurriculum($nodes['CSE 100']['ruleKnown'] && !$nodes['CSE 450']['ruleKnown'],'Explicit empty rule differs from missing data');
checkCurriculum($nodes['CSE 400']['course']['credits']===3.5,'Fractional credits preserved');
checkCurriculum($graph['edges'][0]['alternative'] && $graph['edges'][0]['minimumGrade']==='B' && $graph['edges'][2]['timing']==='same','OR alternatives, grades and corequisites preserved');
checkCurriculum(curriculumGraph($pdo,3)['nodes']===[],'Empty program supported');
foreach ([2,999] as $id) {
    try {curriculumGraph($pdo,$id);throw new RuntimeException('Expected rejection');}
    catch (DegreeProgramNotFoundException $e) {checkCurriculum(true,'Draft or nonexistent program rejected');}
}
$pdo->exec('DELETE FROM course_requisite_rules WHERE course_id=4');
$insert->execute([4,json_encode(['allOf'=>[['anyOf'=>[['courseId'=>1]]]]])]);
checkCurriculum(count(curriculumGraph($pdo,1)['nodes'])===6,'Cycle terminates without losing courses');
foreach (['0','-1','1 OR 1=1',[], '9999999999999999999999'] as $id) {
    try {degreeProgramId($id);throw new RuntimeException('Expected invalid ID');}
    catch (InvalidArgumentException $e) {checkCurriculum(true,'Invalid program ID rejected');}
}
$pdo->exec('DROP TABLE course_requisite_rules');
try {curriculumGraph($pdo,1);throw new LogicException('Expected unavailable data');}
catch (RuntimeException $e) {checkCurriculum(!($e instanceof LogicException),'Missing rule storage fails explicitly');}
