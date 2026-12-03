<?php
require_once __DIR__.'/../backend/features/interest-groups/interest_group_meetups.php';
$failed=0; $checks=0;
function publicationCheck(bool $ok,string $label): void {global $failed,$checks;$checks++;if(!$ok)$failed++;echo ($ok?'[PASS] ':'[FAIL] ').$label."\n";}
function publicationThrows(callable $f,string $type,string $label): void {try{$f();publicationCheck(false,$label);}catch(Throwable $e){publicationCheck($e instanceof $type,$label.' ('.get_class($e).')');}}
function publicationFixture(): PDO {
 $p=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->exec('PRAGMA foreign_keys=ON');
 foreach(['interest_groups_sqlite.sql','interest_group_post_interactions_sqlite.sql','interest_group_meetups_sqlite.sql','meetup_publication_sqlite.sql']as$f)$p->exec(file_get_contents(__DIR__.'/fixtures/'.$f));
 $p->exec("INSERT INTO interest_groups(group_id,group_name,interest_name) VALUES(1,'Robotics Club','Robotics'),(2,'Photography Club','Photography');
 INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(1,101,'admin'),(1,102,'member'),(2,103,'admin');
 INSERT INTO interest_group_meetup_slots(slot_id,group_id,starts_at_utc,ends_at_utc) VALUES(1,1,'2099-01-15 15:00:00','2099-01-15 16:00:00'),(2,1,'2099-01-16 15:00:00','2099-01-16 16:00:00'),(3,2,'2099-01-15 15:00:00','2099-01-15 16:00:00');");return $p;
}
function publicationCounts(PDO $p): array {return array_map(fn($t)=>(int)$p->query('SELECT COUNT(*) FROM '.$t)->fetchColumn(),['interest_group_meetups','interest_group_posts','interest_group_meetup_announcements','notifications']);}
$p=publicationFixture();
foreach([[102,1,1,'Meetup','Room',InterestGroupAdminRequiredException::class],[103,1,1,'Meetup','Room',InterestGroupMembershipRequiredException::class],[101,1,3,'Meetup','Room',InterestGroupMeetupSlotNotFoundException::class],[101,1,1,'','Room',InvalidArgumentException::class]]as[$actor,$gid,$slot,$title,$location,$type]) {
 publicationThrows(fn()=>publishInterestGroupMeetup($p,$actor,$gid,$slot,$title,$location),$type,'invalid/unauthorized publication rejected');
 publicationCheck(publicationCounts($p)===[0,0,0,0],'rejection has no side effects');
}
$m=publishInterestGroupMeetup($p,101,1,1,'Robot workshop','Capen 101');$pid=$m['announcement']['post_id'];
publicationCheck(publicationCounts($p)===[1,1,1,2],'publication creates one meetup/post/link and all member notifications');
publicationCheck($p->query('SELECT user_id FROM notifications ORDER BY user_id')->fetchAll(PDO::FETCH_COLUMN)===[1,2],'publisher and member notified; other group excluded');
$post=listInterestGroupPosts($p,1,101)[0];publicationCheck($post['author_student_id']===101 && !$post['can_manage'] && $post['meetup_announcement']===$m['announcement'],'post retrieval includes publisher attribution and managed announcement metadata');
publicationCheck(str_contains($post['body'],'Robot workshop') && str_contains($post['body'],'Capen 101') && str_contains($post['body'],'2099 10:00 AM EST') && str_contains($post['body'],'11:00 AM EST'),'announcement includes full Eastern start/end and location');
publicationCheck(listInterestGroupPosts($p,1,103)===[],'Public nonmember cannot obtain member-only meetup announcement');
publicationThrows(fn()=>interestGroupPostInteraction($p,103,1,$pid,'likes'),InterestGroupMembershipRequiredException::class,'direct likes read cannot bypass announcement access');
foreach([null,'Independent edit']as$body)publicationThrows(fn()=>mutateInterestGroupPost($p,101,1,$pid,$body),InterestGroupPostAuthorRequiredException::class,'announcement cannot be independently deleted/edited');
markNotificationRead($p,1,(int)$p->query('SELECT notification_id FROM notifications WHERE user_id=1')->fetchColumn());
$before=$p->query('SELECT * FROM notifications')->fetchAll(PDO::FETCH_ASSOC);
$again=publishInterestGroupMeetup($p,101,1,1,' Robot workshop ',' Capen 101 ');
publicationCheck($again['replayed'] && $again['meetup_id']===$m['meetup_id'] && $again['announcement']===$m['announcement'] && publicationCounts($p)===[1,1,1,2],'identical retry returns existing records');
publicationCheck($p->query('SELECT * FROM notifications')->fetchAll(PDO::FETCH_ASSOC)===$before,'replay preserves notification read state');
publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Different','Room'),InterestGroupConflictException::class,'conflicting retry cannot overwrite publication');
$p->exec("INSERT INTO interest_group_memberships(group_id,student_id,role) VALUES(1,103,'admin')");
publishInterestGroupMeetup($p,103,1,1,'Robot workshop','Capen 101');
publicationCheck((int)$p->query('SELECT COUNT(*) FROM notifications WHERE user_id=3')->fetchColumn()===0,'new member receives no historical notification on replay');
$changes=['title'=>'Updated workshop','location'=>'https://example.org/room','starts_at'=>'2099-06-01T12:00:00Z','ends_at'=>'2099-06-01T13:00:00Z'];
$updated=manageInterestGroupMeetup($p,103,1,$m['meetup_id'],1,$changes)['meetup'];
$post=listInterestGroupPosts($p,1,102)[0];publicationCheck($updated['announcement']['post_id']===$pid && str_contains($post['body'],'Updated workshop') && str_contains($post['body'],'8:00 AM EDT') && !str_contains($post['body'],'Robot workshop'),'another current admin updates same announcement and DST time');
publicationThrows(fn()=>manageInterestGroupMeetup($p,101,1,$m['meetup_id'],1,$changes),InterestGroupConflictException::class,'stale edit rejected');
$reply=interestGroupPostInteraction($p,102,1,$pid,'comment','Looking forward to it','publication-comment');
manageInterestGroupMeetup($p,103,1,$m['meetup_id'],2,null);
$post=listInterestGroupPosts($p,1,102)[0];publicationCheck(str_starts_with($post['body'],'Cancelled meetup:') && $post['meetup_announcement']['state']==='cancelled' && $post['meetup_announcement']['meetup_id']===null && $post['comment_count']===1,'deletion marks announcement cancelled while preserving comments');
publicationCheck($p->query('SELECT link FROM notifications LIMIT 1')->fetchColumn()===$m['announcement']['link'],'historical notification still targets retained announcement');
publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Robot workshop','Capen 101'),InterestGroupConflictException::class,'cancelled publication cannot be resurrected');
$other=publishInterestGroupMeetup($p,101,1,2,'Robot workshop','Capen 101');publicationCheck($other['meetup_id']!==$m['meetup_id'] && $other['announcement']['post_id']!==$pid,'same details in separate legitimate slot publish independently');
$ordinary=createInterestGroupPost($p,101,1,'Ordinary post');mutateInterestGroupPost($p,101,1,$ordinary['post_id'],'Ordinary edit');publicationCheck(count(listInterestGroupPosts($p,1,103))===3,'current member can read ordinary and announcement posts');
$p->exec('DELETE FROM interest_group_memberships WHERE group_id=1 AND student_id=103');
$p->exec("INSERT INTO interest_group_meetup_slots(slot_id,group_id,starts_at_utc,ends_at_utc) VALUES(4,1,'2099-01-17 15:00:00','2099-01-17 16:00:00')");
$later=publishInterestGroupMeetup($p,101,1,4,'Later workshop','Room');
$q=$p->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=3 AND dedupe_key=?');$q->execute(['group-meetup:'.$later['meetup_id']]);
publicationCheck((int)$q->fetchColumn()===0,'former member receives no new publication notification');
publicationCheck(count(listInterestGroupPosts($p,1,103))===1,'departed member sees only ordinary Public post');
$p->exec("UPDATE interest_groups SET visibility='Private' WHERE group_id=1");publicationThrows(fn()=>listInterestGroupPosts($p,1,103),InterestGroupMembershipRequiredException::class,'private nonmember content remains denied');
$p->exec('DELETE FROM interest_groups WHERE group_id=1');publicationCheck((int)$p->query('SELECT COUNT(*) FROM interest_group_meetup_announcements')->fetchColumn()===0 && (int)$p->query('SELECT COUNT(*) FROM interest_group_posts')->fetchColumn()===0,'group cascade removes managed posts and associations');
foreach(['post','link','notification-first','notification-later']as$failure) {
 $p=publicationFixture();
 $trigger=match($failure){'post'=>"CREATE TRIGGER reject_post BEFORE INSERT ON interest_group_posts BEGIN SELECT RAISE(ABORT,'post failed'); END",'link'=>"CREATE TRIGGER reject_link BEFORE INSERT ON interest_group_meetup_announcements BEGIN SELECT RAISE(ABORT,'link failed'); END",'notification-first'=>"CREATE TRIGGER reject_notice BEFORE INSERT ON notifications BEGIN SELECT RAISE(ABORT,'notification failed'); END",default=>"CREATE TRIGGER reject_notice BEFORE INSERT ON notifications WHEN NEW.user_id=2 BEGIN SELECT RAISE(ABORT,'second notification failed'); END"};
 $p->exec($trigger);publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Meetup','Room'),PDOException::class,$failure.' failure surfaces');
 publicationCheck(publicationCounts($p)===[0,0,0,0] && $p->query('SELECT publication_state FROM interest_group_meetup_slots WHERE slot_id=1')->fetchColumn()==='proposed',$failure.' failure rolls back every record and slot');
 $p->exec('DROP TRIGGER '.match($failure){'post'=>'reject_post','link'=>'reject_link',default=>'reject_notice'});publishInterestGroupMeetup($p,101,1,1,'Meetup','Room');publicationCheck(publicationCounts($p)===[1,1,1,2],'retry after rollback succeeds completely');
}
$p=publicationFixture();$p->exec('DROP TABLE notifications');publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Meetup','Room'),RuntimeException::class,'missing notification schema does not silently succeed');publicationCheck((int)$p->query('SELECT COUNT(*) FROM interest_group_meetups')->fetchColumn()===0,'missing notification schema rolls back');
$p=publicationFixture();$p->exec('DROP TABLE interest_group_meetup_announcements');publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Meetup','Room'),InterestGroupPublicationUnavailableException::class,'missing publication migration fails closed');
$p=publicationFixture();$p->exec("INSERT INTO interest_group_meetups(group_id,selected_slot_id,title,location,starts_at_utc,ends_at_utc) VALUES(1,1,'Legacy','Room','2099-01-15 15:00:00','2099-01-15 16:00:00');UPDATE interest_group_meetup_slots SET publication_state='consumed' WHERE slot_id=1");
publicationThrows(fn()=>publishInterestGroupMeetup($p,101,1,1,'Legacy','Room'),InterestGroupConflictException::class,'legacy publication not backfilled on retry');publicationCheck((int)$p->query('SELECT COUNT(*) FROM interest_group_posts')->fetchColumn()===0,'legacy rows preserved without announcement backfill');
echo "Publication checks: $checks; failures: $failed\n";exit($failed?1:0);
