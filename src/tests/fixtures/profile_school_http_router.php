<?php
// Test-only router for packaged school backends; never included in a release.
$root=getenv('FLOW_PROFILE_SCHOOL_HTTP_ROOT');
if(PHP_SAPI!=='cli-server'||getenv('FLOW_PROFILE_TEST_HTTP')!=='1'||!is_string($root)||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$config=require $root.'/backend/config/database_information.php';
if(!preg_match('/\Aflow_profile_validation_[a-f0-9]{8}\z/D',$config['database']??'')){http_response_code(503);exit;}
$schools=['buffalo-state','stony-brook','binghamton'];$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__school-profile-session'){
 $school=$_GET['school']??'';$actor=$_GET['actor']??'';
 $actors=['student'=>[1,'student','one@buffalo.edu'],'other-student'=>[2,'student','two@buffalo.edu'],'advisor'=>[10,'advisor','advisor@buffalo.edu'],'other-advisor'=>[11,'advisor','other@buffalo.edu']];
 if(!in_array($school,$schools,true)||!isset($actors[$actor])){http_response_code(422);exit;}
 require_once $root.'/backend/features/school-runtime/scope.php';
 session_name(schoolRuntimeSessionName($school));session_start();session_regenerate_id(true);
 [$id,$role,$email]=$actors[$actor];$_SESSION=['school'=>$school,'user_id'=>$id,'role'=>$role,'email'=>$email];
 header('Content-Type: application/json');echo json_encode(['name'=>session_name(),'id'=>session_id()]);exit;
}
if(!preg_match('#\A/schools/(buffalo-state|stony-brook|binghamton)/backend/controllers/(?:student-profile/(?:experience|resume)|advisor-profile/profile)\.php\z#D',$path)){http_response_code(404);exit;}
$file=realpath($root.$path);if(!$file||!str_starts_with($file,$root.'/schools/')){http_response_code(404);exit;}
$_SERVER['SCRIPT_FILENAME']=$file;require $file;
