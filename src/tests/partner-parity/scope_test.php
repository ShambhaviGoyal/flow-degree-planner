<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/scope.php';
$count=0;
function check(bool $value,string $label): void {global $count;if(!$value)throw new RuntimeException($label);$count++;}
function rejected(callable $fn,string $label): void {try{$fn();}catch(RuntimeException $e){check(true,$label);return;}throw new RuntimeException($label);}
check(schoolRuntimeTablePrefix('buffalo-state')==='flow_bfs_','Server selects fixed namespace');
try{schoolRuntimeTablePrefix('bad');throw new LogicException('Unknown school accepted');}catch(InvalidArgumentException $e){check(true,'Unknown school rejected');}
check(count(array_unique(array_map('schoolRuntimeTablePrefix',array_keys(FLOW_SCHOOL_DIRECTORY))))===3,'Schools use distinct table groups');
$a=['registration_id'=>str_repeat('a',48),'school_key'=>'buffalo-state','role'=>'student','school_email'=>'student@buffalostate.edu','backup_verified_at'=>1,'affiliation_approved_at'=>1];
check(schoolRuntimeAccountAllowed($a,'buffalo-state'),'Approved exact school accepted');
check(!schoolRuntimeAccountAllowed($a,'binghamton'),'Cross-school identity rejected');
foreach(['backup_verified_at','affiliation_approved_at'] as $key){$b=$a;$b[$key]=null;check(!schoolRuntimeAccountAllowed($b,'buffalo-state'),'Unapproved identity rejected');}
$b=$a;$b['role']='admin';check(!schoolRuntimeAccountAllowed($b,'buffalo-state'),'Unexpected role rejected');
$b=$a;$b['school_email']='student@buffalostate.edu.attacker.example';check(!schoolRuntimeAccountAllowed($b,'buffalo-state'),'Email suffix confusion rejected');
check(count(array_unique(array_map('schoolRuntimeSessionName',array_keys(FLOW_SCHOOL_DIRECTORY))))===3,'All schools have separate session names');
$pdo=new PDO('sqlite::memory:');$pdo->exec("CREATE TABLE school_runtime_settings(setting_key TEXT,setting_value TEXT);INSERT INTO school_runtime_settings VALUES('school_key','binghamton')");
rejected(fn()=>schoolRuntimeVerifyDatabase($pdo,'buffalo-state'),'Wrong physical database marker rejected');
schoolRuntimeVerifyDatabase($pdo,'binghamton');check(true,'Correct physical database marker accepted');
echo "$count scope checks passed\n";
