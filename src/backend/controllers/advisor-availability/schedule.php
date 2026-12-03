<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
try {
    require_once __DIR__.'/../../features/advisor-availability/availability.php';
} catch (Throwable $error) {
    error_log('Availability setup failed: '.$error->getMessage());
    http_response_code(503);
    echo json_encode(['success'=>false,'message'=>'Availability backend files could not be loaded. Upload backend/features/advisor-availability/availability.php.']);
    exit;
}
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');availabilityResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=availabilityAccess($_SESSION,'advisor');
if($status!==null)availabilityResponse($status,['success'=>false,'message'=>$status===401?'Please log in as an advisor.':'Only advisors can manage availability.']);
$_SESSION['availability_csrf']??=bin2hex(random_bytes(32));$token=$_SESSION['availability_csrf'];$id=(int)$_SESSION['user_id'];
if($method==='POST'&&!hash_equals($token,$_SERVER['HTTP_X_CSRF_TOKEN']??''))availabilityResponse(403,['success'=>false,'message'=>'Reload the calendar before saving.']);
session_write_close();
try {
    $pdo=connectAvailabilityDatabase();
    if($method==='GET'){
        [$start,$end]=availabilityRange($_GET['start']??'',$_GET['end']??'');
        $pdo->beginTransaction();lockAvailabilityAdvisor($pdo,$id);$result=loadAvailability($pdo,$id,$start,$end);$requests=listAppointmentRequests($pdo,$id,'advisor');$pdo->commit();
        availabilityResponse(200,['success'=>true,'csrfToken'=>$token,'requests'=>$requests]+$result);
    }
    $action=$_POST['action']??'';
    if($action==='save'){
        [$start,$end]=availabilityRange($_POST['start']??'',$_POST['end']??'');
        $version=filter_var($_POST['version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if($version===false||$version===null)throw new InvalidArgumentException('Reload the calendar before saving.');
        $blocks=json_decode($_POST['blocks']??'',true,32,JSON_THROW_ON_ERROR);
        $result=saveAvailability($pdo,$id,$start,$end,$blocks,$version);
        availabilityResponse(200,['success'=>true,'message'=>'Availability saved.']+$result);
    }
    if($action==='accept'||$action==='deny'){
        $request=decideAppointment($pdo,$id,availabilityId($_POST['id']??null),$action==='accept'?'accepted':'denied');
        availabilityResponse(200,['success'=>true,'request'=>$request,'message'=>$action==='accept'?'Appointment accepted.':'Appointment denied.']);
    }
    throw new InvalidArgumentException('Select a valid action.');
}catch(InvalidArgumentException|JsonException $e){availabilityResponse(422,['success'=>false,'message'=>$e instanceof JsonException?'Submit valid availability blocks.':$e->getMessage()]);}
catch(AppointmentNotFound $e){availabilityResponse(404,['success'=>false,'message'=>$e->getMessage()]);}
catch(AvailabilityConflict $e){availabilityResponse(409,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();error_log('Advisor availability: '.$e->getMessage());availabilityResponse(503,['success'=>false,'message'=>'Unable to load or save availability right now.']);}
