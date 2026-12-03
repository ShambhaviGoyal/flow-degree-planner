<?php
declare(strict_types=1);
require_once __DIR__.'/../../backend/features/school-runtime/database.php';
require_once __DIR__.'/../../backend/features/school-runtime/legacy.php';
$dsn=getenv('FLOW_PARTNER_TEST_DSN')?:'';
if(!preg_match('/(?:^|;)dbname=flow_partner_validation(?:_[a-z0-9]+)?(?:;|$)/D',$dsn))throw new RuntimeException('Use a disposable flow_partner_validation database.');
$p=new SchoolScopedPDO($dsn,getenv('FLOW_PARTNER_TEST_USER')?:'root',getenv('FLOW_PARTNER_TEST_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false],'binghamton');
$p->exec("DELETE FROM school_runtime_settings WHERE setting_key='legacy_reconciled_v1'");
$id=substr(hash('sha256','legacy-migration-test'),0,48);
$a=['registration_id'=>$id,'school_key'=>'binghamton','role'=>'student','school_email'=>'legacy-test@binghamton.edu','backup_email'=>'fixture@example.com','password_hash'=>password_hash('Disposable-only',PASSWORD_DEFAULT),'backup_verified_at'=>1,'affiliation_approved_at'=>1,'profile_json'=>'{"firstName":"Legacy","lastName":"Fixture","classYear":"Junior"}'];
$records=['partner_accounts'=>[$a],'partner_courses'=>[['school_key'=>'binghamton','catalog_year'=>2026,'course_code'=>'LAB 999','title'=>'Disposable old edited course','credits'=>3]],'partner_course_details'=>[['school_key'=>'binghamton','catalog_year'=>2026,'course_code'=>'LAB 999','details'=>'{"description":"Preserve this old description","location":"Old room"}']],'partner_course_entries'=>[['account_id'=>$id,'school_key'=>'binghamton','catalog_year'=>2026,'course_code'=>'LAB 999','favorite'=>1,'plan'=>'{"term":"Fall","year":2026,"status":"completed","grade":"A","comments":"Preserve personal note"}']]];
$r=reconcileSchoolLegacy($p,'binghamton',$records);
if($r['personalPlans']!==1||$r['favorites']!==1||$r['accounts']!==1)throw new RuntimeException('Personal records not reconciled.');
$c=$p->query("SELECT * FROM courses WHERE course_code='LAB 999'")->fetch();if($c['title']!=='Disposable old edited course'||$c['location']!=='Old room')throw new RuntimeException('Lost catalog edit.');
$plan=$p->query("SELECT * FROM student_degree_plan WHERE course_id=".(int)$c['course_id'])->fetch();if($plan['grade']!=='A'||$plan['comments']!=='Preserve personal note')throw new RuntimeException('Lost grade or note.');
$p->prepare('UPDATE courses SET title=? WHERE course_id=?')->execute(['New shared app edit',$c['course_id']]);
if(reconcileSchoolLegacy($p,'binghamton',$records)['status']!=='already-reconciled'||$p->query("SELECT title FROM courses WHERE course_code='LAB 999'")->fetchColumn()!=='New shared app edit')throw new RuntimeException('Repeat migration replaced a new edit.');
$p->exec("DELETE FROM school_runtime_settings WHERE setting_key='legacy_reconciled_v1'");
$bad=$records;$bad['partner_accounts'][0]['school_key']='stony-brook';
try{reconcileSchoolLegacy($p,'binghamton',$bad);throw new LogicException('Accepted foreign data');}catch(DomainException $e){}
// A resumed migration must also preserve an existing shared-catalog edit.
$r=reconcileSchoolLegacy($p,'binghamton',$records);if(!in_array('LAB 999',$r['preservedNewCatalogEdits'],true)||$p->query("SELECT title FROM courses WHERE course_code='LAB 999'")->fetchColumn()!=='New shared app edit')throw new RuntimeException('Resume overwrote new catalog data.');
echo "6 legacy migration checks passed\n";
