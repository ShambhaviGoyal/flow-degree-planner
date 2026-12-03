<?php
require_once __DIR__ . '/../backend/features/interest-groups/interest_group_meetups.php';
$failed=0;
function groupCheck(bool $ok,string $message): void {global $failed;echo ($ok?'[PASS] ':'[FAIL] ').$message."\n";if(!$ok)$failed++;}
function groupReject(string $class,callable $fn,string $message,?string $code=null): void {
 try{$fn();groupCheck(false,$message);}catch(Throwable $e){groupCheck($e instanceof $class && ($code===null||($e->conflictCode??null)===$code),$message);}
}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "[SKIP] Group management fixtures require PDO SQLite.\n";exit;}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$pdo->exec('PRAGMA foreign_keys=ON');
foreach(['interest_groups_sqlite.sql','interest_group_post_interactions_sqlite.sql','interest_group_meetups_sqlite.sql','meetup_publication_sqlite.sql'] as $file)$pdo->exec(file_get_contents(__DIR__.'/fixtures/'.$file));
$pdo->exec('INSERT INTO students (student_id,user_id,first_name,last_name) VALUES (104,4,"Dana","Outsider");');
$group=createInterestGroup($pdo,101,'Target','Data Science');$id=$group['group_id'];
joinInterestGroup($pdo,102,$id);joinInterestGroup($pdo,103,$id);$pdo->exec('UPDATE interest_group_memberships SET role="admin" WHERE group_id='.$id.' AND student_id=103');
$other=createInterestGroup($pdo,103,'Other','Other topic');$otherId=$other['group_id'];
function populateGroup(PDO $pdo,int $admin,int $id): void {
 $post=createInterestGroupPost($pdo,$admin,$id,'Saved post');interestGroupPostInteraction($pdo,$admin,$id,$post['post_id'],'comment','Saved comment','fixture-key');interestGroupPostInteraction($pdo,$admin,$id,$post['post_id'],'like');
 foreach([15,16] as $day){$slot=createInterestGroupMeetupSlot($pdo,$admin,$id,"2099-01-{$day}T15:00:00Z","2099-01-{$day}T16:00:00Z");saveInterestGroupMeetupAvailability($pdo,$admin,$id,$slot['slot_id'],'available');if($admin===101)saveInterestGroupMeetupAvailability($pdo,102,$id,$slot['slot_id'],'maybe');if($day===16)publishInterestGroupMeetup($pdo,$admin,$id,$slot['slot_id'],'Saved meetup','Room');}
}
populateGroup($pdo,101,$id);populateGroup($pdo,103,$otherId);
createNotification($pdo,2,"group-meetup","Historical target publication","Historical target publication","#/interest-group?group_id=$id","legacy-publication");
$tables=['students','student_interests','interest_group_memberships','interest_group_posts','interest_group_post_comments','interest_group_post_likes','interest_group_meetup_slots','interest_group_meetup_availability','interest_group_meetups','interest_group_meetup_announcements','notifications'];
$snapshot=fn()=>array_combine($tables,array_map(fn($t)=>$pdo->query('SELECT * FROM '.$t)->fetchAll(PDO::FETCH_ASSOC),$tables));
$children=$snapshot();$original=$pdo->query('SELECT * FROM interest_groups WHERE group_id='.$id)->fetch(PDO::FETCH_ASSOC);
groupCheck($group['version']===1 && getInterestGroup($pdo,101,$id)['version']===1,'create/detail default version 1; content changes do not bump it');
$details=['group_name'=>'  Renamed  ','interest_name'=>'  New topic  ','student_id'=>101,'role'=>'owner','created_by_student_id'=>103];
$saved=manageInterestGroup($pdo,103,$id,1,$details)['group'];
groupCheck($saved['version']===2 && $saved['group_name']==='Renamed' && $saved['interest_name']==='New topic' && $saved['current_student_id']===103 && $saved['is_admin'],'noncreator admin gets updated detail response derived from actor');
groupCheck($snapshot()===$children,'edit preserves every associated row, saved interests and notifications');
$after=$pdo->query('SELECT * FROM interest_groups WHERE group_id='.$id)->fetch(PDO::FETCH_ASSOC);
groupCheck($after===array_replace($original,['group_name'=>'Renamed','interest_name'=>'New topic','version'=>2,'normalized_group_name'=>'renamed','normalized_interest_name'=>'new topic']),'only name/topic/version change, preserving identity and creation metadata');
groupCheck(listInterestGroups($pdo,102)[0]['version']===2 && listInterestGroups($pdo,102,null,true)[0]['group_name']==='Renamed','All Groups and My Groups subsequent reads show edits');
foreach([102,104] as $actor)foreach([$details,null] as $edit)groupReject($actor===102?InterestGroupAdminRequiredException::class:InterestGroupMembershipRequiredException::class,fn()=>manageInterestGroup($pdo,$actor,$id,1,$edit),'unauthorized actor denied even with stale version');
foreach([$details,null] as $edit)groupReject(InterestGroupDetailConflictException::class,fn()=>manageInterestGroup($pdo,101,$id,1,$edit),'stale edit/deletion has distinct code','stale_version');
foreach([null,[],123,true,''," \n\t","\xFF",str_repeat('é',151)] as $bad)groupReject(InvalidArgumentException::class,fn()=>manageInterestGroup($pdo,101,$id,2,['group_name'=>$bad,'interest_name'=>'Topic']),'invalid name rejected');
foreach([null,[],123,''," \n\t",str_repeat('😀',101)] as $bad)groupReject(InvalidArgumentException::class,fn()=>manageInterestGroup($pdo,101,$id,2,['group_name'=>'Name','interest_name'=>$bad]),'invalid topic rejected');
groupReject(InterestGroupDetailConflictException::class,fn()=>manageInterestGroup($pdo,101,$id,2,['group_name'=>' other ','interest_name'=>' OTHER TOPIC ']),'duplicate normalized pair distinct from version conflict','duplicate_group');
groupCheck(getInterestGroup($pdo,101,$id)['version']===2 && !$pdo->inTransaction(),'failed requests preserve version and close transaction');
$saved=manageInterestGroup($pdo,101,$id,2,['group_name'=>str_repeat('😀',150),'interest_name'=>str_repeat('é',100)])['group'];groupCheck($saved['version']===3,'exact Unicode boundaries accepted');
$names=['group_name'=>'Other','interest_name'=>'Different topic'];$saved=manageInterestGroup($pdo,101,$id,3,$names)['group'];$saved=manageInterestGroup($pdo,101,$id,4,$names)['group'];groupCheck($saved['version']===5,'same name under another topic and unchanged saves succeed');
$pdo->exec('CREATE TRIGGER reject_group_update BEFORE UPDATE ON interest_groups WHEN NEW.group_name="Force failure" BEGIN SELECT RAISE(ABORT,"forced"); END');
groupReject(PDOException::class,fn()=>manageInterestGroup($pdo,101,$id,5,['group_name'=>'Force failure','interest_name'=>'Topic']),'unexpected write failure propagates after rollback');
groupCheck(getInterestGroup($pdo,101,$id)['version']===5 && !$pdo->inTransaction(),'rollback retains saved details/version');$pdo->exec('DROP TRIGGER reject_group_update');
setInterestGroupMemberRole($pdo,103,$id,101,'member');groupReject(InterestGroupAdminRequiredException::class,fn()=>manageInterestGroup($pdo,101,$id,5,$names),'demoted creator has no special rights');leaveInterestGroup($pdo,101,$id);groupReject(InterestGroupMembershipRequiredException::class,fn()=>manageInterestGroup($pdo,101,$id,5,null),'departed creator has no special rights');
groupCheck(getInterestGroup($pdo,103,$id)['version']===5,'role/departure changes do not bump detail version');
$posts=$pdo->query('SELECT post_id FROM interest_group_posts WHERE group_id='.$id)->fetchAll(PDO::FETCH_COLUMN);
$beforeDelete=$snapshot();$otherBefore=getInterestGroup($pdo,103,$otherId);
$pdo->exec('CREATE TRIGGER reject_group_delete BEFORE DELETE ON interest_groups WHEN OLD.group_id='.$id.' BEGIN SELECT RAISE(ABORT,"forced"); END');
groupReject(PDOException::class,fn()=>manageInterestGroup($pdo,103,$id,5,null),'failed deletion rolls back');groupCheck($snapshot()===$beforeDelete,'failed deletion preserves full graph');$pdo->exec('DROP TRIGGER reject_group_delete');
$deleted=manageInterestGroup($pdo,103,$id,5,null);groupCheck($deleted===['group_id'=>$id],'sole remaining admin may delete entire group');
foreach(['interest_group_memberships','interest_group_posts','interest_group_meetup_slots','interest_group_meetup_availability','interest_group_meetups'] as $table)groupCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE group_id='.$id)->fetchColumn()===0,'cascade removes '.$table);
foreach(['interest_group_post_comments','interest_group_post_likes'] as $table)groupCheck((int)$pdo->query('SELECT COUNT(*) FROM '.$table.' WHERE post_id IN ('.implode(',',$posts).')')->fetchColumn()===0,'cascade removes '.$table);
$remaining=$snapshot();groupCheck($remaining['students']===$beforeDelete['students'] && $remaining['notifications']===$beforeDelete['notifications'],'students and historical notifications remain');
groupCheck(getInterestGroup($pdo,103,$otherId)===$otherBefore && count($remaining['interest_group_post_comments'])===1 && count($remaining['interest_group_post_likes'])===1 && count($remaining['interest_group_meetup_slots'])===2 && count($remaining['interest_group_meetups'])===1,'unrelated fully populated group remains intact');
foreach([fn()=>getInterestGroup($pdo,103,$id),fn()=>manageInterestGroup($pdo,103,$id,5,null),fn()=>listInterestGroupPosts($pdo,$id,103),fn()=>interestGroupPostInteraction($pdo,103,$id,(int)$posts[0],'comments'),fn()=>listInterestGroupMeetups($pdo,103,$id),fn()=>listInterestGroupMembers($pdo,103,$id)] as $read)groupReject(InterestGroupNotFoundException::class,$read,'old group/child request returns not found');
groupCheck(count(listInterestGroups($pdo,103))===1 && count(listInterestGroups($pdo,103,null,true))===1,'deleted group absent from both listings');
exit($failed?1:0);
