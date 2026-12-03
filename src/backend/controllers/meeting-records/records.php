<?php
if (session_status()!==PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/meeting-records/records.php';
function recordReply(int $status,array $body): never {http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;}
try {
    $method=$_SERVER['REQUEST_METHOD']??'';
    if (!in_array($method,['GET','POST'],true)) {header('Allow: GET, POST');recordReply(405,['success'=>false,'message'=>'Method not allowed.']);}
    $actor=meetingActor($_SESSION);
    $requestedRole=defined('ADVISOR_MEETING_RECORDS')?'advisor':'student';
    if ($requestedRole!==$actor['role'] || ($_GET['role']??$requestedRole)!==$requestedRole) recordReply(403,['success'=>false,'message'=>'Your login changed. Open the meeting page for your account, or sign in again.']);
    $_SESSION['meeting_records_csrf']??=bin2hex(random_bytes(32));$csrf=$_SESSION['meeting_records_csrf'];
    if ($method==='POST' && !hash_equals($csrf,$_SERVER['HTTP_X_CSRF_TOKEN']??'')) recordReply(403,['success'=>false,'message'=>'Reload this meeting before saving.']);
    session_write_close();$pdo=meetingRecordsDatabase();
    if ($method==='POST') {
        if ($requestedRole==='student' && ($_POST['action']??'')!=='note') recordReply(403,['success'=>false,'message'=>'Only the meeting advisor can publish or edit its summary.']);
        $record=saveMeetingRecord($pdo,$actor,$_POST);
        $message=match($_POST['action']??'') {'note'=>'Your private notes have been saved.','publish'=>'Meeting summary published to the student.',default=>'Summary draft saved. Only you can see this draft.'};
        recordReply(200,['success'=>true,'viewer'=>['id'=>$actor['id'],'role'=>$actor['role']],'csrfToken'=>$csrf,'record'=>$record,'message'=>$message]);
    }
    if (isset($_GET['id'])) recordReply(200,['success'=>true,'viewer'=>['id'=>$actor['id'],'role'=>$actor['role']],'csrfToken'=>$csrf,'record'=>meetingRecord($pdo,$actor,meetingRecordId($_GET['id']))]);
    $meetings=ownedMeetings($pdo,$actor);
    $q=$pdo->prepare('SELECT published_at FROM meeting_summaries WHERE meeting_source=? AND meeting_id=?');
    foreach($meetings as &$meeting) {$q->execute([$meeting['source'],$meeting['id']]);$meeting['summaryPublished']=(bool)$q->fetchColumn();}unset($meeting);
    recordReply(200,['success'=>true,'viewer'=>['id'=>$actor['id'],'role'=>$actor['role']],'csrfToken'=>$csrf,'meetings'=>$meetings]);
} catch (UnexpectedValueException $e) {recordReply($e->getCode()===401?401:403,['success'=>false,'message'=>$e->getMessage()]);}
catch (MeetingRecordMissing $e) {recordReply(404,['success'=>false,'message'=>$e->getMessage()]);}
catch (MeetingRecordConflict $e) {recordReply(409,['success'=>false,'message'=>$e->getMessage()]);}
catch (InvalidArgumentException $e) {recordReply(422,['success'=>false,'message'=>$e->getMessage()]);}
catch (Throwable $e) {error_log('Meeting records: '.$e->getMessage());recordReply(503,['success'=>false,'message'=>'Meeting records are unavailable. Please try again later.']);}
