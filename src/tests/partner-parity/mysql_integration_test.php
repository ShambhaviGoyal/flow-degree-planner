<?php
declare(strict_types=1);
$root=__DIR__.'/../../backend/features/';
require_once $root.'school-runtime/database.php';
require_once $root.'school-runtime/provision.php';
require_once $root.'school-runtime/curriculum_readiness.php';
require_once $root.'degree-programs/publishing.php';
require_once $root.'student-flowsheet/student_flowsheet.php';
require_once $root.'appointments/scheduling.php';
$dsn=getenv('FLOW_PARTNER_TEST_DSN');
if(!$dsn){echo "SKIP: set FLOW_PARTNER_TEST_DSN to an initialized disposable MySQL 8 database.\n";exit;}
if(!preg_match('/(?:^|;)dbname=flow_partner_validation(?:_[a-z0-9]+)?(?:;|$)/D',$dsn))throw new RuntimeException('Use a dedicated flow_partner_validation test database.');
$testUser=getenv('FLOW_PARTNER_TEST_USER')?:'root';$testPassword=getenv('FLOW_PARTNER_TEST_PASSWORD')?:'';
$checks=0;function check($v,$label){global $checks;if(!$v)throw new RuntimeException($label);$checks++;echo "PASS $label\n";}
$db=[];$identities=[];
foreach(FLOW_SCHOOL_DIRECTORY as $school=>$details){
 $p=new SchoolScopedPDO($dsn,$testUser,$testPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false],$school);$db[$school]=$p;
 foreach(['advisor','student'] as $i=>$role){
  $a=['registration_id'=>substr(hash('sha256',$school.$role),0,48),'school_key'=>$school,'role'=>$role,'school_email'=>'release-'.$role.'@'.$details['domain'],'backup_verified_at'=>1,'affiliation_approved_at'=>1,'password_hash'=>password_hash('LocalTestOnly123!',PASSWORD_DEFAULT),'backup_email'=>'test@example.com','profile_json'=>json_encode(['firstName'=>'Release','lastName'=>ucfirst($role),'classYear'=>'Junior','graduationSeason'=>'Spring','graduationYear'=>'2028'])];
  $identities[$school][$role]=provisionSchoolRuntimeAccount($p,$a,$school);
 }
 check(count(array_filter(listCourses($p),fn($c)=>!str_starts_with($c['courseCode'],'TST ')))===0,$school.' begins without UB course seeds');
 $bundle=['school'=>$school,'catalogYear'=>2026,'programName'=>'Release Test Degree','degreeType'=>'Bachelor of Science','sourceUrl'=>'https://'.$details['domain'].'/','sourceEdition'=>'Local integration fixture only','courses'=>[['courseCode'=>'TST 101','title'=>'Test Required Course','credits'=>'3','description'=>'Integration fixture; not an actual school course.','required'=>true],['courseCode'=>'TST 102','title'=>'Test Elective Option','credits'=>'3','description'=>'Integration fixture; not an actual school course.']],'requirements'=>[['key'=>'elective','name'=>'Test elective','includedCourseCodes'=>['TST 102'],'creditMinimum'=>3,'creditMaximum'=>3]],'placements'=>[['courseCode'=>'TST 101','yearNumber'=>1,'semester'=>'Fall','source'=>'suggested'],['requirementKey'=>'elective','yearNumber'=>1,'semester'=>'Spring','source'=>'suggested']]];
 $existing=$p->query("SELECT program_id FROM degree_programs WHERE program_name='Release Test Degree'")->fetchColumn();
 $r=$existing?['programId'=>(int)$existing]:importSchoolCurriculumBundle($p,$school,$bundle,$identities[$school]['advisor']['user_id']);
 check(schoolCurriculumReadiness($p,$school,$r['programId'])['ready'],$school.' complete saved fixture ready');
 if(getDegreeProgram($p,$r['programId'])['status']==='draft') publishDraftProgram($p,$r['programId']);
 $template=flowsheetPublishedTemplate($p,$r['programId'],'Fall');
 check(count($template['courses'])===1&&count($template['requirements'])===1,$school.' published student template includes courses and requirements');
}
$a=$db['buffalo-state'];$b=$db['binghamton'];$day=(new DateTimeImmutable('tomorrow',new DateTimeZone('America/New_York')))->format('Y-m-d');$advisor=$identities['buffalo-state']['advisor']['user_id'];
publishAvailability($a,$advisor,[$day.':4']);
$input=['slotId'=>$advisor.':'.$day.':4','mode'=>'Online','note'=>'Integration test','building'=>'','room'=>''];
try{requestAppointment($b,$identities['binghamton']['student']['user_id'],$input);throw new LogicException('Cross school slot leaked');}catch(AppointmentConflict|InvalidArgumentException $e){check(true,'Another school cannot book a Buffalo State availability block');}
$id=$a->query('SELECT request_id FROM appointment_requests LIMIT 1')->fetchColumn();
if(!$id)$id=requestAppointment($a,$identities['buffalo-state']['student']['user_id'],$input);
if($a->query('SELECT status FROM appointment_requests WHERE request_id='.(int)$id)->fetchColumn()==='pending')decideAppointment($a,$advisor,$id,'Scheduled');
check($a->query("SELECT status FROM appointment_requests WHERE request_id=".(int)$id)->fetchColumn()==='accepted','Same-school request can be confirmed');
check((int)$b->query('SELECT COUNT(*) FROM appointment_requests')->fetchColumn()===0,'Other school has no request copy');
echo "$checks MySQL checks passed\n";
