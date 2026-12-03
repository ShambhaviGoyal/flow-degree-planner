<?php
declare(strict_types=1);
$root=dirname(__DIR__,3);
$dsn=getenv('FLOW_PARTNER_TEST_DSN');
if(!$dsn){echo "SKIP: set FLOW_PARTNER_TEST_DSN to an initialized disposable MySQL 8 database.\n";exit;}
if(!preg_match('/(?:^|;)dbname=flow_partner_validation(?:_[a-z0-9]+)?(?:;|$)/D',$dsn))throw new RuntimeException('Use a dedicated flow_partner_validation test database.');
$user=getenv('FLOW_PARTNER_TEST_USER')?:'root';$password=getenv('FLOW_PARTNER_TEST_PASSWORD')?:'';
require_once $root.'/src/backend/features/school-runtime/database.php';
require_once $root.'/src/backend/features/school-runtime/curriculum_readiness.php';
$count=0;
foreach(FLOW_SCHOOL_DIRECTORY as $school=>$meta){
 $p=new SchoolScopedPDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false],$school);
 $bundle=json_decode(file_get_contents($root.'/src/database/seed/partner-schools/'.$school.'-2026.json'),true,64,JSON_THROW_ON_ERROR);
 $advisor=(int)$p->query("SELECT id FROM users WHERE role='advisor' LIMIT 1")->fetchColumn();
 if(!$advisor)throw new RuntimeException('Run mysql_integration_test.php first to provision disposable advisor fixtures.');
 $before=(int)$p->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn();
 $previewBundle=$bundle;$previewBundle['programName'].=' Validation Preview';
 $result=importSchoolCurriculumBundle($p,$school,$previewBundle,$advisor,false);
 if($result['status']!=='validated'||(int)$p->query('SELECT COUNT(*) FROM degree_programs')->fetchColumn()!==$before)throw new RuntimeException('Dry run persisted records');$count++;
 $find=$p->prepare('SELECT program_id FROM degree_programs WHERE program_name=? AND catalog_year=?');$find->execute([$bundle['programName'],$bundle['catalogYear']]);$existing=$find->fetchColumn();
 $result=$existing?['programId'=>(int)$existing,'courses'=>count($bundle['courses']),'requiredCourses'=>count(array_filter($bundle['courses'],fn($c)=>$c['required'])),'requirements'=>count($bundle['requirements']),'placements'=>count($bundle['placements']),'unresolvedCourses'=>count($bundle['unresolvedCourses']),'status'=>'existing draft']:importSchoolCurriculumBundle($p,$school,$bundle,$advisor);
 $program=getDegreeProgram($p,$result['programId']);
 if(count($program['requirements'])!==count($bundle['requirements'])||count($program['placements'])!==count($bundle['placements']))throw new RuntimeException('Incomplete saved builder');$count++;
 $rules=loadCourseRequisiteRules($p)['rules'];
 foreach($bundle['courses'] as $c){
  $q=$p->prepare('SELECT title,description,credits FROM courses WHERE course_code=?');$q->execute([$c['courseCode']]);$saved=$q->fetch();
  if(!$saved||$saved['title']!==$c['title']||$saved['description']!==$c['description']||(float)$saved['credits']!==(float)$c['credits'])throw new RuntimeException('Lost source details: '.$c['courseCode']);
  if(($rules[$c['courseCode']]['status']??'')!=='unverified')throw new RuntimeException('False prerequisite approval');$count++;
 }
 $report=schoolCurriculumReadiness($p,$school,$result['programId']);
 if($school==='binghamton'&&(!$report['ready']||$report['pendingCourseDrafts']!==32||!$report['warnings']))throw new RuntimeException('Editable draft warnings must remain visible without preventing use of saved curriculum');$count++;
 echo json_encode(['school'=>$school,'courses'=>$result['courses'],'requiredCourses'=>$result['requiredCourses'],'requirements'=>$result['requirements'],'placements'=>$result['placements'],'unresolvedCourses'=>$result['unresolvedCourses'],'status'=>$result['status']],JSON_THROW_ON_ERROR).PHP_EOL;
}
echo "$count source-bundle assertions passed\n";
