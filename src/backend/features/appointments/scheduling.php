<?php
class AppointmentConflict extends RuntimeException {}
function appointmentDatabase(): PDO {
 $path = __DIR__.'/../../config/database_information.php';
 if (!file_exists($path)) throw new RuntimeException('Database configuration missing.');
 $c = require $path;
 return new PDO("mysql:host={$c['host']};dbname={$c['database']};charset=utf8mb4", $c['username'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function appointmentAccess(array $session, string $role): ?int {
 if (!isset($session['user_id']) || filter_var($session['user_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) return 401;
 return ($session['role']??'')===$role ? null : 403;
}
function appointmentInput(array $input): array {
 $id=filter_var($input['slotId']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $mode=$input['mode']??''; $note=$input['note']??''; $location=$input['location']??'';
 if ($id===false || !in_array($mode,['Online','In person'],true) || !is_string($note) || !is_string($location)) throw new InvalidArgumentException('Choose an available time and meeting type.');
 $note=trim($note); $location=trim($location);
 if (mb_strlen($note)>2000 || mb_strlen($location)>255) throw new InvalidArgumentException('Use 2,000 characters or fewer for your note and 255 for the location.');
 if ($mode==='In person' && $location==='') throw new InvalidArgumentException('Enter the building and room for your meeting request.');
 return ['slotId'=>$id,'mode'=>$mode,'note'=>$note,'location'=>$mode==='Online'?'Online':$location];
}
function availabilityBlocks(array $keys, ?DateTimeImmutable $now=null): array {
 if (!array_is_list($keys) || count($keys)>2520) throw new InvalidArgumentException('Select no more than 90 days of availability.');
 $now??=new DateTimeImmutable('now',new DateTimeZone('UTC')); $end=$now->modify('+90 days'); $blocks=[];
 foreach ($keys as $key) {
  if (!is_string($key) || !preg_match('/^(\d{4}-\d{2}-\d{2}):([0-9]{1,2})$/D',$key,$m) || (int)$m[2]>27) throw new InvalidArgumentException('Invalid availability block.');
  $row=(int)$m[2]; $time=sprintf('%02d:%02d',7+intdiv($row,2),($row%2)*30);
  $start=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$m[1].' '.$time,new DateTimeZone('America/New_York'));
  if (!$start || $start->format('Y-m-d H:i')!==$m[1].' '.$time || $start<=$now || $start>$end) throw new InvalidArgumentException('Choose future times within the next 90 days.');
  $start=$start->setTimezone(new DateTimeZone('UTC'));
  $blocks[$key]=[$start->format('Y-m-d H:i:s'),$start->modify('+30 minutes')->format('Y-m-d H:i:s')];
 }
 return array_values($blocks);
}
function slotPublishAvailability(PDO $pdo,int $advisor,array $keys): void {
 $blocks=availabilityBlocks($keys); $pdo->beginTransaction();
 try {
  $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
  $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='advisor'".$lock);$q->execute([$advisor]);
  if (!$q->fetchColumn()) throw new InvalidArgumentException('Advisor account required.');
  $pdo->prepare('UPDATE advisor_availability SET active=0 WHERE advisor_user_id=? AND starts_at>?')->execute([$advisor,gmdate('Y-m-d H:i:s')]);
  foreach ($blocks as [$start,$end]) {
   $q=$pdo->prepare('SELECT slot_id FROM advisor_availability WHERE advisor_user_id=? AND starts_at=?');$q->execute([$advisor,$start]);$id=$q->fetchColumn();
   if ($id!==false) $pdo->prepare('UPDATE advisor_availability SET active=1 WHERE slot_id=?')->execute([$id]);
   else $pdo->prepare('INSERT INTO advisor_availability(advisor_user_id,starts_at,ends_at,active) VALUES(?,?,?,1)')->execute([$advisor,$start,$end]);
  }
  $pdo->commit();
 } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function slotRequestAppointment(PDO $pdo,int $user,array $input,?string $now=null): int {
 $data=appointmentInput($input);$now??=gmdate('Y-m-d H:i:s');$pdo->beginTransaction();
 try {
  $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
  $q=$pdo->prepare('SELECT advisor_user_id FROM advisor_availability WHERE slot_id=?');$q->execute([$data['slotId']]);$advisor=$q->fetchColumn();
  if ($advisor===false) throw new AppointmentConflict('This time is no longer available. Choose another time.');
  $q=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='advisor'".$lock);$q->execute([$advisor]);
  if (!$q->fetchColumn()) throw new AppointmentConflict('Advisor unavailable.');
  $q=$pdo->prepare('SELECT student_id FROM students WHERE user_id=?'.$lock);$q->execute([$user]);$student=$q->fetchColumn();
  if ($student===false) throw new InvalidArgumentException('Create your student profile before requesting a meeting.');
  $q=$pdo->prepare('SELECT * FROM advisor_availability WHERE slot_id=?'.$lock);$q->execute([$data['slotId']]);$slot=$q->fetch();
  if (!$slot || !$slot['active'] || $slot['starts_at']<=$now) throw new AppointmentConflict('This time is no longer available. Choose another time.');
  $q=$pdo->prepare("SELECT appointment_id FROM appointments WHERE status IN ('Requested','Scheduled') AND (advisor_user_id=? OR student_id=?) AND starts_at<? AND ends_at>?".$lock);$q->execute([$advisor,$student,$slot['ends_at'],$slot['starts_at']]);
  if ($q->fetch()) throw new AppointmentConflict('This time is already reserved or overlaps another appointment. Choose another time.');
  $q=$pdo->prepare("INSERT INTO appointments(advisor_user_id,student_id,slot_id,starts_at,ends_at,status,meeting_mode,location,student_note) VALUES(?,?,?,?,?,'Requested',?,?,?)");
  $q->execute([$advisor,$student,$slot['slot_id'],$slot['starts_at'],$slot['ends_at'],$data['mode'],$data['location'],$data['note']]);
  $id=(int)$pdo->lastInsertId();$pdo->commit();return $id;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function slotDecideAppointment(PDO $pdo,int $advisor,int $id,string $decision): void {
 if (!in_array($decision,['Scheduled','Denied'],true) || $id<1) throw new InvalidArgumentException('Choose accept or deny.');
 $q=$pdo->prepare("UPDATE appointments SET status=? WHERE appointment_id=? AND advisor_user_id=? AND status='Requested' AND starts_at>?");$q->execute([$decision,$id,$advisor,gmdate('Y-m-d H:i:s')]);
 if ($q->rowCount()!==1) throw new AppointmentConflict('This request has already changed or expired. Refresh the requests.');
}

require_once __DIR__ . "/block_scheduling.php";
