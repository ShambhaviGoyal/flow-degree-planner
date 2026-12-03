<?php
if (session_status()!==PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/courses/csv_import.php';
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=courseAccessStatus($_SESSION);
if ($status!==null) courseResponse($status,['success'=>false,'message'=>courseAccessMessage($status)]);
if (!courseManagementCsrfValid($_SESSION,$_SERVER['HTTP_X_CSRF_TOKEN']??'')) courseResponse(403,['success'=>false,'message'=>'Reload the page and try again.']);
$userId=(int)$_SESSION['user_id'];session_write_close();
try {
    if (!in_array($_POST['action']??'', ['validate','import'],true)) throw new InvalidArgumentException('Choose validate or import.');
    $file=$_FILES['file']??null;
    if (!is_array($file) || ($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['name']??null) || strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))!=='csv' || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Choose a valid .csv upload, no larger than 1 MB.');
    $size=filesize($file['tmp_name']);
    if (!$size || $size>COURSE_CSV_MAX_BYTES) throw new InvalidArgumentException('Choose a nonempty CSV file no larger than 1 MB.');
    $text=file_get_contents($file['tmp_name']);
    if ($text===false) throw new RuntimeException('Unable to read upload.');
    $model=courseCsvModel($text);$pdo=connectCourseDatabase();
    $existing=$pdo->query('SELECT course_code FROM courses')->fetchAll(PDO::FETCH_COLUMN);
    $preview=array_map(fn($r)=>['courseCode'=>$r['course']['courseCode'],'title'=>$r['course']['title'],'action'=>in_array($r['course']['courseCode'],$existing,true)?'Update':'Create','requirements'=>$r['rule']===null?'Preserve existing':'Replace'], $model);
    if ($_POST['action']==='validate') courseResponse(200,['success'=>true,'preview'=>$preview]);
    importCourseCsv($pdo,$model,$userId);
    courseResponse(201,['success'=>true,'message'=>count($model).' courses imported.','courses'=>listCourses($pdo)]);
} catch (InvalidArgumentException $e) {courseResponse(422,['success'=>false,'message'=>$e->getMessage()]);}
catch (Throwable $e) {error_log('Course CSV: '.$e->getMessage());courseResponse(503,['success'=>false,'message'=>'Unable to import courses. No partial import was saved. Check database migration 023 and try again.']);}
