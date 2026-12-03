<?php
require_once __DIR__.'/../appointments/scheduling.php';
/** Local PHP preview can use a SQLite fixture; deployed configuration keeps MySQL. */
function meetingRecordsDatabase(): PDO {
    $path=__DIR__.'/../../config/database_information.php';
    if (!is_file($path)) throw new RuntimeException('Database configuration missing.');
    $config=require $path;
    if (($config['driver']??'mysql')==='sqlite') {
        if (PHP_SAPI!=='cli-server') throw new RuntimeException('SQLite meeting fixtures are for the local preview server only.');
        return new PDO('sqlite:'.$config['database'],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    }
    return appointmentDatabase();
}
class MeetingRecordMissing extends RuntimeException {}
class MeetingRecordConflict extends RuntimeException {}
function meetingActor(array $session): array {
    $id=filter_var($session['user_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) throw new UnexpectedValueException('Please log in to view your meetings.',401);
    if (!in_array($session['role']??'', ['student','advisor'],true)) throw new UnexpectedValueException('Student or advisor access required.',403);
    return ['id'=>$id,'role'=>$session['role']];
}
function meetingRecordId($value): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($id===false) throw new InvalidArgumentException('Choose a valid meeting.');
    return $id;
}
function meetingSource(PDO $pdo): string { return usesBlockAvailability($pdo)?'request':'appointment'; }
function ownedMeetings(PDO $pdo,array $actor,?int $id=null,bool $lock=false): array {
    $source=meetingSource($pdo);
    if ($source==='request') {
        $sql='SELECT r.*,u.email AS advisor_email,s.first_name,s.last_name,s.preferred_name FROM appointment_requests r JOIN users u ON u.id=r.advisor_id JOIN students s ON s.user_id=r.student_user_id WHERE ';
        $sql.=$actor['role']==='advisor'?'r.advisor_id=?':'r.student_user_id=?';
        if ($id!==null) $sql.=' AND r.request_id=?';
        $sql.=' ORDER BY r.meeting_date DESC,r.start_block DESC';
    } else {
        $sql='SELECT a.*,u.email AS advisor_email,s.user_id AS student_user_id,s.first_name,s.last_name,s.preferred_name FROM appointments a JOIN users u ON u.id=a.advisor_user_id JOIN students s ON s.student_id=a.student_id WHERE ';
        $sql.=$actor['role']==='advisor'?'a.advisor_user_id=?':'s.user_id=?';
        if ($id!==null) $sql.=' AND a.appointment_id=?';
        $sql.=' ORDER BY a.starts_at DESC';
    }
    if ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') $sql.=' FOR UPDATE';
    $q=$pdo->prepare($sql);$q->execute($id===null?[$actor['id']]:[$actor['id'],$id]);
    $rows=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($source==='request') $meeting=blockMeeting($row);
        else $meeting=['id'=>(int)$row['appointment_id'],'advisorId'=>(int)$row['advisor_user_id'],'advisorName'=>explode('@',$row['advisor_email'])[0],
            'startsAt'=>str_replace(' ','T',$row['starts_at']).'Z','endsAt'=>str_replace(' ','T',$row['ends_at']).'Z','status'=>$row['status'],
            'mode'=>$row['meeting_mode']??'Online','location'=>$row['location']??'Online','note'=>$row['student_note']??''];
        $meeting['studentName']=trim($row['preferred_name']??'')?:trim($row['first_name'].' '.$row['last_name']);
        $meeting['source']=$source;
        $meeting['canWrite']=in_array($meeting['status'],['Scheduled','Completed'],true);
        $rows[]=$meeting;
    }
    if ($id!==null && !$rows) throw new MeetingRecordMissing('Meeting not found.');
    return $rows;
}
function meetingRecord(PDO $pdo,array $actor,int $id): array {
    $meeting=ownedMeetings($pdo,$actor,$id)[0];
    $q=$pdo->prepare('SELECT body,revision,updated_at FROM meeting_private_notes WHERE meeting_source=? AND meeting_id=? AND owner_user_id=?');
    $q->execute([$meeting['source'],$id,$actor['id']]);$note=$q->fetch(PDO::FETCH_ASSOC);
    $q=$pdo->prepare('SELECT * FROM meeting_summaries WHERE meeting_source=? AND meeting_id=?');$q->execute([$meeting['source'],$id]);$summary=$q->fetch(PDO::FETCH_ASSOC);
    $meeting['privateNote']=['body'=>$note['body']??'','revision'=>(int)($note['revision']??0),'updatedAt'=>$note['updated_at']??null];
    $meeting['summary']=['body'=>$summary['published_body']??'','actions'=>$summary['published_actions']??'','publishedAt'=>$summary['published_at']??null];
    if ($actor['role']==='advisor') $meeting['draft']=['body'=>$summary['draft_body']??'','actions'=>$summary['draft_actions']??'','revision'=>(int)($summary['revision']??0)];
    return $meeting;
}
function meetingText(array $data,string $key,int $limit): string {
    if (!isset($data[$key]) || !is_string($data[$key]) || str_contains($data[$key],"\0") || mb_strlen($data[$key])>$limit) throw new InvalidArgumentException("Use $limit characters or fewer for $key.");
    return trim($data[$key]);
}
function saveMeetingRecord(PDO $pdo,array $actor,array $data): array {
    $id=meetingRecordId($data['meetingId']??null);
    $action=$data['action']??'';
    if (!in_array($action,['note','draft','publish'],true)) throw new InvalidArgumentException('Choose save notes, save draft, or publish.');
    if ($action!=='note' && $actor['role']!=='advisor') throw new UnexpectedValueException('Only the meeting advisor can publish or edit its summary.',403);
    $revision=filter_var($data['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    if ($revision===false) throw new InvalidArgumentException('Reload the meeting before saving.');
    $body=meetingText($data,'body',10000);
    $actions=$action==='note'?'':meetingText($data,'actions',5000);
    if ($action==='publish' && $body==='') throw new InvalidArgumentException('Enter a meeting summary before publishing.');
    $pdo->beginTransaction();
    try {
        $meeting=ownedMeetings($pdo,$actor,$id,true)[0];
        if (!$meeting['canWrite']) throw new InvalidArgumentException('Notes and summaries are available for confirmed meetings only.');
        $key=[$meeting['source'],$id];$now=gmdate('Y-m-d H:i:s');
        if ($action==='note') {
            $key[]=$actor['id'];$q=$pdo->prepare('SELECT revision FROM meeting_private_notes WHERE meeting_source=? AND meeting_id=? AND owner_user_id=?');$q->execute($key);$current=$q->fetchColumn();
            if ((int)($current===false?0:$current)!==$revision) throw new MeetingRecordConflict('These notes changed in another tab. Reload before saving.');
            if ($current===false) $pdo->prepare('INSERT INTO meeting_private_notes(body,revision,updated_at,meeting_source,meeting_id,owner_user_id) VALUES(?,1,?,?,?,?)')->execute([$body,$now,...$key]);
            else $pdo->prepare('UPDATE meeting_private_notes SET body=?,revision=revision+1,updated_at=? WHERE meeting_source=? AND meeting_id=? AND owner_user_id=?')->execute([$body,$now,...$key]);
        } else {
            if (!function_exists('writeAdvisorMeetingSummary')) throw new UnexpectedValueException('Advisor summary publishing is unavailable.',403);
            writeAdvisorMeetingSummary($pdo,$key,$revision,$body,$actions,$now,$action);
        }
        $pdo->commit();
        if ($action==='publish' && ($meeting['source']??'')==='request') notifyQuietly(fn()=>notifyMeetingEvent($pdo,'summary-published',$id));
    } catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
    return meetingRecord($pdo,$actor,$id);
}
