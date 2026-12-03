<?php
// Disposable localhost HTTP fixture only. Never use this router on a deployed site.
if(PHP_SAPI!=='cli-server'||getenv('FLOW_PROFILE_TEST_HTTP')!=='1'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=realpath(__DIR__.'/../..');$config=require $root.'/backend/config/database_information.php';
if(!preg_match('/\Aflow_profile_validation_[a-f0-9]{8}\z/D',$config['database']??'')){http_response_code(503);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__profile-test-session'){
 $actors=['student'=>[1,'student','one@buffalo.edu'],'other-student'=>[2,'student','two@buffalo.edu'],'advisor'=>[10,'advisor','advisor@buffalo.edu'],'other-advisor'=>[11,'advisor','other@buffalo.edu']];
 $actor=$_GET['actor']??'';if(!isset($actors[$actor])){http_response_code(422);exit;}
 session_start();session_regenerate_id(true);[$id,$role,$email]=$actors[$actor];$_SESSION=['user_id'=>$id,'role'=>$role,'email'=>$email];
 if(isset($_GET['open'])){header('Location: http://127.0.0.1:5260/#/'.($role==='student'?'profile':'advisor-account'));exit;}
 header('Content-Type: application/json');echo json_encode(['success'=>true]);exit;
}
if(!str_starts_with($path,'/backend/controllers/')){http_response_code(404);exit;}
$file=realpath($root.$path);if(!$file||!str_starts_with($file,$root.'/backend/controllers/')||!str_ends_with($file,'.php')){http_response_code(404);exit;}
$_SERVER['SCRIPT_FILENAME']=$file;require $file;
