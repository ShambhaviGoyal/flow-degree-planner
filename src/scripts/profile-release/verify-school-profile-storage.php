<?php
// Check the existing schools without creating identities, tables, or assignments.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../../backend/features/courses/course_catalog.php';
try{
 $pdo=connectCourseDatabase();$results=[];
 foreach(['buffalo-state'=>'flow_bfs_','stony-brook'=>'flow_sbu_','binghamton'=>'flow_bing_'] as $school=>$prefix){
  $q=$pdo->prepare('SELECT table_prefix FROM flow_partner_schools WHERE school_key=? AND active=1');$q->execute([$school]);
  if($q->fetchColumn()!==$prefix)throw new RuntimeException($school.' is not active in the existing school registry.');
  foreach(['student_profile_extensions'=>['resume_filename','resume_data','resume_uploaded_at','internships_json'],'advisor_profiles'=>['about_me','interests_json','inspiration_message','inspiration_published_at','profile_revision'],'student_advisor_relationships'=>['student_id','advisor_user_id']] as $table=>$fields){
   $query='SELECT '.implode(',',array_map(fn($f)=>'`'.$f.'`',$fields)).' FROM `'.$prefix.$table.'` LIMIT 0';$pdo->query($query);
  }
  $results[]=$school;
 }
 echo json_encode(['success'=>true,'schools'=>$results,'note'=>'Existing profile storage and advisor assignment tables verified.'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'School profile storage check failed: '.$e->getMessage().PHP_EOL);exit(1);}
