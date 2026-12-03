<?php
require __DIR__.'/../backend/features/degree-programs/program_requisites.php';
$rules=json_decode(file_get_contents(__DIR__.'/fixtures/catalog_requisite_audit.json'),true,512,JSON_THROW_ON_ERROR);
function auditAssert($condition,$message) { if (!$condition) throw new RuntimeException($message); }
auditAssert(count($rules)===59,'Expected 57 live plus 2 previously reviewed courses');
foreach ($rules as $code=>$rule) {
    auditAssert(in_array($rule['status'],['required','conditional','none','placeholder','unverified']),$code.' missing status');
    if ($rule['status']==='none') auditAssert(!$rule['allOf'] && !$rule['minimumCredits'] && !$rule['reviewNotes'] && $rule['sourceUrl'],$code.' cannot be called prerequisite-free');
}
function ecoReport($codes,$rules) {
 $catalog=[];$placements=[];
 foreach ($codes as $i=>$code) { $catalog[]=['id'=>$i+1,'courseCode'=>$code,'credits'=>3]; $placements[]=['itemId'=>'course-'.($i+1),'yearNumber'=>$i===count($codes)-1?2:1,'semester'=>'Fall']; }
 return evaluateProgramRequisites(['courses'=>$catalog,'placements'=>$placements,'requirements'=>[]],$catalog,$rules);
}
foreach ([['MTH 131','ECO 405'],['MTH 136','MTH 137','ECO 407'],['ECO 380','ECO 480'],['STA 301','MTH 412','ECO 480']] as $codes) {
 $reports=ecoReport($codes,$rules);$last=end($reports); auditAssert(!$last['messages'],'Valid economics alternative should pass');
}
foreach ([['MTH 136','ECO 405'],['STA 301','ECO 480'],['MTH 412','ECO 480']] as $codes) {
 $reports=ecoReport($codes,$rules);$last=end($reports); auditAssert((bool)$last['messages'],'Incomplete economics alternative must warn');
}
foreach (['ART 231','PLAN FIN'] as $code) { $reports=ecoReport([$code],$rules); auditAssert((bool)$reports[0]['messages'],'Unknown and placeholder must warn'); }
auditAssert(ecoReport(['ECO 380'],$rules)===[],'Verified no-prerequisite course should not warn');
echo "Catalog prerequisite audit tests passed.\n";
