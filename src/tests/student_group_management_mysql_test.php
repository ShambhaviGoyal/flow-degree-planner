<?php
/** Explicitly opt in to a fresh disposable database. Never reads project credentials. */
require_once __DIR__ . '/../backend/features/interest-groups/interest_group_meetups.php';
$dsn=getenv('FLOW_TEST_MYSQL_DSN') ?: '';
if(!$dsn || getenv('FLOW_TEST_ALLOW_DISPOSABLE')!=='1'){echo "[SKIP] Group MySQL tests require explicit disposable configuration.\n";exit;}
if(!str_starts_with($dsn,'mysql:') || !preg_match('/;dbname=flow193_test_[A-Za-z0-9_]+(?:;|$)/',$dsn))throw new RuntimeException('Disposable flow193_test_ database required.');
function groupMysql(): PDO {return new PDO(getenv('FLOW_TEST_MYSQL_DSN'),getenv('FLOW_TEST_MYSQL_USER')?:'root',getenv('FLOW_TEST_MYSQL_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
if(($argv[1]??'')==='worker'){
 $pdo=groupMysql();$started=microtime(true);$op=$argv[2];
 try{
  $result=match($op){
   'edit'=>manageInterestGroup($pdo,101,42,1,['group_name'=>'Edited','interest_name'=>'Testing']),
   'delete'=>manageInterestGroup($pdo,101,42,1,null),
   'demote'=>setInterestGroupMemberRole($pdo,103,42,101,'member'),
   'leave'=>leaveInterestGroup($pdo,101,42),
   'join'=>joinInterestGroup($pdo,104,42),
   'post'=>createInterestGroupPost($pdo,102,42,'Racing post'),
   'comment'=>interestGroupPostInteraction($pdo,102,42,7,'comment','Racing comment','race-key'),
   'like'=>interestGroupPostInteraction($pdo,102,42,7,'like'),
   'publish'=>publishInterestGroupMeetup($pdo,101,42,7,'Racing meetup','Room'),
   'availability'=>saveInterestGroupMeetupAvailability($pdo,102,42,7,'available'),
   'duplicate'=>manageInterestGroup($pdo,101,42,1,['group_name'=>'Shared pair','interest_name'=>'Shared topic']),
   'duplicate-other'=>manageInterestGroup($pdo,103,43,1,['group_name'=>'Shared pair','interest_name'=>'Shared topic']),
  };
  echo json_encode(['ok'=>true,'result'=>$result,'elapsed'=>microtime(true)-$started,'transaction_open'=>$pdo->inTransaction()]);
 }catch(Throwable $e){echo json_encode(['ok'=>false,'error'=>get_class($e),'code'=>$e->conflictCode??null,'elapsed'=>microtime(true)-$started,'transaction_open'=>$pdo->inTransaction()]);}exit;
}
$pdo=groupMysql();if($pdo->query('SHOW TABLES')->fetchColumn()!==false)throw new RuntimeException('Empty disposable database required.');
$pdo->exec('CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE students (student_id INT PRIMARY KEY,user_id INT UNIQUE,first_name VARCHAR(100),last_name VARCHAR(100),preferred_name VARCHAR(100),email VARCHAR(100)) ENGINE=InnoDB;
CREATE TABLE student_interests (student_id INT,interest_name VARCHAR(100)) ENGINE=InnoDB;');
foreach(['012_create_interest_groups.sql','016_create_interest_group_posts.sql','018_add_interest_group_admin_roles.sql','019_create_interest_group_meetups.sql','029_notifications.sql','030_create_interest_group_post_interactions.sql','047_comment_interactions.sql','042_meetup_management.sql'] as $file)$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/'.$file));
$pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/045_interest_group_visibility.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/046_interest_group_membership_requests.sql'));
$pdo->exec("INSERT INTO users VALUES (1),(2),(3),(4);INSERT INTO students VALUES (101,1,'Alice','Admin',NULL,'alice@test.invalid'),(102,2,'Bob','Member',NULL,'bob@test.invalid'),(103,3,'Casey','Admin',NULL,'casey@test.invalid'),(104,4,'Dana','Nonmember',NULL,'dana@test.invalid');
INSERT INTO student_interests VALUES (101,'Testing'),(102,'Testing');
INSERT INTO interest_groups (group_id,group_name,interest_name,created_by_student_id) VALUES (42,'Target','Testing',101),(43,'Other','Other topic',103);
INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (42,101,'admin'),(42,102,'member'),(42,103,'admin'),(43,103,'admin'),(43,102,'member');");
function mysqlPopulateGroup(PDO $pdo,int $admin,int $id): void {
 $post=createInterestGroupPost($pdo,$admin,$id,'Saved post');interestGroupPostInteraction($pdo,$admin,$id,$post['post_id'],'comment','Saved comment','fixture');interestGroupPostInteraction($pdo,$admin,$id,$post['post_id'],'like');
 foreach([15,16] as $day){$s=createInterestGroupMeetupSlot($pdo,$admin,$id,"2099-01-{$day}T15:00:00Z","2099-01-{$day}T16:00:00Z");saveInterestGroupMeetupAvailability($pdo,102,$id,$s['slot_id'],'available');if($day===16)publishInterestGroupMeetup($pdo,$admin,$id,$s['slot_id'],'Historical meetup','Room');}
}
mysqlPopulateGroup($pdo,101,42);mysqlPopulateGroup($pdo,103,43);
$children=['interest_group_memberships','interest_group_posts','interest_group_post_comments','interest_group_post_likes','interest_group_meetup_slots','interest_group_meetup_availability','interest_group_meetups'];
$tables=[...$children,'users','students','student_interests','notifications'];
$snapshot=fn()=>array_combine($tables,array_map(fn($t)=>$pdo->query('SELECT * FROM '.$t)->fetchAll(PDO::FETCH_ASSOC),$tables));
$before=$snapshot();$pdo->exec(file_get_contents(__DIR__.'/../database/migrations/043_interest_group_version.sql'));
$failed=0;
function mysqlGroupCheck(bool $ok,string $message): void {global $failed;echo ($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;}
mysqlGroupCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_groups WHERE version=1')->fetchColumn()===2 && $snapshot()===$before,'populated migration defaults existing groups to version 1 and preserves graph');
$original=$pdo->query('SELECT * FROM interest_groups WHERE group_id=42')->fetch(PDO::FETCH_ASSOC);
$edited=manageInterestGroup($pdo,103,42,1,['group_name'=>'Renamed','interest_name'=>'New topic'])['group'];
mysqlGroupCheck($edited['version']===2 && $edited['current_student_id']===103 && $snapshot()===$before,'noncreator edit preserves entire associated graph and historical notifications');
$actual=$pdo->query('SELECT * FROM interest_groups WHERE group_id=42')->fetch(PDO::FETCH_ASSOC);
mysqlGroupCheck($actual===array_replace($original,['group_name'=>'Renamed','interest_name'=>'New topic','version'=>2,'normalized_group_name'=>'renamed','normalized_interest_name'=>'new topic']),'MySQL edit changes only supported fields/version and generated normalized names');
$accent=createInterestGroup($pdo,103,'CAFÉ','Accents');
try{manageInterestGroup($pdo,101,42,2,['group_name'=>'cafe','interest_name'=>'accents']);mysqlGroupCheck(false,'MySQL collation duplicate');}catch(InterestGroupDetailConflictException $e){mysqlGroupCheck($e->conflictCode==='duplicate_group','MySQL case/accent-insensitive normalized uniqueness enforced');}
$noticeBefore=$pdo->query('SELECT * FROM notifications')->fetchAll(PDO::FETCH_ASSOC);$usersBefore=$pdo->query('SELECT * FROM students')->fetchAll(PDO::FETCH_ASSOC);
$otherBefore=[];foreach($children as $t){$where=in_array($t,['interest_group_post_comments','interest_group_post_likes'])?'post_id IN (SELECT post_id FROM interest_group_posts WHERE group_id=43)':'group_id=43';$otherBefore[$t]=$pdo->query("SELECT * FROM $t WHERE $where")->fetchAll(PDO::FETCH_ASSOC);}
$targetPosts=$pdo->query('SELECT post_id FROM interest_group_posts WHERE group_id=42')->fetchAll(PDO::FETCH_COLUMN);
manageInterestGroup($pdo,103,42,2,null);
foreach($children as $t){$where=in_array($t,['interest_group_post_comments','interest_group_post_likes'])?'post_id IN ('.implode(',',$targetPosts).')':'group_id=42';mysqlGroupCheck((int)$pdo->query("SELECT COUNT(*) FROM $t WHERE $where")->fetchColumn()===0,'actual MySQL cascade removes '.$t);}
$intact=true;foreach($children as $t){$where=in_array($t,['interest_group_post_comments','interest_group_post_likes'])?'post_id IN (SELECT post_id FROM interest_group_posts WHERE group_id=43)':'group_id=43';$intact=$intact&&$pdo->query("SELECT * FROM $t WHERE $where")->fetchAll(PDO::FETCH_ASSOC)===$otherBefore[$t];}
mysqlGroupCheck($intact && $pdo->query('SELECT * FROM students')->fetchAll(PDO::FETCH_ASSOC)===$usersBefore && $pdo->query('SELECT * FROM notifications')->fetchAll(PDO::FETCH_ASSOC)===$noticeBefore,'unrelated graph, students and historical notifications survive real group cascade');

function startGroupWorker(string $op): array {$process=proc_open([PHP_BINARY,__FILE__,'worker',$op],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);return [$process,$pipes];}
function finishGroupWorker(array $worker): array {[$process,$pipes]=$worker;$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($process)!==0)throw new RuntimeException($error.$out);return json_decode($out,true,512,JSON_THROW_ON_ERROR);}
function resetGroupMysql(PDO $pdo): void {
 foreach(['edit','delete','demote','leave','join','post','comment','like','publish','availability','duplicate'] as $trigger)$pdo->exec('DROP TRIGGER IF EXISTS slow_group_'.$trigger);
 $pdo->exec("DELETE FROM interest_groups WHERE group_id=42;UPDATE interest_groups SET group_name='Other',interest_name='Other topic',version=1 WHERE group_id=43;
 INSERT INTO interest_groups (group_id,group_name,interest_name,created_by_student_id) VALUES (42,'Target','Testing',101);
 INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (42,101,'admin'),(42,102,'member'),(42,103,'admin');
 INSERT INTO interest_group_posts (post_id,group_id,author_student_id,body) VALUES (7,42,102,'Race source');
 INSERT INTO interest_group_meetup_slots (slot_id,group_id,starts_at_utc,ends_at_utc) VALUES (7,42,'2099-04-01 12:00:00','2099-04-01 13:00:00');");
}
$pairs=[['edit','edit'],['edit','delete'],['delete','edit'],['demote','edit'],['edit','demote'],['demote','delete'],['delete','demote'],['leave','edit'],['edit','leave'],['leave','delete'],['delete','leave']];
foreach(['join','post','comment','like','publish','availability'] as $op){$pairs[]=[$op,'delete'];$pairs[]=['delete',$op];}
foreach($pairs as [$first,$second]){
 resetGroupMysql($pdo);
 [$table,$event]=match($first){'edit'=>['interest_groups','UPDATE'],'delete'=>['interest_groups','DELETE'],'demote'=>['interest_group_memberships','UPDATE'],'leave'=>['interest_group_memberships','DELETE'],'join'=>['interest_group_memberships','INSERT'],'post'=>['interest_group_posts','INSERT'],'comment'=>['interest_group_post_comments','INSERT'],'like'=>['interest_group_post_likes','INSERT'],'publish'=>['interest_group_meetups','INSERT'],'availability'=>['interest_group_meetup_availability','INSERT']};
 $pdo->exec("CREATE TRIGGER slow_group_$first BEFORE $event ON $table FOR EACH ROW DO SLEEP(1.5)");
 $a=startGroupWorker($first);$sleeping=false;
 for($i=0;$i<100;$i++){if((int)$pdo->query("SELECT COUNT(*) FROM information_schema.processlist WHERE STATE='User sleep'")->fetchColumn()>0){$sleeping=true;break;}usleep(10000);}
 $b=startGroupWorker($second);$one=finishGroupWorker($a);$two=finishGroupWorker($b);
 $expected=match(true){$first==='edit'&&in_array($second,['edit','delete'])=>InterestGroupDetailConflictException::class,$first==='demote'=>InterestGroupAdminRequiredException::class,$first==='leave'=>InterestGroupMembershipRequiredException::class,$first==='delete'=>InterestGroupNotFoundException::class,default=>null};
 mysqlGroupCheck($sleeping && $one['ok'] && $two['elapsed']>0.3 && !$one['transaction_open'] && !$two['transaction_open'] && ($expected?(!$two['ok']&&$two['error']===$expected):$two['ok']),"$first before $second coordinates authorization/version and commits or rolls back before responding");
 if($first==='delete'||$second==='delete'){
  $exists=(int)$pdo->query('SELECT COUNT(*) FROM interest_groups WHERE group_id=42')->fetchColumn();
  if(($one['ok']&&$first==='delete')||($two['ok']&&$second==='delete'))mysqlGroupCheck($exists===0 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_posts WHERE group_id=42')->fetchColumn()===0 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_memberships WHERE group_id=42')->fetchColumn()===0,'committed deletion leaves no racing post or membership');
 }
}
resetGroupMysql($pdo);
$a=startGroupWorker('duplicate');$b=startGroupWorker('duplicate-other');$one=finishGroupWorker($a);$two=finishGroupWorker($b);
mysqlGroupCheck(($one['ok']&&($two['code']??'')==='duplicate_group')||($two['ok']&&($one['code']??'')==='duplicate_group'),'concurrent duplicate pair across different group locks has one winner and one duplicate conflict');
resetGroupMysql($pdo);
// Fixtures remain for optional HTTP verification; caller destroys the disposable database.
exit($failed?1:0);
