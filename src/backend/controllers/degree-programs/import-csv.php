<?php
if (session_status()!==PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/degree-programs/csv_upload.php';
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=degreeProgramAccessStatus($_SESSION);
if ($status!==null) courseResponse($status,['success'=>false,'message'=>$status===401?'Please log in to import a degree program.':'Only advisors and admins can import programs.']);
$_SESSION['program_csv_csrf']??=bin2hex(random_bytes(32));$token=$_SESSION['program_csv_csrf'];$userId=(int)$_SESSION['user_id'];
if ($method==='GET') courseResponse(200,['success'=>true,'csrfToken'=>$token,'maxBytes'=>PROGRAM_CSV_MAX_BYTES,'columns'=>PROGRAM_CSV_COLUMNS]);
if (!hash_equals($token,$_SERVER['HTTP_X_CSRF_TOKEN']??'')) courseResponse(403,['success'=>false,'message'=>'Reload the import form before continuing.']);
session_write_close();
try {
    if (!in_array($_POST['action']??'', ['validate','import'],true)) throw new InvalidArgumentException('Choose validate or import.');
    $metadata=programCsvMetadata($_POST);
    $file=$_FILES['file']??null;
    if (!is_array($file) || !is_string($file['name']??null) || !is_int($file['error']??null) || $file['error']!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Choose a CSV file no larger than 1 MB. The upload may exceed the server limit.');
    if (strtolower(pathinfo($file['name'],PATHINFO_EXTENSION))!=='csv') throw new InvalidArgumentException('Choose a .csv file. Export Numbers or Excel files as CSV first.');
    if (!is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Upload a valid CSV file.');
    $size=filesize($file['tmp_name']);
    if (!$size || $size>PROGRAM_CSV_MAX_BYTES) throw new InvalidArgumentException('Choose a nonempty CSV file no larger than 1 MB.');
    $text=file_get_contents($file['tmp_name']);if ($text===false) throw new RuntimeException('Unable to read upload.');
    $records=programCsvRecords($text);$pdo=connectCourseDatabase();$model=programCsvModel($pdo,$metadata,$records);
    if ($_POST['action']==='validate') courseResponse(200,['success'=>true,'summary'=>programCsvPreview($pdo,$model)]);
    courseResponse(201,['success'=>true,'message'=>'Degree program imported.','program'=>importProgramCsv($pdo,$model,$userId)]);
} catch (InvalidArgumentException $error) {courseResponse(422,['success'=>false,'message'=>$error->getMessage()]);}
catch (DuplicateDegreeProgramException $error) {courseResponse(409,['success'=>false,'message'=>$error->getMessage()]);}
catch (Throwable $error) {error_log('Degree CSV import: '.$error->getMessage());courseResponse(503,['success'=>false,'message'=>'Unable to import the degree program. No partial program was saved. Please try again.']);}
