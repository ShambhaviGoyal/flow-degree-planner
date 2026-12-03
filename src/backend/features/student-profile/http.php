<?php
require_once __DIR__.'/profile.php';
require_once __DIR__.'/../courses/course_catalog.php';
function studentProfileResponse(int $status,array $body): never {http_response_code($status);header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');echo json_encode($body,JSON_THROW_ON_ERROR);exit;}
function studentProfileSession(array $methods): array {
    if(session_status()!==PHP_SESSION_ACTIVE)session_start();
    if(!in_array($_SERVER['REQUEST_METHOD']??'',$methods,true)){header('Allow: '.implode(', ',$methods));studentProfileResponse(405,['error'=>'Method not allowed.']);}
    if(!isset($_SESSION['user_id']))studentProfileResponse(401,['error'=>'Please log in to view your student profile.']);
    if(($_SESSION['role']??'')!=='student')studentProfileResponse(403,['error'=>'Please use a student account.']);
    $_SESSION['profile_csrf']??=bin2hex(random_bytes(32));
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'&&!hash_equals($_SESSION['profile_csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))studentProfileResponse(403,['error'=>'Please reload your profile before saving.']);
    $session=$_SESSION;session_write_close();return $session;
}
