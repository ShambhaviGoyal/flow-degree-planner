<?php
// Disposable loopback test router. Never package or deploy this file.
if(PHP_SAPI!=='cli-server'||getenv('FLOW_MESSAGING_HTTP_TEST')!=='1'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
$root=getenv('FLOW_MESSAGING_HTTP_ROOT');if(!$root||!is_dir($root.'/backend')){http_response_code(503);exit;}
$config=require $root.'/backend/config/database_information.php';
if(!preg_match('/\Aflow_messaging_test_[a-f0-9]{8}\z/D',$config['database']??'')){http_response_code(503);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$schools=[''=>'','buffalo-state'=>'flow_bfs_','stony-brook'=>'flow_sbu_','binghamton'=>'flow_bing_'];
if($path==='/__messaging-fixture'){
 $school=$_GET['school']??'';if(!array_key_exists($school,$schools)){http_response_code(422);exit;}
 if(($_GET['action']??'')==='revoke'){
  $p=new PDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $p->exec('DELETE FROM '.$schools[$school].'student_advisor_relationships WHERE student_id=101');header('Content-Type: application/json');echo '{"success":true}';exit;
 }
 $actors=['student'=>[1,'student'],'student-b'=>[2,'student'],'unassigned'=>[3,'student'],'advisor'=>[10,'advisor'],'other-advisor'=>[11,'advisor'],'admin'=>[20,'admin']];
 $actor=$_GET['actor']??'';if(!isset($actors[$actor])){http_response_code(422);exit;}
 if($school){require_once $root.'/backend/features/school-runtime/scope.php';session_name(schoolRuntimeSessionName($school));}
 session_start();session_regenerate_id(true);[$id,$role]=$actors[$actor];$_SESSION=['user_id'=>$id,'role'=>$role];if($school)$_SESSION['school']=$school;
 if(isset($_GET['open'])&&$school===''){header('Location: http://127.0.0.1:5291/#/'.($role==='advisor'?'advisor-messages':'student-messages'));exit;}
 header('Content-Type: application/json');echo json_encode(['name'=>session_name(),'id'=>session_id()]);exit;
}
if(!preg_match('#\A/(?:schools/(?:buffalo-state|stony-brook|binghamton)/)?backend/controllers/(?:advising-messages/(?:threads|messages)|auth/session)\.php\z#D',$path)){http_response_code(404);exit;}
$file=realpath($root.$path);if(!$file||!str_starts_with($file,$root.'/')){http_response_code(404);exit;}
$_SERVER['SCRIPT_FILENAME']=$file;require $file;
