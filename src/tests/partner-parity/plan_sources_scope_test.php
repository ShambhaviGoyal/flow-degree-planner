<?php
declare(strict_types=1);
// Regression: a plan edit cleans up student_requirement_plan_sources (migration 058). Partner schools
// must reach their own copy of that table, never the UB table, and never fail with "Unscoped table access".
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
$file=tempnam(sys_get_temp_dir(),'flow-plan-sources-');
try{
 $raw=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $raw->exec("CREATE TABLE flow_partner_schools(school_key TEXT PRIMARY KEY,table_prefix TEXT,active INT);INSERT INTO flow_partner_schools VALUES('buffalo-state','flow_bfs_',1),('binghamton','flow_bing_',1);
 CREATE TABLE student_requirement_plan_sources(student_id INT,course_id INT);INSERT INTO student_requirement_plan_sources VALUES(1,2);
 CREATE TABLE flow_bfs_student_requirement_plan_sources(student_id INT,course_id INT);INSERT INTO flow_bfs_student_requirement_plan_sources VALUES(1,2);
 CREATE TABLE flow_bing_student_requirement_plan_sources(student_id INT,course_id INT);INSERT INTO flow_bing_student_requirement_plan_sources VALUES(1,2);");
 $count=0;$ok=function($v,$why)use(&$count){if(!$v)throw new RuntimeException($why);$count++;};
 $sql='DELETE FROM student_requirement_plan_sources WHERE student_id=? AND course_id=?';
 foreach(['buffalo-state'=>'flow_bfs_','stony-brook'=>'flow_sbu_','binghamton'=>'flow_bing_'] as $school=>$prefix){
  $ok(schoolRuntimeSql($sql,$school)==='DELETE FROM '.$prefix.'student_requirement_plan_sources WHERE student_id=? AND course_id=?',"$school maps the plan-sources table to its own prefix");
 }
 $a=new SchoolScopedPDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION],'buffalo-state');
 $a->prepare($sql)->execute([1,2]);
 $rows=fn($t)=>(int)$raw->query("SELECT COUNT(*) FROM $t")->fetchColumn();
 $ok($rows('flow_bfs_student_requirement_plan_sources')===0,'The school row is removed');
 $ok($rows('student_requirement_plan_sources')===1,'The UB row is untouched');
 $ok($rows('flow_bing_student_requirement_plan_sources')===1,'Another school is untouched');
 echo "$count partner plan-source scope checks passed\n";
}finally{unlink($file);}
