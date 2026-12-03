<?php
if(!is_file(__DIR__.'/../backend/features/student-profile/experience.php')){echo "SKIP: assemble both profile backend tasks for the cross-feature school-isolation test.\n";exit;}
require_once __DIR__.'/../backend/features/advisor-profile/profile.php';
require_once __DIR__.'/../backend/features/student-profile/experience.php';
require_once __DIR__.'/../backend/features/school-runtime/database.php';
require_once __DIR__.'/fixtures/profile_experience.php';
$file=tempnam(sys_get_temp_dir(),'flow-profile-school-');
try{
 $raw=new PDO('sqlite:'.$file,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 profileExperienceFixture($raw);
 $raw->exec("CREATE TABLE flow_partner_schools(school_key TEXT PRIMARY KEY,table_prefix TEXT,active INT);INSERT INTO flow_partner_schools VALUES('buffalo-state','flow_bfs_',1),('binghamton','flow_bing_',1)");
 // Use the same IDs in every school to catch accidentally unscoped lookups.
 $schema=$raw->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND name!='flow_partner_schools'")->fetchAll(PDO::FETCH_ASSOC);
 foreach(['buffalo-state','binghamton'] as $school){
  foreach($schema as $table)$raw->exec(schoolRuntimeSql($table['sql'],$school));
  foreach($schema as $table){$name=$table['name'];$prefix=schoolRuntimeTablePrefix($school);$raw->exec('INSERT INTO '.$prefix.$name.' SELECT * FROM '.$name);}
 }
 $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
 $a=new SchoolScopedPDO('sqlite:'.$file,null,null,$options,'buffalo-state');$b=new SchoolScopedPDO('sqlite:'.$file,null,null,$options,'binghamton');
 $x=saveAdvisorAccountProfile($a,10,0,'publish_message',['message'=>'Buffalo State only']);
 if(profileAssignedAdvisor($a,101)['inspiration']['message']!=='Buffalo State only'||profileAssignedAdvisor($b,101)['inspiration']['message']==='Buffalo State only')throw new RuntimeException('Quote leaked between schools');
 if(profileAssignedAdvisor($raw,101)['inspiration']['message']!=='Own encouragement')throw new RuntimeException('UB quote changed');
 saveStudentExperience($a,101,0,'upload_resume',['name'=>'state.pdf','bytes'=>profileTestPdf()]);
 if(studentResumeMetadata($a,101)['name']!=='state.pdf'||studentResumeMetadata($b,101)!==null||studentResumeMetadata($raw,101)!==null)throw new RuntimeException('Resume leaked');
 $a->exec("UPDATE interest_groups SET group_name='State group' WHERE group_id=1");
 if(studentProfileGroups($a,101)[0]['name']!=='State group'||studentProfileGroups($b,101)[0]['name']==='State group')throw new RuntimeException('Group leaked');
 $a->exec("UPDATE courses SET title='State class' WHERE course_id=1");
 if(studentProfileClasses($a,101)[0]['title']!=='State class'||studentProfileClasses($b,101)[0]['title']==='State class')throw new RuntimeException('Class leaked');
 echo "6 profile school-isolation scenarios passed with colliding IDs\n";
}finally{unlink($file);}
