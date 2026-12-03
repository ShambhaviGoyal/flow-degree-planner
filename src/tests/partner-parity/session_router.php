<?php
// Test-only HTTP fixture; never packaged in a production backend.
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path!=='/test-seed')return false;
require_once __DIR__.'/../../backend/features/school-runtime/scope.php';
header('Content-Type: application/json');
$school=$_GET['school']??'';
if($school==='ub'){
 session_name('PHPSESSID');session_start();
 if(!isset($_GET['read']))$_SESSION=['user_id'=>99,'role'=>'admin','email'=>'ub@example.com'];
}else{
 if(!isset(FLOW_SCHOOL_DIRECTORY[$school])){http_response_code(422);exit;}
 session_name(schoolRuntimeSessionName($school));session_start();
 $_SESSION=['school'=>$school,'user_id'=>1,'role'=>'student','email'=>'student@'.FLOW_SCHOOL_DIRECTORY[$school]['domain']];
}
echo json_encode(['id'=>session_id(),'session'=>$_SESSION]);
