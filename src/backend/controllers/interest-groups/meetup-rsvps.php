<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
require_once __DIR__.'/../../features/interest-groups/meetup_attendance.php';
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST','DELETE'],true)){header('Allow: GET, POST, DELETE');courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);}
$status=studentCourseAccessStatus($_SESSION);
if($status!==null)courseResponse($status,['success'=>false,'message'=>$status===401?'Authentication required.':'Student access required.']);
if($method!=='GET'&&!interestGroupCsrfValid($_SESSION,$_SERVER['HTTP_X_CSRF_TOKEN']??null))courseResponse(403,['success'=>false,'message'=>'Reload groups before making changes.']);
$user=(int)$_SESSION['user_id'];session_write_close();
try{
 $input=$method==='GET'?$_GET:interestGroupJsonInput();
 $group=parseInterestGroupId($input['group_id']??null);$meetup=parseInterestGroupId($input['meetup_id']??null);
 if($group===null||$meetup===null)courseResponse(400,['success'=>false,'message'=>'Valid group and meetup IDs are required.']);
 $pdo=connectCourseDatabase();$student=studentIdForCourseUser($pdo,$user);
 if($student===null)courseResponse(404,['success'=>false,'message'=>'Student profile not found.']);
 $result=interestGroupMeetupAttendance($pdo,$student,$group,$meetup,$method==='GET'?null:$method==='POST');
 courseResponse(200,['success'=>true,'rsvp'=>$result]);
}catch(InterestGroupMembershipRequiredException|InterestGroupAdminRequiredException $e){courseResponse(403,['success'=>false,'message'=>$e->getMessage()]);}
catch(InterestGroupNotFoundException|InterestGroupMeetupNotFoundException $e){courseResponse(404,['success'=>false,'message'=>'Meetup not found.']);}
catch(InvalidArgumentException $e){courseResponse(400,['success'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Meetup RSVP: '.$e->getMessage());courseResponse(503,['success'=>false,'message'=>'Unable to load or save attendance. Try again.']);}
