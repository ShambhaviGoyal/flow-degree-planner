<?php
require_once __DIR__ . '/../backend/features/interest-groups/meetup_attendance.php';
$dsn=getenv('FLOW_TEST_MYSQL_DSN') ?: '';
if (!$dsn || getenv('FLOW_TEST_ALLOW_DISPOSABLE') !== '1') { echo "[SKIP] Meetup MySQL tests require explicit disposable database configuration.\n"; exit; }
if (!str_starts_with($dsn,'mysql:') || !preg_match('/;dbname=flow196_test_[A-Za-z0-9_]+(?:;|$)/',$dsn)) throw new RuntimeException('Disposable flow196_test_ database required.');
function managementDb(): PDO { return new PDO(getenv('FLOW_TEST_MYSQL_DSN'),'root',getenv('FLOW_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]); }
if (($argv[1]??'')==='worker') {
 $pdo=managementDb();$start=microtime(true);
 try {
  $op=$argv[2];
  $r=match($op) {
   'rsvp'=>interestGroupMeetupAttendance($pdo,102,42,1,true),
   'cancel-rsvp'=>interestGroupMeetupAttendance($pdo,102,42,1,false),
   'publish'=>publishInterestGroupMeetup($pdo,101,42,2,'Meetup','Room'),
   'availability'=>saveInterestGroupMeetupAvailability($pdo,102,42,2,'available'),
   'demote'=>setInterestGroupMemberRole($pdo,103,42,101,'member'),
   default=>manageInterestGroupMeetup($pdo,101,42,2,1,$op==='delete'?null:['title'=>'Edit','location'=>'Room','starts_at'=>'2099-01-01T12:00:00Z','ends_at'=>'2099-01-01T13:00:00Z'])
  };
  echo json_encode(['result'=>$r,'elapsed'=>microtime(true)-$start]);
 } catch(Throwable $e) {echo json_encode(['error'=>get_class($e),'elapsed'=>microtime(true)-$start]);} exit;
}
$pdo=managementDb();if($pdo->query('SHOW TABLES')->fetchColumn()!==false)throw new RuntimeException('Empty database required.');
$pdo->exec('CREATE TABLE users(id INT PRIMARY KEY) ENGINE=InnoDB; INSERT INTO users VALUES(1),(2),(3)');
$pdo->exec('CREATE TABLE students (student_id INT PRIMARY KEY,user_id INT,first_name VARCHAR(50),last_name VARCHAR(50),preferred_name VARCHAR(50)) ENGINE=InnoDB;');
foreach(['012_create_interest_groups.sql','018_add_interest_group_admin_roles.sql','019_create_interest_group_meetups.sql','016_create_interest_group_posts.sql','029_notifications.sql'] as $f)$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/'.$f));
$pdo->exec("INSERT INTO students VALUES (101,1,'Alice','Admin',NULL),(102,2,'Bob','Member',NULL),(103,3,'Other','Admin',NULL);
INSERT INTO interest_groups (group_id,group_name,interest_name) VALUES (42,'Test','Testing');
INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (42,101,'admin'),(42,102,'member'),(42,103,'admin');
INSERT INTO interest_group_meetup_slots (slot_id,group_id,starts_at_utc,ends_at_utc) VALUES (1,42,'2099-01-01 12:00:00','2099-01-01 13:00:00');
INSERT INTO interest_group_meetups (meetup_id,group_id,selected_slot_id,title,location,starts_at_utc,ends_at_utc) VALUES (1,42,1,'Old','Room','2099-01-01 12:00:00','2099-01-01 13:00:00');
INSERT INTO interest_group_meetup_availability (slot_id,group_id,student_id,status) VALUES (1,42,102,'available');");
$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/042_meetup_management.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/055_interest_group_meetup_announcements.sql'));
// Seed genuine pre-056 publication rows, including a previously cancelled event.
$pdo->exec("INSERT INTO interest_groups(group_id,group_name,interest_name) VALUES(43,'Snapshot migration','Migration');
 INSERT INTO interest_group_meetup_slots(slot_id,group_id,starts_at_utc,ends_at_utc,publication_state) VALUES
 (40,43,'2099-01-15 15:07:19','2099-01-15 16:17:21','consumed'),(41,43,'2099-01-16 15:00:00','2099-01-16 16:00:00','consumed');
 INSERT INTO interest_group_meetups(meetup_id,group_id,selected_slot_id,title,location,starts_at_utc,ends_at_utc) VALUES(40,43,40,'Current title','Current room','2099-01-15 15:07:19','2099-01-15 16:17:21');
 INSERT INTO interest_group_posts(post_id,group_id,author_student_id,body) VALUES(40000,43,101,'Existing active post');
 INSERT INTO interest_group_meetup_announcements(source_slot_id,group_id,meetup_id,post_id,publication_title,publication_location) VALUES(40,43,40,40000,'Original title','Original room')");
$q=$pdo->prepare('INSERT INTO interest_group_posts(post_id,group_id,author_student_id,body) VALUES(40001,43,101,?)');
$q->execute([interestGroupMeetupAnnouncementBody(['title'=>'Cancelled current','location'=>'Old room','starts_at'=>'2099-01-15T15:47:00Z','ends_at'=>'2099-01-15T16:47:00Z'],true)]);
$pdo->exec("INSERT INTO interest_group_meetup_announcements(source_slot_id,group_id,meetup_id,post_id,publication_title,publication_location,state) VALUES(41,43,NULL,40001,'Original cancelled title','Original room','cancelled')");
$before056=array_map(fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_groups','interest_group_meetups','interest_group_posts','interest_group_meetup_announcements','notifications']);
$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/056_meetup_attendance.sql'));
$failed=0;
function managementCheck($ok,$message){global $failed;echo ($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;}
managementCheck($pdo->query('SELECT publication_state FROM interest_group_meetup_slots WHERE slot_id=1')->fetchColumn()==='consumed' && (int)$pdo->query('SELECT version FROM interest_group_meetups WHERE meetup_id=1')->fetchColumn()===1 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_availability')->fetchColumn()===1,'populated migration backfills without removing availability');
$active=interestGroupAnnouncement($pdo,'post_id',40000);
managementCheck($active['event_title']==='Current title' && $active['publication_title']==='Original title' && $active['starts_at_utc']==='2099-01-15 15:07:19'
 && $before056===array_map(fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_groups','interest_group_meetups','interest_group_posts','interest_group_meetup_announcements','notifications'])
 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_rsvps')->fetchColumn()===0,'056 populated migration preserves rows/replay keys and copies exact current schedule without implicit RSVP');
$cancelled=interestGroupAnnouncement($pdo,'post_id',40001);
managementCheck($cancelled['state']==='cancelled' && $cancelled['event_title']==='Cancelled current' && $cancelled['starts_at_utc']==='2099-01-15 15:47:00'
 && $pdo->query('SELECT starts_at_utc FROM interest_group_meetup_announcements WHERE post_id=40001')->fetchColumn()===null,'056 retains cancelled legacy rows and read-only recovery does not backfill guessed data');
$rsvpDdl=$pdo->query('SHOW CREATE TABLE interest_group_meetup_rsvps')->fetch(PDO::FETCH_NUM)[1];
managementCheck(str_contains($rsvpDdl,'PRIMARY KEY (`meetup_id`,`student_id`)') && substr_count($rsvpDdl,'ON DELETE CASCADE')===2 && str_contains($rsvpDdl,'ENGINE=InnoDB'),'native RSVP schema enforces per-member uniqueness and both lifecycle cascades');
$pdo->exec('DELETE FROM interest_groups WHERE group_id=43');
function managementWorker($op){$p=proc_open([PHP_BINARY,__FILE__,'worker',$op],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);return [$p,$pipes];}
function managementResult($worker){[$p,$pipes]=$worker;$s=stream_get_contents($pipes[1]);$e=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($e);return json_decode($s,true,512,JSON_THROW_ON_ERROR);}
foreach ([['publish','publish'],['edit','edit'],['edit','delete'],['delete','edit'],['publish','availability'],['availability','publish'],['publish','demote'],['demote','publish'],['edit','demote'],['demote','edit'],['delete','demote'],['demote','delete']] as [$first,$second]) {
 foreach(['slow_publish','slow_availability','slow_edit','slow_delete','slow_demote'] as $trigger)$pdo->exec('DROP TRIGGER IF EXISTS '.$trigger);
 $pdo->exec("DELETE FROM interest_group_posts;DELETE FROM notifications;DELETE FROM interest_group_meetups WHERE meetup_id=2;DELETE FROM interest_group_meetup_slots WHERE slot_id=2;UPDATE interest_group_memberships SET role='admin' WHERE group_id=42 AND student_id=101;
 INSERT INTO interest_group_meetup_slots (slot_id,group_id,starts_at_utc,ends_at_utc) VALUES (2,42,'2099-01-01 12:00:01','2099-01-01 13:00:01');");
 if(in_array($first,['edit','delete'],true)||in_array($second,['edit','delete'],true)) {
  $pdo->exec("UPDATE interest_group_meetup_slots SET publication_state='consumed' WHERE slot_id=2;
  INSERT INTO interest_group_meetups (meetup_id,group_id,selected_slot_id,title,location,starts_at_utc,ends_at_utc) VALUES (2,42,2,'Current','Room','2099-01-01 12:00:00','2099-01-01 13:00:00');");
 }
 $table=match($first){'publish','edit','delete'=>'interest_group_meetups','availability'=>'interest_group_meetup_availability',default=>'interest_group_memberships'};
 $event=match($first){'publish','availability'=>'INSERT','delete'=>'DELETE',default=>'UPDATE'};
 $pdo->exec("CREATE TRIGGER slow_$first BEFORE $event ON $table FOR EACH ROW DO SLEEP(1.5)");
 $a=managementWorker($first);$sleep=false;
 for($i=0;$i<100;$i++){if((int)$pdo->query("SELECT COUNT(*) FROM information_schema.processlist WHERE STATE='User sleep'")->fetchColumn()>0){$sleep=true;break;}usleep(10000);}
 $b=managementWorker($second);$one=managementResult($a);$two=managementResult($b);
 $expected=match(true){$first==='demote'=>InterestGroupAdminRequiredException::class,$first==='delete' && $second==='edit'=>InterestGroupMeetupNotFoundException::class,$first==='edit' && in_array($second,['edit','delete'])=>InterestGroupConflictException::class,$first==='publish' && $second==='availability'=>InterestGroupConflictException::class,default=>null};
 if ($first==='publish' && $second==='publish') {
  managementCheck(($two['result']['replayed']??false) && $one['result']['meetup_id']===$two['result']['meetup_id']
   && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_announcements')->fetchColumn()===1
   && (int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===3,
   'concurrent publication creates one announcement and one notification per member');
 }
 managementCheck($sleep && isset($one['result']) && $two['elapsed']>0.3 && ($expected?($two['error']??'')===$expected:isset($two['result'])),"$first before $second serializes and enforces lifecycle/version/permission");
}
foreach(['slow_publish','slow_availability','slow_edit','slow_delete','slow_demote'] as $trigger)$pdo->exec('DROP TRIGGER IF EXISTS '.$trigger);
// Actual migration 055 preserves legacy publication and adds the required native keys.
managementCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetups WHERE meetup_id=1')->fetchColumn()===1
 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_announcements WHERE source_slot_id=1')->fetchColumn()===0,
 '055 preserves legacy meetup without backfill');
$ddl=$pdo->query('SHOW CREATE TABLE interest_group_meetup_announcements')->fetch(PDO::FETCH_NUM)[1];
managementCheck(str_contains($ddl,'ENGINE=InnoDB') && str_contains($ddl,'PRIMARY KEY (`source_slot_id`)')
 && str_contains($ddl,'UNIQUE KEY `uq_meetup_announcement_post`') && str_contains($ddl,'ON DELETE SET NULL')
 && str_contains($ddl,'ON DELETE CASCADE'),'native migration provides publication/post uniqueness and lifecycle foreign keys');
$pdo->exec("UPDATE interest_group_memberships SET role='admin' WHERE student_id=101 AND group_id=42;
 INSERT INTO students VALUES(104,2,'Duplicate','Account',NULL);
 INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(42,104,'member');
 INSERT INTO interest_group_meetup_slots(slot_id,group_id,starts_at_utc,ends_at_utc) VALUES(3,42,'2099-01-02 12:00:00','2099-01-02 13:00:00')");
$counts=fn()=>array_map(fn($t)=>(int)$pdo->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_group_meetups','interest_group_posts','interest_group_meetup_announcements','notifications']);
$before=$counts();
$pdo->exec("CREATE TRIGGER reject_second_notice BEFORE INSERT ON notifications FOR EACH ROW BEGIN IF NEW.user_id=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='isolated notification failure'; END IF; END");
try {publishInterestGroupMeetup($pdo,101,42,3,'Rollback','Room');managementCheck(false,'notification failure surfaces');}
catch(PDOException $e){managementCheck(true,'native notification insert failure surfaces');}
managementCheck($counts()===$before && $pdo->query('SELECT publication_state FROM interest_group_meetup_slots WHERE slot_id=3')->fetchColumn()==='proposed',
 'native partial fanout rolls back meetup, post, association, earlier notification and consumed state');
$pdo->exec('DROP TRIGGER reject_second_notice');
$new=publishInterestGroupMeetup($pdo,101,42,3,'Rollback','Room');
$q=$pdo->prepare('SELECT user_id FROM notifications WHERE dedupe_key=? ORDER BY user_id');$q->execute(['group-meetup:'.$new['meetup_id']]);
managementCheck(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN))===[1,2,3],'native retry notifies publisher and deduplicates account recipients');
$before=$counts();$postId=$new['announcement']['post_id'];
manageInterestGroupMeetup($pdo,101,42,$new['meetup_id'],1,['title'=>'Updated','location'=>'New room','starts_at'=>'2099-01-02T14:00:00Z','ends_at'=>'2099-01-02T15:00:00Z']);
managementCheck(str_contains($pdo->query('SELECT body FROM interest_group_posts WHERE post_id='.$postId)->fetchColumn(),'Updated'),'native edit updates linked post');
manageInterestGroupMeetup($pdo,101,42,$new['meetup_id'],2,null);
managementCheck($pdo->query('SELECT meetup_id FROM interest_group_meetup_announcements WHERE post_id='.$postId)->fetchColumn()===null
 && str_starts_with($pdo->query('SELECT body FROM interest_group_posts WHERE post_id='.$postId)->fetchColumn(),'Cancelled meetup:'),'native cancellation retains announcement and clears deleted meetup reference');
$pdo->exec('CREATE TRIGGER slow_rsvp BEFORE INSERT ON interest_group_meetup_rsvps FOR EACH ROW DO SLEEP(1.5)');
$a=managementWorker('rsvp');$sleep=false;
for($i=0;$i<100;$i++){if((int)$pdo->query("SELECT COUNT(*) FROM information_schema.processlist WHERE STATE='User sleep'")->fetchColumn()>0){$sleep=true;break;}usleep(10000);}
$b=managementWorker('rsvp');$one=managementResult($a);$two=managementResult($b);
managementCheck($sleep && ($one['result']['count']??0)===1 && ($two['result']['count']??0)===1 && $two['elapsed']>0.3 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_rsvps')->fetchColumn()===1,'concurrent real RSVP serializes to one membership-bound row');
$pdo->exec('DROP TRIGGER slow_rsvp');
$one=managementResult(managementWorker('cancel-rsvp'));$two=managementResult(managementWorker('cancel-rsvp'));
managementCheck(($one['result']['count']??-1)===0 && ($two['result']['count']??-1)===0,'native cancellation retries are idempotent');
managementResult(managementWorker('rsvp'));
$pdo->exec('DELETE FROM interest_group_memberships WHERE group_id=42 AND student_id=102');
managementCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_rsvps')->fetchColumn()===0,'native membership FK cascades RSVP on departure');
$pdo->exec('DELETE FROM interest_groups WHERE group_id=42');
managementCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_posts')->fetchColumn()===0
 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_meetup_announcements')->fetchColumn()===0,'native group deletion cascades posts and announcement associations');
exit($failed?1:0);
