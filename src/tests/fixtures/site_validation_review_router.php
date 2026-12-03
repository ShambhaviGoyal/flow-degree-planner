<?php
// Test router: only an explicitly staged local copy with its own disposable database.
if(PHP_SAPI!=='cli-server'||getenv('FLOW_VALIDATION_REVIEW')!=='1'){http_response_code(404);exit;}
$root=getenv('FLOW_VALIDATION_REVIEW_ROOT');
$config=$root ? require $root.'/backend/config/database_information.php' : [];
if(($config['database']??null)!=='flow_validation_review_test'){http_response_code(503);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/__review/session'){
 $actors=['student'=>[1,'student','review-one@buffalo.edu'],'other'=>[2,'student','review-two@buffalo.edu'],'advisor'=>[10,'advisor','review-advisor@buffalo.edu']];
 $actor=$actors[$_GET['actor']??'']??null;if(!$actor){http_response_code(422);exit;}
 session_start();session_regenerate_id(true);[$id,$role,$email]=$actor;$_SESSION=['user_id'=>$id,'role'=>$role,'email'=>$email];
 header('Content-Type: application/json');echo '{"success":true}';exit;
}
if(!str_starts_with($path,'/backend/controllers/')){http_response_code(404);exit;}
$file=realpath($root.$path);
if(!$file||!str_starts_with($file,$root.'/backend/controllers/')||!str_ends_with($file,'.php')){http_response_code(404);exit;}
$_SERVER['SCRIPT_FILENAME']=$file;require $file;
