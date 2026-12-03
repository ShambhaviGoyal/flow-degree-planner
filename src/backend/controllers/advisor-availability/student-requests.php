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
$status=availabilityAccess($_SESSION,'student');if($status!==null)availabilityResponse($status,['success'=>false,'message'=>$status===401?'Please log in.':'Only students can request appointments.']);
$_SESSION['appointment_csrf']??=bin2hex(random_bytes(32));$token=$_SESSION['appointment_csrf'];$id=(int)$_SESSION['user_id'];
if($method==='POST'&&!hash_equals($token,$_SERVER['HTTP_X_CSRF_TOKEN']??''))availabilityResponse(403,['success'=>false,'message'=>'Reload appointments before sending a request.']);
session_write_close();
try {
    $pdo=connectAvailabilityDatabase();
    if($method==='POST'){
        $input=json_decode($_POST['request']??'',true,32,JSON_THROW_ON_ERROR);if(!is_array($input))throw new InvalidArgumentException('Submit valid request information.');
        availabilityResponse(201,['success'=>true,'message'=>'Appointment request sent.','request'=>createAppointmentRequest($pdo,$id,$input)]);
    }
    $body=['success'=>true,'csrfToken'=>$token,'requests'=>listAppointmentRequests($pdo,$id,'student')];
    if(isset($_GET['advisorId'])){
        $advisor=availabilityId($_GET['advisorId']);[$start,$end]=availabilityRange($_GET['start']??'',$_GET['end']??'');
        $pdo->beginTransaction();lockAvailabilityAdvisor($pdo,$advisor);$result=loadAvailability($pdo,$advisor,$start,$end);
        $q=$pdo->prepare("SELECT meeting_date,start_block,end_block FROM appointment_requests WHERE advisor_id=? AND status='accepted' AND meeting_date BETWEEN ? AND ?");$q->execute([$advisor,$start,$end]);$booked=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r)for($row=(int)$r['start_block'];$row<(int)$r['end_block'];$row++)$booked[$r['meeting_date'].':'.$row]=true;
        $body['blocks']=array_values(array_filter($result['blocks'],fn($b)=>!isset($booked[$b['date'].':'.$b['row']])));$body['timezone']='America/New_York';$pdo->commit();
    }else $body['advisors']=$pdo->query("SELECT id,email FROM users WHERE role='advisor' ORDER BY email")->fetchAll(PDO::FETCH_ASSOC);
    availabilityResponse(200,$body);
}catch(InvalidArgumentException|JsonException $e){availabilityResponse(422,['success'=>false,'message'=>$e instanceof JsonException?'Submit valid request information.':$e->getMessage()]);}
catch(AppointmentNotFound $e){availabilityResponse(404,['success'=>false,'message'=>$e->getMessage()]);}
catch(AvailabilityConflict $e){availabilityResponse(409,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();error_log('Appointment request: '.$e->getMessage());availabilityResponse(503,['success'=>false,'message'=>'Unable to process appointments right now.']);}
