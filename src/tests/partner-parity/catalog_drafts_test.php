<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/catalog_drafts.php';
$p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$p->exec("CREATE TABLE school_runtime_settings(setting_key TEXT,setting_value TEXT);INSERT INTO school_runtime_settings VALUES('school_key','binghamton');CREATE TABLE courses(course_code TEXT);INSERT INTO courses VALUES('TST 101');CREATE TABLE school_curriculum_sources(bundle_json TEXT);");
$bundle=['school'=>'binghamton','unresolvedCourses'=>[['courseCode'=>'TST 101','title'=>'Already saved','credits'=>null],['courseCode'=>'TST 102','title'=>null,'credits'=>null,'sourceUrl'=>'https://www.binghamton.edu/','reason'=>'Needs review.']]];
$q=$p->prepare('INSERT INTO school_curriculum_sources VALUES(?)');$q->execute([json_encode($bundle)]);$q->execute([json_encode($bundle)]);
$n=0;$ok=function($v,$why)use(&$n){if(!$v)throw new RuntimeException($why);$n++;};
$drafts=schoolCatalogDrafts($p,'binghamton');
$ok(count($drafts)===1&&$drafts[0]['courseCode']==='TST 102','Completed courses are hidden; repeated source references are deduplicated');
$ok($drafts[0]['title']===''&&$drafts[0]['credits']==='','Missing values remain blank');
$ok($drafts[0]['pendingDraft']===true,'Draft is explicitly identified');
$p->exec("INSERT INTO courses VALUES('TST 102')");$ok(schoolCatalogDrafts($p,'binghamton')===[],'Saving through the shared course API completes the draft without reimporting source records');
$ok((int)$p->query('SELECT COUNT(*) FROM school_curriculum_sources')->fetchColumn()===2,'Reading or completing does not delete source evidence');
try{schoolCatalogDrafts($p,'buffalo-state');throw new LogicException('Cross school read accepted');}catch(RuntimeException $e){$ok(true,'Mismatched school marker rejected');}
$bundle['school']='buffalo-state';$q->execute([json_encode($bundle)]);
try{schoolCatalogDrafts($p,'binghamton');throw new LogicException('Foreign source accepted');}catch(DomainException $e){$ok(true,'Foreign source bundle rejected');}
echo "$n editable course draft checks passed\n";
