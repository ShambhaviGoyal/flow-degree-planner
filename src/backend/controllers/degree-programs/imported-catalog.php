<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
require_once __DIR__.'/../../features/degree-programs/degree_programs.php';
require_once __DIR__.'/../../features/degree-programs/imported_catalog.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET') {header('Allow: GET');courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=degreeProgramAccessStatus($_SESSION);
if($status!==null)courseResponse($status,['success'=>false,'message'=>$status===401?'Please log in to view imported degree programs.':'Only advisors and admins can view imported degree programs.']);
session_write_close();
try {
    if(isset($_GET['key']))importedProgramIdentity($_GET['key']);
    $pdo=connectCourseDatabase();
    courseResponse(200,['success'=>true]+(isset($_GET['key'])?['program'=>getImportedDegreeProgram($pdo,$_GET['key'])]:['programs'=>listImportedDegreePrograms($pdo)]));
}catch(InvalidArgumentException $e){courseResponse(422,['success'=>false,'message'=>$e->getMessage()]);}
catch(ImportedDegreeProgramNotFound $e){courseResponse(404,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Imported degree catalog: '.$e->getMessage());courseResponse(503,['success'=>false,'message'=>'Imported degree programs are unavailable right now. Please try again.']);}
