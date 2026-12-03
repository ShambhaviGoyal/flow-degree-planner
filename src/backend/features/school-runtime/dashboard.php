<?php
declare(strict_types=1);
require_once __DIR__.'/../appointments/block_scheduling.php';

/** The canonical advisor dashboard predates block requests; use the same saved meetings here. */
function readSchoolAdvisorDashboard(PDO $pdo,int $userId,?DateTimeImmutable $now=null): array
{
    $q=$pdo->prepare("SELECT u.email,p.first_name,p.last_name,p.department,p.office_number FROM users u JOIN advisor_profiles p ON p.user_id=u.id WHERE u.id=? AND u.role='advisor'");
    $q->execute([$userId]);$advisor=$q->fetch(PDO::FETCH_ASSOC);
    if(!$advisor)throw new DomainException('Advisor profile not found.');
    $now??=new DateTimeImmutable('now',new DateTimeZone('UTC'));
    $q=$pdo->prepare("SELECT r.*,s.student_id,s.first_name,s.last_name,s.preferred_name FROM appointment_requests r JOIN students s ON s.user_id=r.student_user_id WHERE r.advisor_id=? AND r.status='accepted' AND r.meeting_date>=? ORDER BY r.meeting_date,r.start_block");
    $q->execute([$userId,$now->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d')]);$meetings=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r){
        $m=blockMeeting($r);if(new DateTimeImmutable($m['startsAt'])<=$now)continue;
        $meetings[]=['id'=>(int)$r['request_id'],'student'=>['id'=>(int)$r['student_id'],'displayName'=>trim($r['preferred_name']??'')?:trim($r['first_name'].' '.$r['last_name'])],'startsAt'=>$m['startsAt'],'endsAt'=>$m['endsAt'],'status'=>'Scheduled','location'=>$m['location']];
    }
    return ['success'=>true,'advisor'=>['displayName'=>trim($advisor['first_name'].' '.$advisor['last_name']),'email'=>$advisor['email'],'department'=>$advisor['department'],'officeNumber'=>$advisor['office_number']],'upcomingAppointments'=>$meetings];
}
function serveSchoolAdvisorDashboard(): never
{
    header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
    $status=200;$body=[];
    if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');$status=405;$body=['success'=>false,'message'=>'Method not allowed.'];}
    elseif(!isset($_SESSION['user_id'])){$status=401;$body=['success'=>false,'message'=>'Authentication required.'];}
    elseif(($_SESSION['role']??'')!=='advisor'){$status=403;$body=['success'=>false,'message'=>'Advisor access required.'];}
    else{
        $id=(int)$_SESSION['user_id'];session_write_close();
        try{require_once __DIR__.'/../courses/course_catalog.php';$body=readSchoolAdvisorDashboard(connectCourseDatabase(),$id);}
        catch(Throwable $e){error_log('School dashboard unavailable: '.get_class($e));$status=503;$body=['success'=>false,'message'=>'Unable to load your dashboard. Please try again.'];}
    }
    http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;
}
