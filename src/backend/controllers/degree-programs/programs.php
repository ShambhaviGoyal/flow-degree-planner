<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/degree-programs/degree_programs.php';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method,['GET','POST'],true)) {
    header('Allow: GET, POST');
    courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);
}
$status = degreeProgramAccessStatus($_SESSION);
if ($status !== null) courseResponse($status,['success'=>false,'message'=>$status===401?'Please log in to manage degree programs.':'Only advisors and admins can manage degree programs.']);
$_SESSION['degree_program_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['degree_program_csrf'];
$userId = (int)$_SESSION['user_id'];
if ($method==='POST' && !hash_equals($token,$_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) courseResponse(403,['success'=>false,'message'=>'Please reload degree programs before saving.']);
session_write_close();
try {
    if ($method==='GET') {
        $id = isset($_GET['id']) ? degreeProgramId($_GET['id']) : null;
        $pdo = connectCourseDatabase();
        if (isset($_GET['catalog'])) courseResponse(200,['success'=>true,'courses'=>array_map('formatProgramCourse',$pdo->query('SELECT * FROM courses ORDER BY course_code')->fetchAll(PDO::FETCH_ASSOC))]);
        if (isset($_GET['requisites'])) courseResponse(200,['success'=>true,'csrfToken'=>$token]+loadCourseRequisiteRules($pdo));
        if ($id !== null) {
            $program = getDegreeProgram($pdo,$id);
            if (degreeProgramLifecycleEnabled($pdo)) {
                require_once __DIR__.'/../../features/degree-programs/admission_versions.php';
                $program['admissionVersions']=getAdmissionVersions($pdo,$id);
            }
            courseResponse(200,['success'=>true,'csrfToken'=>$token,'program'=>$program,'requisiteReport'=>programRequisiteReport($pdo,$program)]);
        }
        courseResponse(200,['success'=>true,'csrfToken'=>$token,'programs'=>listDegreePrograms($pdo)]);
    }
    $action = $_POST['action'] ?? '';
    if (in_array($action,['duplicate','publish','save-admission'],true)) {
        require_once __DIR__.'/../../features/degree-programs/publishing.php';
        $pdo=connectCourseDatabase();
        $id=degreeProgramId($_POST['id'] ?? '');
        if ($action==='duplicate') {
            $year=$_POST['year'] ?? '';
            if (!is_string($year) || !preg_match('/^[0-9]{4}$/D',$year)) throw new InvalidArgumentException('Enter a four-digit target year.');
            courseResponse(201,['success'=>true,'program'=>duplicatePublishedProgram($pdo,$id,(int)$year,$userId)]);
        }
        if ($action==='publish') courseResponse(200,['success'=>true,'program'=>publishDraftProgram($pdo,$id)]);
        $term=validateAdmissionTerm($_POST['term'] ?? null);
        $definition=json_decode($_POST['definition'] ?? '',true,32,JSON_THROW_ON_ERROR);
        if (!is_array($definition)) throw new InvalidArgumentException('Provide a valid admission definition.');
        courseResponse(200,['success'=>true,'admissionTerm'=>$term,'definition'=>saveAdmissionVersion($pdo,$id,$term,$definition)]);
    }
    if ($action==='delete') {
        deleteDegreeProgram(connectCourseDatabase(),degreeProgramId($_POST['id'] ?? ''));
        courseResponse(200,['success'=>true,'message'=>'Degree program deleted.']);
    }
    if (!in_array($action,['create','update'],true)) throw new InvalidArgumentException('Select create or update.');
    $input = json_decode($_POST['program'] ?? '',true,32,JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new InvalidArgumentException('Submit valid degree program information.');
    $id = $action==='update' ? degreeProgramId($_POST['id'] ?? '') : null;
    $pdo = connectCourseDatabase();
    $program = saveDegreeProgram($pdo,$input,$userId,$id);
    $report = $program['requisiteReport'];
    unset($program['requisiteReport']);
    courseResponse($action==='create'?201:200,['success'=>true,'message'=>$action==='create'?'Degree program created.':'Degree program updated.','program'=>$program,'requisiteReport'=>$report]);
} catch (InvalidArgumentException | JsonException $error) {
    courseResponse(422,['success'=>false,'message'=>$error instanceof JsonException?'Submit valid degree program information.':$error->getMessage()]);
} catch (DegreeProgramInUseException | DuplicateDegreeProgramException $error) {
    courseResponse(409,['success'=>false,'message'=>$error->getMessage()]);
} catch (DegreeProgramNotFoundException $error) {
    courseResponse(404,['success'=>false,'message'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Degree program error: '.$error->getMessage());
    courseResponse(503,['success'=>false,'message'=>'Unable to load or save degree programs right now.']);
}
