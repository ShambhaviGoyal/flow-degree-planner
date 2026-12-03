<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/degree-programs/imported_editor.php';
$method=$_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); courseResponse(405,['success'=>false,'message'=>'Method not allowed.']); }
$status=degreeProgramAccessStatus($_SESSION);
if ($status!==null) courseResponse($status,['success'=>false,'message'=>$status===401?'Please log in to edit imported programs.':'Only advisors and admins can edit imported programs.']);
$_SESSION['imported_editor_csrf'] ??= bin2hex(random_bytes(32));
$token=$_SESSION['imported_editor_csrf'];$userId=(int)$_SESSION['user_id'];
if ($method==='POST' && !hash_equals($token,$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) courseResponse(403,['success'=>false,'message'=>'Reload the imported catalog before saving.']);
session_write_close();
try {
    if ($method==='GET' && !isset($_GET['courses'])) courseResponse(200,['success'=>true,'csrfToken'=>$token]);
    if ($method==='GET') courseResponse(200,['success'=>true,'csrfToken'=>$token,'courses'=>pendingImportedCourses(connectCourseDatabase())]);
    $action=$_POST['action'] ?? '';
    if (!in_array($action,['program','course'],true)) throw new InvalidArgumentException('Select a valid import action.');
    $key=$_POST['key'] ?? null;importedProgramIdentity($key);
    if ($action==='program') courseResponse(200,['success'=>true,'programId'=>openImportedProgram(connectCourseDatabase(),$key,$userId)]);
    $rowId=$_POST['sourceRowId'] ?? '';
    if (!is_string($rowId) || !preg_match('/^[a-f0-9]{64}$/D',$rowId)) throw new InvalidArgumentException('Select a valid imported course.');
    courseResponse(201,['success'=>true,'course'=>saveImportedCourse(connectCourseDatabase(),$key,$rowId,$_POST,$userId)]);
} catch (InvalidArgumentException $error) { courseResponse(422,['success'=>false,'message'=>$error->getMessage()]); }
catch (ImportedDegreeProgramNotFound $error) { courseResponse(404,['success'=>false,'message'=>$error->getMessage()]); }
catch (ImportedEditorConflict $error) { courseResponse(409,['success'=>false,'message'=>$error->getMessage()]); }
catch (Throwable $error) { error_log('Imported editor: '.$error->getMessage()); courseResponse(503,['success'=>false,'message'=>'The imported editor is unavailable. Check that the existing degree-program builder backend and tables are deployed. No partial import was saved.']); }
