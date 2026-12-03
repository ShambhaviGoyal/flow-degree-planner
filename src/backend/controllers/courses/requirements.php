<?php
if (session_status()!==PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/courses/course_requirements.php';
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=courseAccessStatus($_SESSION);
if ($status!==null) courseResponse($status,['success'=>false,'message'=>courseAccessMessage($status)]);
if ($method==='POST' && !courseManagementCsrfValid($_SESSION,$_SERVER['HTTP_X_CSRF_TOKEN']??'')) courseResponse(403,['success'=>false,'message'=>'Reload the page and try again.']);
session_write_close();
try {
    $pdo=connectCourseDatabase();
    if ($method==='GET') courseResponse(200,['success'=>true]+courseManagerMetadata($pdo));
    $id=parseCourseId($_POST['courseId']??'');
    $pdo->beginTransaction();
    $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql' ? ' FOR UPDATE' : '';
    $q=$pdo->prepare('SELECT course_code FROM courses WHERE course_id=?'.$lock);$q->execute([$id]);$code=$q->fetchColumn();
    if ($code===false) throw new CourseNotFoundException('This course no longer exists.');
    try {$input=json_decode($_POST['rule']??'',true,32,JSON_THROW_ON_ERROR);} catch (JsonException $e) {throw new InvalidArgumentException('Supply a valid requirement definition.');}
    if (!is_array($input)) throw new InvalidArgumentException('Supply a requirement object.');
    $prior=$pdo->prepare('SELECT definition_json FROM course_requisite_rules WHERE course_id=?');
    $prior->execute([$id]); $raw=$prior->fetchColumn();
    $saved=is_string($raw) ? json_decode($raw,true,32,JSON_THROW_ON_ERROR) : null;
    $rule=validateCourseRule($input,$code,$saved);
    saveCourseRule($pdo,$id,$rule);
    $pdo->commit();
    courseResponse(200,['success'=>true,'rule'=>$rule]);
} catch (InvalidArgumentException $e) {if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();courseResponse(422,['success'=>false,'message'=>$e->getMessage()]);}
catch (CourseNotFoundException $e) {if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();courseResponse(404,['success'=>false,'message'=>$e->getMessage()]);}
catch (Throwable $e) {if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();error_log('Course requirements: '.$e->getMessage());courseResponse(503,['success'=>false,'message'=>'Unable to manage requirements. Check that database migration 023 is installed.']);}
