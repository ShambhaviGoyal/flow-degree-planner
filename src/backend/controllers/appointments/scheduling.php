<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
require_once __DIR__.'/../../features/appointments/scheduling.php';
function schedulingResponse(int $status,array $body): never {http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;}
$role=basename($_SERVER['SCRIPT_FILENAME']??'')==='advisor-availability.php'?'advisor':'student';
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');schedulingResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=appointmentAccess($_SESSION,$role);
if($status!==null)schedulingResponse($status,['success'=>false,'message'=>$status===401?'Please log in to view appointments.':ucfirst($role).' access required.']);
$_SESSION['appointments_csrf']??=bin2hex(random_bytes(32));$csrf=$_SESSION['appointments_csrf'];$user=(int)$_SESSION['user_id'];
if($method==='POST'&&!hash_equals($csrf,$_SERVER['HTTP_X_CSRF_TOKEN']??''))schedulingResponse(403,['success'=>false,'message'=>'Reload appointments before submitting.']);
session_write_close();
try {
 $pdo=appointmentDatabase();
 if($method==='POST'){
  if(($_POST['action']??'')==='cancel'){
   $id=filter_var($_POST['appointmentId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if($id===false)throw new InvalidArgumentException('Select a valid meeting.');
   cancelAppointment($pdo,$user,$role,$id,$_POST['reason']??'');schedulingResponse(200,['success'=>true,'message'=>'Meeting cancelled.']);
  }
  if(($_POST['action']??'')==='reschedule'){
   $id=filter_var($_POST['appointmentId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if($id===false)throw new InvalidArgumentException('Select a valid meeting.');
   if($role==='advisor'){cancelAppointment($pdo,$user,'advisor',$id,$_POST['reason']??'',true);schedulingResponse(200,['success'=>true,'message'=>'Meeting cancelled. Your student was asked to choose a new time.']);}
   $done=rescheduleAppointment($pdo,$user,$id,$_POST);schedulingResponse(201,['success'=>true,'appointmentId'=>$done['newId'],'message'=>'Your meeting was rescheduled. Your advisor will review the new time.']);
  }
  if($role==='student'){$id=requestAppointment($pdo,$user,$_POST);schedulingResponse(201,['success'=>true,'appointmentId'=>$id,'message'=>'Your appointment request has been sent. Your advisor will review it.']);}
  if(($_POST['action']??'')==='publish'){$keys=json_decode($_POST['selected']??'',true,32,JSON_THROW_ON_ERROR);if(!is_array($keys))throw new InvalidArgumentException('Select valid availability.');publishAvailability($pdo,$user,$keys);schedulingResponse(200,['success'=>true,'message'=>'Availability published.']);}
  $id=filter_var($_POST['appointmentId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($id===false)throw new InvalidArgumentException('Select a valid appointment.');
  decideAppointment($pdo,$user,$id,$_POST['decision']??'');schedulingResponse(200,['success'=>true,'message'=>'Appointment request updated.']);
 }
 if(usesBlockAvailability($pdo)) schedulingResponse(200,array_merge(['success'=>true,'csrfToken'=>$csrf,'timeZone'=>'America/New_York'],blockCalendarData($pdo,$user,$role)));
 $now=gmdate('Y-m-d H:i:s');
 if($role==='advisor'){
  $q=$pdo->prepare('SELECT * FROM advisor_availability WHERE advisor_user_id=? AND active=1 AND starts_at>? ORDER BY starts_at');$q->execute([$user,$now]);$availability=$q->fetchAll();
  $q=$pdo->prepare("SELECT a.*,s.first_name,s.last_name FROM appointments a JOIN students s ON s.student_id=a.student_id WHERE a.advisor_user_id=? AND a.status IN ('Requested','Scheduled') AND a.starts_at>? ORDER BY a.starts_at");$q->execute([$user,$now]);
  schedulingResponse(200,['success'=>true,'csrfToken'=>$csrf,'timeZone'=>'America/New_York','availability'=>$availability,'requests'=>$q->fetchAll()]);
 }
 $q=$pdo->prepare('SELECT student_id FROM students WHERE user_id=?');$q->execute([$user]);$student=$q->fetchColumn();
 if($student===false)schedulingResponse(404,['success'=>false,'message'=>'Create your student profile before requesting a meeting.']);
 $advisors=$pdo->query("SELECT id,email FROM users WHERE role='advisor' ORDER BY email")->fetchAll();
 $q=$pdo->prepare("SELECT v.* FROM advisor_availability v JOIN users u ON u.id=v.advisor_user_id AND u.role='advisor' WHERE v.active=1 AND v.starts_at>? AND v.starts_at<? AND NOT EXISTS(SELECT 1 FROM appointments a WHERE a.status IN ('Requested','Scheduled') AND (a.advisor_user_id=v.advisor_user_id OR a.student_id=?) AND a.starts_at<v.ends_at AND a.ends_at>v.starts_at) ORDER BY v.starts_at,v.advisor_user_id");$q->execute([$now,gmdate('Y-m-d H:i:s',time()+90*86400),$student]);$slots=$q->fetchAll();
 $q=$pdo->prepare('SELECT a.*,u.email AS advisor_email FROM appointments a JOIN users u ON u.id=a.advisor_user_id WHERE a.student_id=? ORDER BY a.starts_at DESC');$q->execute([$student]);
 $mapSlot=fn($s)=>['id'=>(int)$s['slot_id'],'advisorId'=>(int)$s['advisor_user_id'],'startsAt'=>str_replace(' ','T',$s['starts_at']).'Z','endsAt'=>str_replace(' ','T',$s['ends_at']).'Z'];
 $appointments=array_map(fn($a)=>['id'=>(int)$a['appointment_id'],'advisorId'=>(int)$a['advisor_user_id'],'advisorName'=>explode('@',$a['advisor_email'])[0],'startsAt'=>str_replace(' ','T',$a['starts_at']).'Z','endsAt'=>str_replace(' ','T',$a['ends_at']).'Z','status'=>$a['status'],'mode'=>$a['meeting_mode'],'location'=>$a['location'],'note'=>$a['student_note']],$q->fetchAll());
 schedulingResponse(200,['success'=>true,'csrfToken'=>$csrf,'timeZone'=>'America/New_York','advisors'=>array_map(fn($a)=>['id'=>(int)$a['id'],'name'=>explode('@',$a['email'])[0],'email'=>$a['email']],$advisors),'slots'=>array_map($mapSlot,$slots),'appointments'=>$appointments]);
}catch(AppointmentConflict $e){schedulingResponse(409,['success'=>false,'message'=>$e->getMessage()]);}
catch(InvalidArgumentException|JsonException $e){schedulingResponse(422,['success'=>false,'message'=>$e instanceof JsonException?'Submit valid availability.':$e->getMessage()]);}
catch(Throwable $e){error_log('Appointment scheduling: '.$e->getMessage());schedulingResponse(503,['success'=>false,'message'=>'Appointments are unavailable right now. Please try again later.']);}
