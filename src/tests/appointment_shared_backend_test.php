<?php
require __DIR__.'/../backend/features/appointments/scheduling.php';
$failures=0;
function sharedCheck(bool $ok,string $message):void{global $failures;echo($ok?'[PASS] ':'[FAIL] ').$message."\n";$failures+=!$ok;}
function sharedConflict(callable $f,string $message):void{try{$f();sharedCheck(false,$message);}catch(AppointmentConflict $e){sharedCheck(true,$message);}}
function sharedFixture():PDO{
 $p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 $p->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,role TEXT);INSERT INTO users VALUES(1,'advisor'),(2,'student'),(3,'student'),(4,'advisor');CREATE TABLE advisor_availability(advisor_id INTEGER,available_date TEXT,block_index INTEGER,PRIMARY KEY(advisor_id,available_date,block_index));CREATE TABLE advisor_schedules(advisor_id INTEGER PRIMARY KEY,version INTEGER);INSERT INTO advisor_schedules VALUES(1,5);CREATE TABLE appointment_requests(request_id INTEGER PRIMARY KEY,advisor_id INTEGER,student_user_id INTEGER,meeting_date TEXT,start_block INTEGER,end_block INTEGER,status TEXT);");return $p;
}
$date=(new DateTimeImmutable('now',new DateTimeZone('America/New_York')))->modify('+1 day')->format('Y-m-d');
$p=sharedFixture();$q=$p->prepare('INSERT INTO advisor_availability VALUES(?,?,?)');$q->execute([1,$date,4]);
$q=$p->prepare('INSERT INTO appointment_requests VALUES(?,?,?,?,?,?,?)');$q->execute([1,1,2,$date,4,5,'accepted']);$q->execute([2,1,3,$date,4,5,'pending']);
sharedConflict(fn()=>decideAppointment($p,1,2,'Scheduled'),'rejects accepting a companion-API request overlapping a confirmed meeting');
$p=sharedFixture();$p->prepare('INSERT INTO advisor_availability VALUES(?,?,?)')->execute([1,$date,4]);
$q=$p->prepare('INSERT INTO appointment_requests VALUES(?,?,?,?,?,?,?)');$q->execute([1,4,2,$date,4,5,'accepted']);$q->execute([2,1,2,$date,4,5,'pending']);
sharedConflict(fn()=>decideAppointment($p,1,2,'Scheduled'),'rejects accepting a student meeting overlapping another advisor');
$p=sharedFixture();$p->prepare('INSERT INTO appointment_requests VALUES(?,?,?,?,?,?,?)')->execute([1,1,2,$date,4,5,'pending']);
sharedConflict(fn()=>decideAppointment($p,1,1,'Scheduled'),'rejects accepting a request after its availability was withdrawn');
$p=sharedFixture();$p->prepare('INSERT INTO advisor_availability VALUES(?,?,?)')->execute([1,$date,4]);$p->prepare('INSERT INTO appointment_requests VALUES(?,?,?,?,?,?,?)')->execute([1,1,2,$date,4,5,'accepted']);
sharedConflict(fn()=>publishAvailability($p,1,[]),'keeps availability used by confirmed meetings');
sharedCheck((int)$p->query('SELECT COUNT(*) FROM advisor_availability')->fetchColumn()===1,'failed publication leaves availability unchanged');
$p=sharedFixture();publishAvailability($p,1,[$date.':4']);
sharedCheck((int)$p->query('SELECT version FROM advisor_schedules WHERE advisor_id=1')->fetchColumn()===6,'publication advances the companion advisor backend version');
exit($failures?1:0);
