<?php
require_once __DIR__ . '/../backend/features/interest-groups/interest_group_meetups.php';
if (($argv[1] ?? '') === 'request-worker') {
    $pdo = new PDO(getenv('FLOW_TEST_MYSQL_DSN'), getenv('FLOW_TEST_MYSQL_USER') ?: 'root', getenv('FLOW_TEST_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    requestInterestGroupMembership($pdo, 103, (int)$argv[2]);
    exit;
}
require_once __DIR__.'/../backend/features/interest-groups/membership_approval.php';
$failed = 0;
function visibilityCheck(bool $ok, string $message): void {
    global $failed;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$ok) $failed++;
}
function visibilityReject(string $class, callable $action, string $message): void {
    try { $action(); visibilityCheck(false, $message); }
    catch (Throwable $e) { visibilityCheck($e instanceof $class, $message); }
}
foreach (['Public', 'Private'] as $value) visibilityCheck(validateInterestGroupVisibility($value) === $value, 'accepted visibility ' . $value);
foreach ([null, '', 'public', 'PRIVATE', ' Public ', [], true, 1] as $value) {
    visibilityReject(InvalidArgumentException::class, fn() => validateInterestGroupVisibility($value), 'invalid visibility rejected');
}
$dsn = getenv('FLOW_TEST_MYSQL_DSN') ?: '';
if ($dsn) {
    if (getenv('FLOW_TEST_ALLOW_DISPOSABLE') !== '1' || !preg_match('/^mysql:.*;dbname=flow208_test_[A-Za-z0-9_]+(?:;|$)/', $dsn)) {
        throw new RuntimeException('Explicit empty disposable flow208_test_ database required.');
    }
    $pdo = new PDO($dsn, getenv('FLOW_TEST_MYSQL_USER') ?: 'root', getenv('FLOW_TEST_MYSQL_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($pdo->query('SHOW TABLES')->fetchColumn() !== false) throw new RuntimeException('Empty database required.');
    $pdo->exec('CREATE TABLE students (student_id INT PRIMARY KEY, user_id INT UNIQUE, first_name VARCHAR(100), last_name VARCHAR(100), preferred_name VARCHAR(100)) ENGINE=InnoDB;
        CREATE TABLE student_interests (student_id INT, interest_name VARCHAR(100)) ENGINE=InnoDB;');
    foreach (['012_create_interest_groups.sql', '016_create_interest_group_posts.sql', '018_add_interest_group_admin_roles.sql', '030_create_interest_group_post_interactions.sql','047_comment_interactions.sql', '043_interest_group_version.sql'] as $migration) {
        $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/' . $migration));
    }
    $pdo->exec("INSERT INTO students VALUES (101,1,'Alice','Admin',NULL),(102,2,'Bob','Member',NULL),(103,3,'Casey','Outside',NULL);
        INSERT INTO interest_groups (group_id,group_name,interest_name) VALUES (99,'Legacy','Testing');
        INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (99,101,'admin'),(99,102,'member');");
    $before = $pdo->query('SELECT * FROM interest_group_memberships ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/045_interest_group_visibility.sql'));
    $pdo->exec(file_get_contents(__DIR__ . '/../database/migrations/046_interest_group_membership_requests.sql'));
    visibilityCheck($pdo->query('SELECT visibility FROM interest_groups WHERE group_id=99')->fetchColumn() === 'Public', 'actual MySQL migration preserves legacy groups as Public');
    visibilityCheck($pdo->query('SELECT * FROM interest_group_memberships ORDER BY student_id')->fetchAll(PDO::FETCH_ASSOC) === $before, 'actual MySQL migration preserves memberships and roles');
} else {
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { echo "[SKIP] PDO SQLite required.\n"; exit($failed ? 1 : 0); }
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys=ON');
    foreach (['interest_groups_sqlite.sql', 'interest_group_post_interactions_sqlite.sql', 'interest_group_meetups_sqlite.sql'] as $fixture) $pdo->exec(file_get_contents(__DIR__ . '/fixtures/' . $fixture));
}
$public = createInterestGroup($pdo, 101, 'Public Lab', 'Testing', 'Public');
$private = createInterestGroup($pdo, 101, 'Private Lab', 'Testing', 'Private');
$id = $private['group_id'];
visibilityCheck($private['visibility'] === 'Private' && $private['is_admin'] && $private['is_member'], 'private creation persists and creator is admin');
visibilityCheck(createInterestGroup($pdo, 101, 'Legacy client', 'Testing')['visibility'] === 'Public', 'omitted creation visibility defaults to Public');
visibilityCheck(getInterestGroup($pdo, 103, $id)['visibility'] === 'Private' && !getInterestGroup($pdo, 103, $id)['can_view_content'] && !getInterestGroup($pdo, 103, $id)['can_join'], 'nonmember detail remains discoverable with denied capabilities');
visibilityCheck(count(listInterestGroups($pdo, 103, 'Private Lab')) === 1, 'private group remains searchable');
visibilityReject(InvalidArgumentException::class, fn() => createInterestGroup($pdo, 101, 'Invalid', 'Testing', null), 'explicit invalid create visibility rejected');
visibilityCheck(count(listInterestGroups($pdo, 101, 'Invalid')) === 0, 'invalid create leaves no group');
joinInterestGroup($pdo, 102, $public['group_id']);
visibilityCheck(getInterestGroup($pdo, 102, $public['group_id'])['is_member'], 'public group joins immediately');
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => joinInterestGroup($pdo, 103, $id), 'private immediate join denied');
visibilityCheck(!getInterestGroup($pdo, 103, $id)['is_member'] && !$pdo->inTransaction(), 'private join denial leaves no membership or open transaction');
$post = createInterestGroupPost($pdo, 101, $id, 'Secret post');
interestGroupPostInteraction($pdo, 101, $id, $post['post_id'], 'comment', 'Secret comment', 'secret');
visibilityCheck(count(listInterestGroupPosts($pdo, $id, 101)) === 1, 'private member reads persisted post');
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => listInterestGroupPosts($pdo, $id, 103), 'private post bodies denied');
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => listInterestGroupPosts($pdo, $id), 'absent viewer cannot read private posts');
foreach (['likes', 'comments', 'comment', 'like', 'unlike'] as $op) visibilityReject(InterestGroupMembershipRequiredException::class, fn() => interestGroupPostInteraction($pdo, 103, $id, $post['post_id'], $op, 'No', 'no'), 'private interaction denied ' . $op);
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => listInterestGroupMembers($pdo, 103, $id), 'private roster denied');
if (!$dsn) {
    foreach (['listInterestGroupMeetups', 'listInterestGroupMeetupSlots', 'listInterestGroupMeetupAvailability'] as $fn) visibilityReject(InterestGroupMembershipRequiredException::class, fn() => $fn($pdo, 103, $id), 'private meetup endpoint denied ' . $fn);
}
$details = ['group_name' => 'Private Lab', 'interest_name' => 'Testing', 'visibility' => 'Public'];
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => manageInterestGroup($pdo, 103, $id, 1, $details), 'nonmember update denied');
$updated = manageInterestGroup($pdo, 101, $id, 1, $details)['group'];
visibilityCheck($updated['visibility'] === 'Public' && $updated['version'] === 2 && getInterestGroup($pdo, 103, $id)['can_join'], 'admin visibility update persists on new read');
joinInterestGroup($pdo, 102, $id);
visibilityReject(InterestGroupAdminRequiredException::class, fn() => manageInterestGroup($pdo, 102, $id, 2, [...$details, 'visibility' => 'Private']), 'ordinary member cannot change visibility');
visibilityReject(InvalidArgumentException::class, fn() => manageInterestGroup($pdo, 101, $id, 2, [...$details, 'visibility' => 'invalid']), 'invalid update rejected');
visibilityCheck(getInterestGroup($pdo, 101, $id)['version'] === 2, 'failed updates preserve saved version');
manageInterestGroup($pdo, 101, $id, 2, [...$details, 'visibility' => 'Private']);
visibilityCheck(getInterestGroup($pdo, 102, $id)['is_member'] && count(listInterestGroupPosts($pdo, $id, 102)) === 1, 'Public to Private preserves existing memberships and member access');
manageInterestGroup($pdo, 101, $id, 3, ['group_name' => 'Renamed', 'interest_name' => 'Testing']);
visibilityCheck(getInterestGroup($pdo, 101, $id)['visibility'] === 'Private', 'old edit clients preserve existing Private visibility');
leaveInterestGroup($pdo, 102, $id);
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => listInterestGroupPosts($pdo, $id, 102), 'departed private member loses content access');
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => joinInterestGroup($pdo, 102, $id), 'departed private member cannot bypass approval by rejoining');
$pubPost = createInterestGroupPost($pdo, 101, $public['group_id'], 'Public post');
visibilityCheck(count(listInterestGroupPosts($pdo, $public['group_id'], 103)) === 1 && interestGroupPostInteraction($pdo, 103, $public['group_id'], $pubPost['post_id'], 'likes')['like_count'] === 0, 'public nonmember post and aggregate reads remain available');
visibilityCheck(!$pdo->inTransaction(), 'all service operations close transactions');
$application = requestInterestGroupMembership($pdo, 103, $id);
visibilityCheck($application['admission_state'] === 'pending' && !$application['is_member'] && !$application['can_view_content'], 'private request persists pending without content access');
requestInterestGroupMembership($pdo, 103, $id);
visibilityCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_membership_requests WHERE group_id='.$id)->fetchColumn() === 1, 'retries preserve one request');
visibilityCheck(getInterestGroup($pdo, 103, $id)['admission_state'] === 'pending', 'pending survives a fresh read');
visibilityReject(InterestGroupMembershipRequiredException::class, fn() => listInterestGroupPosts($pdo, $id, 103), 'pending applicant cannot read content');
visibilityReject(InterestGroupConflictException::class, fn() => requestInterestGroupMembership($pdo, 101, $id), 'existing member cannot apply');
visibilityReject(InterestGroupNotFoundException::class, fn() => requestInterestGroupMembership($pdo, 103, 999999), 'nonexistent request target rejected');
if ($dsn) {
    $pdo->exec('DELETE FROM interest_group_membership_requests WHERE group_id='.$id);
    $workers = [];
    for ($n=0; $n<3; $n++) {
        $pipes=[];
        $process=proc_open([PHP_BINARY,__FILE__,'request-worker',(string)$id],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        fclose($pipes[0]); $workers[]=[$process,$pipes];
    }
    foreach ($workers as [$process,$pipes]) {
        $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        visibilityCheck(proc_close($process) === 0, 'concurrent request succeeds: '.$err);
    }
    visibilityCheck((int)$pdo->query('SELECT COUNT(*) FROM interest_group_membership_requests WHERE group_id='.$id)->fetchColumn() === 1, 'concurrent MySQL requests persist exactly one application');
}
$metadata=getInterestGroup($pdo,101,$id);
manageInterestGroup($pdo,101,$id,$metadata['version'],['group_name'=>$metadata['group_name'],'interest_name'=>$metadata['interest_name'],'visibility'=>'Public']);
visibilityCheck(!getInterestGroup($pdo,103,$id)['is_member'], 'visibility change never approves applicant');
visibilityReject(InterestGroupConflictException::class, fn() => requestInterestGroupMembership($pdo,103,$id), 'stale private request rejected after becoming Public');
joinInterestGroup($pdo,103,$id);
visibilityCheck(getInterestGroup($pdo,103,$id)['admission_state'] === 'member' && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_membership_requests WHERE group_id='.$id)->fetchColumn() === 0, 'explicit Public join clears earlier request atomically');
$approvalGroup=createInterestGroup($pdo,101,'Approval fixture','Testing','Private'); $aid=$approvalGroup['group_id'];
requestInterestGroupMembership($pdo,102,$aid);
$queue=reviewInterestGroupRequests($pdo,101,$aid)['requests'];
visibilityCheck(count($queue)===1 && array_keys($queue[0])===['student_id','full_name','created_at'],'admin queue exposes only permitted applicant fields');
foreach ([102,103] as $actor) {
 visibilityReject(InterestGroupAdminRequiredException::class,fn()=>reviewInterestGroupRequests($pdo,$actor,$aid),'nonadmin cannot list queue');
 visibilityReject(InterestGroupAdminRequiredException::class,fn()=>reviewInterestGroupRequests($pdo,$actor,$aid,102),'nonadmin cannot approve');
}
visibilityReject(InterestGroupMembershipNotFoundException::class,fn()=>reviewInterestGroupRequests($pdo,101,$aid,103),'request association required');
$pdo->exec($dsn ? "CREATE TRIGGER fail_request_delete BEFORE DELETE ON interest_group_membership_requests FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture failure'" : "CREATE TRIGGER fail_request_delete BEFORE DELETE ON interest_group_membership_requests BEGIN SELECT RAISE(ABORT,'fixture failure'); END");
visibilityReject(PDOException::class,fn()=>reviewInterestGroupRequests($pdo,101,$aid,102),'request resolution failure rolls back');
visibilityCheck(getInterestGroup($pdo,102,$aid)['admission_state']==='pending','failed approval leaves pending without membership');
$pdo->exec('DROP TRIGGER fail_request_delete');
reviewInterestGroupRequests($pdo,101,$aid,102);
visibilityCheck(reviewInterestGroupRequests($pdo,101,$aid,102)['replayed'] && getInterestGroup($pdo,102,$aid)['admission_state']==='member','approval and retry yield one member');
visibilityCheck(reviewInterestGroupRequests($pdo,101,$aid)['requests']===[] && count(listInterestGroupMembers($pdo,101,$aid))===2,'approved applicant disappears from queue and appears once as member');
createInterestGroupPost($pdo,101,$aid,'Approved content');
visibilityCheck(count(listInterestGroupPosts($pdo,$aid,102))===1,'approved applicant reads private content');
visibilityReject(InterestGroupAdminRequiredException::class,fn()=>reviewInterestGroupRequests($pdo,102,$aid),'ordinary member denied review');
$cg=createInterestGroup($pdo,101,'Comment interactions','Testing','Private');$gid=$cg['group_id'];
// Preserve current membership rules; author and a different admin participate.
$pdo->exec("INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES ($gid,102,'admin')");
$cp=createInterestGroupPost($pdo,101,$gid,'Interaction post');$pid=$cp['post_id'];
$root=interestGroupPostInteraction($pdo,101,$gid,$pid,'comment','Original','root')['comment'];$cid=$root['comment_id'];
$act=fn($who,$op,$body=null,$key=null,$id=null)=>interestGroupPostInteraction($pdo,$who,$gid,$pid,$op,$body,$key,$id??$cid);
visibilityCheck($act(102,'comment-like')['comment']['like_count']===1 && $act(102,'comment-like')['comment']['liked_by_me'],'comment likes persist and duplicate like is idempotent');
visibilityCheck($act(102,'comment-unlike')['comment']['like_count']===0 && $act(102,'comment-unlike')['comment']['like_count']===0,'unlike idempotent');
visibilityCheck($act(101,'likes')['like_count']===0,'post likes independent');
foreach(['comment-edit','comment-delete'] as $op)visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>$act(102,$op,'Stolen'),'other admin cannot mutate author comment');
foreach(['',str_repeat('x',2001)] as $body)visibilityReject(InvalidArgumentException::class,fn()=>$act(101,'comment-edit',$body),'invalid edit rejected');
$edit=$act(101,'comment-edit','  Revised  ')['comment'];
visibilityCheck($edit['comment_id']===$cid && $edit['body']==='Revised' && $edit['author_student_id']===101,'edit preserves identity and persists trimmed body');
$reply=$act(102,'reply','Answer','reply-key')['comment'];$rid=$reply['comment_id'];
visibilityCheck($reply['parent_comment_id']===$cid && $act(102,'reply','Answer','reply-key')['comment']['comment_id']===$rid,'reply parent persists and retry returns one reply');
visibilityReject(InvalidArgumentException::class,fn()=>$act(101,'reply','Nested','nested',$rid),'reply-level parent rejected');
visibilityReject(InterestGroupPostNotFoundException::class,fn()=>$act(101,'reply','Missing','missing',999999),'missing parent rejected');
$otherPost=createInterestGroupPost($pdo,101,$gid,'Other');
visibilityReject(InterestGroupPostNotFoundException::class,fn()=>interestGroupPostInteraction($pdo,101,$gid,$otherPost['post_id'],'reply','Wrong','wrong',$cid),'cross-post parent rejected');
visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>$act(103,'comment-like'),'nonmember cannot interact');
requestInterestGroupMembership($pdo,103,$gid);
visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>$act(103,'comments'),'pending applicant cannot read comments');
$act(102,'comment-edit','Edited reply',null,$rid);
$deleted=$act(101,'comment-delete')['comment'];
visibilityCheck($deleted['body']==='Comment deleted' && $deleted['author_student_id']===null && $deleted['author_name']===null && !$deleted['can_manage'] && !$deleted['can_like'],'deleted payload hides text and attribution');
visibilityCheck($pdo->query('SELECT body FROM interest_group_post_comments WHERE comment_id='.$cid)->fetchColumn()==='','deletion clears stored text');
foreach(['comment-edit','comment-like','reply'] as $op)visibilityReject(InterestGroupCommentConflictException::class,fn()=>$act(101,$op,'Stale','stale'),'deleted comment rejects stale '.$op);
$comments=$act(102,'comments')['comments'];visibilityCheck(count($comments)===2 && $comments[1]['body']==='Edited reply' && $comments[1]['parent_comment_id']===$cid,'deleted parent retains chronological replies');
$act(102,'comment-delete',null,null,$rid);
visibilityCheck($act(101,'comments')['comments'][1]['is_deleted'],'reply author can delete own reply');
// #209: inspect safe discovery/detail payloads for both outsiders and pending applicants.
foreach ([102,103] as $who) {
 if ($who===102) leaveInterestGroup($pdo,102,$gid);
 $safe=getInterestGroup($pdo,$who,$gid);
 visibilityCheck($safe['group_name']==='Comment interactions' && $safe['visibility']==='Private' && $safe['member_count']===null && !$safe['can_view_content'], 'private safe detail redacts aggregate for nonmember/pending');
 $listed=listInterestGroups($pdo,$who,'Comment interactions');
 visibilityCheck(count($listed)===1 && $listed[0]['member_count']===null && !isset($safe['posts'],$safe['comments'],$safe['members'],$safe['meetups']), 'private search stays discoverable without embedded content');
 foreach (['comments','likes'] as $op) visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>interestGroupPostInteraction($pdo,$who,$gid,$pid,$op),'private direct interaction read denied');
 visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>listInterestGroupPosts($pdo,$gid,$who),'private direct post read denied');
 foreach (['listInterestGroupMeetups','listInterestGroupMeetupSlots','listInterestGroupMeetupAvailability'] as $read) visibilityReject(InterestGroupMembershipRequiredException::class,fn()=>$read($pdo,$who,$gid),'private meetup read denied '.$read);
 visibilityCheck(!$pdo->inTransaction(),'denied read closes owned transaction');
}
visibilityCheck(getInterestGroup($pdo,101,$gid)['member_count']===1,'authorized member retains aggregate');
exit($failed ? 1 : 0);
