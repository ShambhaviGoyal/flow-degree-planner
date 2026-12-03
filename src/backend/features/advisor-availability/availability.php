<?php
require_once __DIR__.'/../validation/policy.php';
// Use the same private configuration and session identity as auth/login.php.
function availabilityResponse(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body);
    exit;
}
function connectAvailabilityDatabase(): PDO {
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!is_file($configPath)) throw new RuntimeException('Database configuration was not found.');
    $config = require $configPath;
    return new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
}
class AvailabilityConflict extends RuntimeException {}
class AppointmentNotFound extends RuntimeException {}
function availabilityAccess(array $session, string $role): ?int {
    if (!isset($session['user_id']) || filter_var($session['user_id'],FILTER_VALIDATE_INT) === false || (int)$session['user_id']<1) return 401;
    return ($session['role']??'')===$role ? null : 403;
}
function availabilityNow(): DateTimeImmutable { return new DateTimeImmutable('now',new DateTimeZone('America/New_York')); }
function availabilityDate($value): string {
    if(!is_string($value)) throw new InvalidArgumentException('Select a valid date.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('America/New_York'));
    if(!$date || $date->format('Y-m-d')!==$value) throw new InvalidArgumentException('Select a valid date.');
    flowDate($value, 'Availability date');
    return $value;
}
function availabilityRange($start,$end): array {
    $start=availabilityDate($start);$end=availabilityDate($end);
    $count=(new DateTimeImmutable($end))->diff(new DateTimeImmutable($start))->days;
    if($end<$start || $count>=90) throw new InvalidArgumentException('Choose a date range of 90 days or fewer.');
    return [$start,$end];
}
function availabilityId($value): int {
    if((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/',(string)$value) || filter_var($value,FILTER_VALIDATE_INT)===false) throw new InvalidArgumentException('Select a valid ID.');
    return (int)$value;
}
function availabilityFuture(string $date,int $row,?DateTimeImmutable $now=null): bool {
    $now=$now??availabilityNow();
    $minutes=420+$row*30;
    $time=sprintf('%02d:%02d',intdiv($minutes,60),$minutes%60);
    return new DateTimeImmutable("$date $time",new DateTimeZone('America/New_York'))>$now;
}
function validateAvailabilityBlocks($blocks,string $start,string $end,?DateTimeImmutable $now=null): array {
    availabilityRange($start,$end);
    if(!is_array($blocks)||!array_is_list($blocks)||count($blocks)>2520) throw new InvalidArgumentException('Submit valid availability blocks.');
    $result=[];
    foreach($blocks as $block) {
        if(!is_array($block)) throw new InvalidArgumentException('Submit valid availability blocks.');
        $date=availabilityDate($block['date']??null);$row=$block['row']??null;
        if(!is_int($row)||$row<0||$row>27||$date<$start||$date>$end) throw new InvalidArgumentException('Availability is outside the selected dates or hours.');
        if(!availabilityFuture($date,$row,$now)) throw new InvalidArgumentException('Availability must be in the future.');
        $result["$date:$row"]=['date'=>$date,'row'=>$row];
    }
    return array_values($result);
}
// Lock the advisor user row to serialize saves, requests and accept/deny decisions.
function lockAvailabilityAdvisor(PDO $pdo,int $id): void {
    $q=$pdo->prepare('SELECT id FROM users WHERE id=? AND role=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));
    $q->execute([$id,'advisor']);
    if(!$q->fetchColumn()) throw new AppointmentNotFound('Advisor not found.');
}
function availabilityVersion(PDO $pdo,int $id): int {
    $q=$pdo->prepare('SELECT version FROM advisor_schedules WHERE advisor_id=?');$q->execute([$id]);
    return (int)($q->fetchColumn()?:0);
}
function loadAvailability(PDO $pdo,int $id,string $start,string $end,?DateTimeImmutable $now=null): array {
    availabilityRange($start,$end);
    $q=$pdo->prepare('SELECT available_date,block_index FROM advisor_availability WHERE advisor_id=? AND available_date BETWEEN ? AND ? ORDER BY available_date,block_index');
    $q->execute([$id,$start,$end]);$blocks=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row) if(availabilityFuture($row['available_date'],(int)$row['block_index'],$now)) $blocks[]=['date'=>$row['available_date'],'row'=>(int)$row['block_index']];
    return ['blocks'=>$blocks,'version'=>availabilityVersion($pdo,$id),'timezone'=>'America/New_York'];
}
function saveAvailability(PDO $pdo,int $id,string $start,string $end,$blocks,int $version,?DateTimeImmutable $now=null): array {
    $blocks=validateAvailabilityBlocks($blocks,$start,$end,$now);
    $pdo->beginTransaction();
    try {
        lockAvailabilityAdvisor($pdo,$id);
        if(availabilityVersion($pdo,$id)!==$version) throw new AvailabilityConflict('Availability changed in another tab. Reload before editing.');
        $keys=array_fill_keys(array_map(fn($b)=>$b['date'].':'.$b['row'],$blocks),true);
        $q=$pdo->prepare("SELECT meeting_date,start_block,end_block FROM appointment_requests WHERE advisor_id=? AND status='accepted' AND meeting_date BETWEEN ? AND ?");$q->execute([$id,$start,$end]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $request) for($row=(int)$request['start_block'];$row<(int)$request['end_block'];$row++) if(availabilityFuture($request['meeting_date'],$row,$now) && !isset($keys[$request['meeting_date'].':'.$row])) throw new AvailabilityConflict('An accepted appointment uses these times. Keep its availability.');
        $pdo->prepare('DELETE FROM advisor_availability WHERE advisor_id=? AND available_date BETWEEN ? AND ?')->execute([$id,$start,$end]);
        $q=$pdo->prepare('INSERT INTO advisor_availability (advisor_id,available_date,block_index) VALUES (?,?,?)');
        foreach($blocks as $block)$q->execute([$id,$block['date'],$block['row']]);
        $q=$pdo->prepare('SELECT advisor_id FROM advisor_schedules WHERE advisor_id=?');$q->execute([$id]);
        if($q->fetchColumn())$pdo->prepare('UPDATE advisor_schedules SET version=version+1 WHERE advisor_id=?')->execute([$id]);
        else $pdo->prepare('INSERT INTO advisor_schedules (advisor_id,version) VALUES (?,1)')->execute([$id]);
        $result=loadAvailability($pdo,$id,$start,$end,$now);$pdo->commit();return $result;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function requestIsAvailable(PDO $pdo,int $advisor,string $date,int $start,int $end): bool {
    $q=$pdo->prepare('SELECT COUNT(*) FROM advisor_availability WHERE advisor_id=? AND available_date=? AND block_index>=? AND block_index<?');$q->execute([$advisor,$date,$start,$end]);
    return (int)$q->fetchColumn()===$end-$start;
}
function requestOverlap(PDO $pdo,int $advisor,int $student,string $date,int $start,int $end): bool {
    $q=$pdo->prepare("SELECT request_id FROM appointment_requests WHERE (advisor_id=? OR student_user_id=?) AND meeting_date=? AND status='accepted' AND start_block<? AND end_block>?");$q->execute([$advisor,$student,$date,$end,$start]);return (bool)$q->fetchColumn();
}
function formatAppointment(array $r): array {
    return ['id'=>(int)$r['request_id'],'advisorId'=>(int)$r['advisor_id'],'studentId'=>(int)$r['student_user_id'],'studentEmail'=>$r['student_email']??null,'date'=>$r['meeting_date'],'startRow'=>(int)$r['start_block'],'endRow'=>(int)$r['end_block'],'mode'=>$r['meeting_mode'],'building'=>$r['building'],'room'=>$r['room'],'notes'=>$r['notes'],'status'=>$r['status']];
}
function listAppointmentRequests(PDO $pdo,int $id,string $role): array {
    $column=$role==='advisor'?'advisor_id':'student_user_id';
    $q=$pdo->prepare("SELECT r.*,u.email AS student_email FROM appointment_requests r JOIN users u ON u.id=r.student_user_id WHERE r.$column=? ORDER BY r.meeting_date,r.start_block,r.request_id");$q->execute([$id]);return array_map('formatAppointment',$q->fetchAll(PDO::FETCH_ASSOC));
}
function decideAppointment(PDO $pdo,int $advisor,int $requestId,string $decision,?DateTimeImmutable $now=null): array {
    if(!in_array($decision,['accepted','denied'],true))throw new InvalidArgumentException('Select accept or deny.');
    $pdo->beginTransaction();
    try {
        lockAvailabilityAdvisor($pdo,$advisor);
        $q=$pdo->prepare('SELECT * FROM appointment_requests WHERE request_id=? AND advisor_id=?');$q->execute([$requestId,$advisor]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new AppointmentNotFound('Appointment request not found.');
        if($r['status']!=='pending')throw new AvailabilityConflict('This request has already been reviewed.');
        if($decision==='accepted') {
            // Serialize bookings for this student across advisors as well.
            $q=$pdo->prepare('SELECT id FROM users WHERE id=?'.($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$q->execute([$r['student_user_id']]);
            if(!availabilityFuture($r['meeting_date'],(int)$r['start_block'],$now)||!requestIsAvailable($pdo,$advisor,$r['meeting_date'],(int)$r['start_block'],(int)$r['end_block']))throw new AvailabilityConflict('This time is no longer available.');
            if(requestOverlap($pdo,$advisor,(int)$r['student_user_id'],$r['meeting_date'],(int)$r['start_block'],(int)$r['end_block']))throw new AvailabilityConflict('This request conflicts with an accepted appointment.');
        }
        $pdo->prepare('UPDATE appointment_requests SET status=? WHERE request_id=? AND advisor_id=?')->execute([$decision,$requestId,$advisor]);$r['status']=$decision;$pdo->commit();return formatAppointment($r);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function createAppointmentRequest(PDO $pdo,int $student,array $input,?DateTimeImmutable $now=null): array {
    $advisor=availabilityId($input['advisorId']??null);$date=availabilityDate($input['date']??null);
    $start=$input['startRow']??null;$end=$input['endRow']??null;$mode=$input['mode']??null;
    if(!is_int($start)||!is_int($end)||$start<0||$end>28||$end<=$start||$end-$start>4)throw new InvalidArgumentException('Choose a 30-minute to two-hour appointment between 7 AM and 9 PM.');
    if(!availabilityFuture($date,$start,$now))throw new InvalidArgumentException('Choose a future appointment.');
    if(!in_array($mode,['online','in-person'],true))throw new InvalidArgumentException('Choose online or in person.');
    $text=[];
    foreach(['building'=>150,'room'=>100,'notes'=>1000] as $key=>$limit){$value=$input[$key]??'';if(!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value,'UTF-8')>$limit)throw new InvalidArgumentException("Invalid $key.");$text[$key]=trim($value);}
    if($mode==='in-person' && ($text['building']===''||$text['room']===''))throw new InvalidArgumentException('Enter the building and room for an in-person request.');
    $pdo->beginTransaction();
    try {
        lockAvailabilityAdvisor($pdo,$advisor);
        $q=$pdo->prepare('SELECT id FROM users WHERE id=? AND role=?');$q->execute([$student,'student']);if(!$q->fetchColumn())throw new AppointmentNotFound('Student not found.');
        if(!requestIsAvailable($pdo,$advisor,$date,$start,$end)||requestOverlap($pdo,$advisor,$student,$date,$start,$end))throw new AvailabilityConflict('This time is no longer available.');
        $q=$pdo->prepare("SELECT request_id FROM appointment_requests WHERE advisor_id=? AND student_user_id=? AND meeting_date=? AND start_block=? AND end_block=? AND status='pending'");$q->execute([$advisor,$student,$date,$start,$end]);if($q->fetchColumn())throw new AvailabilityConflict('You already requested this time.');
        $q=$pdo->prepare('INSERT INTO appointment_requests (advisor_id,student_user_id,meeting_date,start_block,end_block,meeting_mode,building,room,notes,status) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$advisor,$student,$date,$start,$end,$mode,$mode==='in-person'?$text['building']:null,$mode==='in-person'?$text['room']:null,$text['notes'],'pending']);
        $id=(int)$pdo->lastInsertId();$q=$pdo->prepare('SELECT * FROM appointment_requests WHERE request_id=?');$q->execute([$id]);$result=formatAppointment($q->fetch(PDO::FETCH_ASSOC));$pdo->commit();return $result;
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
