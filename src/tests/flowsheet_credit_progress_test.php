<?php
require_once __DIR__.'/../backend/features/student-flowsheet/credit_progress.php';
function check($actual, $expected, $label) { if ($actual !== $expected) throw new RuntimeException($label . ': '.json_encode($actual)); echo "PASS $label\n"; }
$courses = [['course_id'=>1,'credits'=>3],['course_id'=>2,'credits'=>3.5],['course_id'=>1,'credits'=>3]];
$groups = [['id'=>'elective','creditMinimum'=>6,'eligibleCourses'=>[['id'=>9,'credits'=>3],['id'=>10,'credits'=>3]]]];
$p=flowsheetCreditProgress($courses,$groups,3);
check($p['requiredCredits'],12.5,'unique fixed courses plus minimum, not all options');
check($p['earnedCredits'],3.0,'completed credit data retained');
check(flowsheetCreditProgress($courses,array_merge($groups,$groups),0)['requiredCredits'],12.5,'duplicate group counted once');
check(flowsheetCreditProgress($courses,[['id'=>'unknown','credits'=>null]],0)['requiredCredits'],null,'missing group minimum is unavailable');
check(flowsheetCreditProgress([['course_id'=>1,'credits'=>null]],[],0)['requiredCredits'],null,'missing fixed credits unavailable');
check(flowsheetCreditProgress([],[],0)['requiredCredits'],null,'empty curriculum unavailable');
check(flowsheetCreditProgress($courses,[['creditMinimum'=>0]],0)['requiredCredits'],6.5,'explicit zero minimum supported');
check(flowsheetCreditProgress($courses,[['creditMinimum'=>-3]],0)['requiredCredits'],null,'negative credits rejected');
$rows=[['id'=>1,'course_code'=>'CSE 115','credits'=>3,'requirement_rule'=>'Required'],['id'=>2,'course_code'=>'CSE 442','credits'=>3,'requirement_rule'=>'Choose one','program_category'=>'Elective'],['id'=>3,'course_code'=>'CSE 443','credits'=>4,'requirement_rule'=>'Choose one','program_category'=>'Elective'],['id'=>4,'course_code'=>'CSE 499','credits'=>3,'requirement_rule'=>'Optional']];
check(flowsheetImportedCreditProgress($rows,0)['requiredCredits'],6.0,'import choices use minimum alternative and skip optional');
$rows[]=['id'=>5,'course_code'=>'GEN ED','credits'=>30,'requirement_rule'=>'Minimum credits'];
check(flowsheetImportedCreditProgress($rows,0)['requiredCredits'],36.0,'import requirement credit minimum included');
$rows[]=['id'=>6,'course_code'=>'CSE 250','credits'=>3,'requirement_rule'=>'Choose two'];
check(flowsheetImportedCreditProgress($rows,0)['requiredCredits'],null,'unsupported import selection rule unavailable');
$automatic = [['id'=>'elective','eligibleCourses'=>[['credits'=>5],['credits'=>3],['credits'=>4]]]];
check(flowsheetCreditProgress($courses,$automatic,3)['requiredCredits'],9.5,'missing minimum automatically uses cheapest eligible course');
check(flowsheetRequirementMinimum(['credits'=>null,'creditMinimum'=>null]+$automatic[0]),3.0,'explicit null fields allow automatic minimum');
check(flowsheetRequirementMinimum(['creditMinimum'=>6]+$automatic[0]),6.0,'existing minimum takes precedence over course alternatives');
check(flowsheetRequirementMinimum(['eligibleCourses'=>[['credits'=>0],['credits'=>0.5],['credits'=>3]]]),0.5,'zero placeholders do not hide positive fractional minimum');
check(flowsheetRequirementMinimum(['eligibleCourses'=>[['credits'=>0],['credits'=>null],['credits'=>-1]]]),null,'no usable eligible credits stays unavailable');
check(flowsheetCreditProgress($courses,array_merge($automatic,$automatic),3)['requiredCredits'],9.5,'automatic group counted once and options not summed');
