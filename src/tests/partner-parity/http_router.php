<?php
$root=realpath(getenv('FLOW_PARTNER_HTTP_ROOT')?:'');
if(!$root||!is_dir($root.'/schools')){http_response_code(503);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/test-session'){
 require_once $root.'/backend/features/school-runtime/scope.php';
 $school=$_GET['school']??'';$role=$_GET['role']??'';
 if(!isset(FLOW_SCHOOL_DIRECTORY[$school])||!in_array($role,['student','advisor'],true)){http_response_code(422);exit;}
 session_name(schoolRuntimeSessionName($school));session_start();session_regenerate_id(true);
 $_SESSION=['school'=>$school,'user_id'=>$role==='advisor'?1:2,'role'=>$role,'email'=>'test@'.FLOW_SCHOOL_DIRECTORY[$school]['domain']];
 header('Content-Type: application/json');echo json_encode(['success'=>true]);return;
}
$prefix='/CSE442/2026-Fall/cse-442d/';
if(!str_starts_with($path,$prefix)){http_response_code(404);return;}
$relative=substr($path,strlen($prefix));$file=realpath($root.'/'.$relative);
if(!$file||!str_starts_with($file,$root.'/')){http_response_code(404);return;}
if(!str_ends_with($file,'.php')){
 $mime=['html'=>'text/html','js'=>'text/javascript','css'=>'text/css','png'=>'image/png','svg'=>'image/svg+xml'];
 $ext=pathinfo($file,PATHINFO_EXTENSION);if(!isset($mime[$ext])){http_response_code(404);return;}
 header('Content-Type: '.$mime[$ext]);readfile($file);return;
}
$_SERVER['SCRIPT_FILENAME']=$file;require $file;
