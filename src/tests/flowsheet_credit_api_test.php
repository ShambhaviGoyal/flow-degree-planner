<?php
require_once __DIR__.'/../backend/features/student-flowsheet/student_flowsheet.php';
require_once __DIR__.'/fixtures/flowsheet_credit_database.php';
$pdo=flowsheetCreditFixture();
function creditApiCheck($truth,$label) { if(!$truth) throw new RuntimeException($label); echo "PASS $label\n"; }
$first=getStudentFlowsheet($pdo,1);
creditApiCheck($first['academicProgress']['requiredCredits']===120.0 && $first['academicProgress']['earnedCredits']===63.0,'full flowsheet API returns 120 required and 63 completed');
$pdo->exec("INSERT INTO student_degree_plan VALUES(1,31,'Fall',2027,'planned',NULL,'Selected elective'); INSERT INTO student_requirement_choices VALUES(1,1,'requirement-31',31)");
creditApiCheck(getStudentFlowsheet($pdo,1)['academicProgress']===$first['academicProgress'],'selecting and scheduling an elective never adds its credits to the target');
$live=flowsheetPublishedTemplate($pdo,1,'Fall');
v5Snapshot($pdo,1,1,$live);
$pdo->exec('UPDATE courses SET credits=4 WHERE course_id=1');
$after=getStudentFlowsheet($pdo,1);
creditApiCheck($after['academicProgress']['requiredCredits']===120.0,'required total uses frozen curriculum despite catalog edits');
creditApiCheck($after['academicProgress']['earnedCredits']===63.0,'finalized earned credits remain unchanged');
creditApiCheck(getStudentFlowsheet($pdo,999)['program']===null,'missing student program never uses another student curriculum');
$autoPdo=flowsheetCreditFixture();
$builder=json_decode($autoPdo->query('SELECT definition_json FROM degree_program_builder')->fetchColumn(),true);
foreach($builder['requirements'] as &$group) { unset($group['creditMinimum'],$group['creditMaximum']); }
unset($group);
$autoPdo->prepare('UPDATE degree_program_builder SET definition_json=?')->execute([json_encode($builder)]);
$automatic=getStudentFlowsheet($autoPdo,1);
creditApiCheck($automatic['academicProgress']['requiredCredits']===96.0,'API automatically sums 90 fixed credits and two 3-credit requirements');
creditApiCheck($automatic['academicProgress']['missingCreditRequirements']===[],'no manual minimum configuration needed');
v5Snapshot($autoPdo,1,1,flowsheetPublishedTemplate($autoPdo,1,'Fall'));
$autoPdo->exec('UPDATE courses SET credits=5 WHERE course_id=31');
creditApiCheck(getStudentFlowsheet($autoPdo,1)['academicProgress']['requiredCredits']===96.0,'automatic minimum uses frozen eligible courses');
