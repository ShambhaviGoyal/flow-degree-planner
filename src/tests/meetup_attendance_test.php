<?php
require_once __DIR__.'/../backend/features/interest-groups/meetup_attendance.php';
require_once __DIR__.'/../backend/features/interest-groups/membership_approval.php';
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
$m=publishInterestGroupMeetup($p,101,1,1,'Robot workshop','Room');$pid=$m['announcement']['post_id'];
publicationCheck(interestGroupMeetupAttendance($p,101,1,$m['meetup_id'])['count']===0,'publisher and availability are not implicitly attending');
$a=interestGroupMeetupAttendance($p,102,1,$m['meetup_id'],true);
publicationCheck($a['attending'] && $a['count']===1 && array_keys($a['attendees'][0])===['student_id','full_name'],'RSVP is authoritative and names-only');
publicationCheck(interestGroupMeetupAttendance($p,102,1,$m['meetup_id'],true)===$a,'repeated RSVP is idempotent');
publicationThrows(fn()=>interestGroupMeetupAttendance($p,103,1,$m['meetup_id'],true),InterestGroupMembershipRequiredException::class,'outsider denied');
publicationThrows(fn()=>interestGroupMeetupAttendance($p,101,1,999,true),InterestGroupMeetupNotFoundException::class,'wrong meetup denied');
publicationCheck(!interestGroupMeetupAttendance($p,102,1,$m['meetup_id'],false)['attending'],'cancel RSVP');
publicationCheck(interestGroupMeetupAttendance($p,102,1,$m['meetup_id'],false)['count']===0,'cancel idempotent');
interestGroupMeetupAttendance($p,102,1,$m['meetup_id'],true);
leaveInterestGroup($p,102,1);publicationCheck(interestGroupMeetupAttendance($p,101,1,$m['meetup_id'])['count']===0,'leaving removes attendance');
$ordinary=createInterestGroupPost($p,101,1,'Newest');
$posts=listInterestGroupPosts($p,1,101);publicationCheck($posts[0]['post_id']===$ordinary['post_id'],'equal timestamps use descending ID');
$page1=listInterestGroupPosts($p,1,101,1,0);$page2=listInterestGroupPosts($p,1,101,1,1);
publicationCheck($page1[0]['post_id']===$ordinary['post_id'] && $page2[0]['post_id']===$pid,'ordering occurs before pagination');
publicationCheck(count(listInterestGroupPosts($p,1,103,1,0))===1,'hidden announcements filtered before public pagination');
mutateInterestGroupPost($p,101,1,$ordinary['post_id'],'Edited');publicationCheck(listInterestGroupPosts($p,1,101)[0]['post_id']===$ordinary['post_id'],'edit preserves position');
$change=['title'=>'Edited event','location'=>'Room 2','starts_at'=>'2099-06-01T12:07:00Z','ends_at'=>'2099-06-01T13:17:00Z'];
manageInterestGroupMeetup($p,101,1,$m['meetup_id'],1,$change);
manageInterestGroupMeetup($p,101,1,$m['meetup_id'],2,null);
$ann=listInterestGroupPosts($p,1,101)[1]['meetup_announcement'];
publicationCheck($ann['title']==='Edited event' && $ann['starts_at']===$change['starts_at'] && $ann['state']==='cancelled','cancel retains latest structured schedule');
publicationThrows(fn()=>interestGroupMeetupAttendance($p,101,1,$m['meetup_id'],true),InterestGroupMeetupNotFoundException::class,'cancelled event cannot RSVP');
$p->exec("UPDATE interest_group_meetup_announcements SET starts_at_utc=NULL,ends_at_utc=NULL,event_title=NULL,event_location=NULL");
publicationCheck(interestGroupAnnouncement($p,'post_id',$pid)['starts_at_utc']==='2099-06-01 12:07:00','old cancelled body recovers exact structured instant without writes');
$p->exec("UPDATE interest_groups SET visibility='Private' WHERE group_id=1");
requestInterestGroupMembership($p,103,1);
publicationThrows(fn()=>reviewInterestGroupRequests($p,103,1,103,'deny'),InterestGroupAdminRequiredException::class,'nonadmin cannot deny');
$r=reviewInterestGroupRequests($p,101,1,103,'deny');publicationCheck($r['denied'] && $r['admission_state']==='none','deny removes pending without membership');
publicationThrows(fn()=>reviewInterestGroupRequests($p,101,1,103,'deny'),InterestGroupMembershipNotFoundException::class,'stale denial safely not found');
requestInterestGroupMembership($p,103,1);reviewInterestGroupRequests($p,101,1,103);
publicationCheck(getInterestGroup($p,103,1)['is_member'],'denied applicant can re-request and be approved');
publicationThrows(fn()=>reviewInterestGroupRequests($p,101,1,103,'deny'),InterestGroupConflictException::class,'late denial cannot remove approved membership');
echo "Attendance/review checks: $checks; failures: $failed\n";exit($failed?1:0);
