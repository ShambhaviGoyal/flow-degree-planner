<?php
require __DIR__ . '/../backend/features/interest-groups/interest_groups.php';

$failures = 0;
function checkInterestGroup(bool $condition, string $message): void
{
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}

function expectInterestGroupException(string $class, callable $action, string $message): void
{
    try {
        $action();
        checkInterestGroup(false, $message);
    } catch (Throwable $error) {
        checkInterestGroup($error instanceof $class, $message);
    }
}

checkInterestGroup(studentCourseAccessStatus([]) === 401, 'signed-out session is rejected');
checkInterestGroup(studentCourseAccessStatus(['user_id' => 1, 'role' => 'advisor']) === 403, 'advisor is rejected');
checkInterestGroup(studentCourseAccessStatus(['user_id' => 1, 'role' => 'student']) === null, 'student is allowed');
checkInterestGroup(!interestGroupCsrfValid([], 'token'), 'missing CSRF token is rejected');
checkInterestGroup(!interestGroupCsrfValid(['interest_groups_csrf' => 'token'], 'wrong'), 'invalid CSRF token is rejected');
checkInterestGroup(interestGroupCsrfValid(['interest_groups_csrf' => 'token'], 'token'), 'valid CSRF token is accepted');
foreach ([null, 0, -1, 1.5, '0', '1x', '2147483648', []] as $value) {
    checkInterestGroup(parseInterestGroupId($value) === null, 'invalid group ID is rejected');
}
checkInterestGroup(parseInterestGroupId(5) === 5 && parseInterestGroupId('5') === 5, 'positive group ID is accepted');
checkInterestGroup(parseInterestGroupAction('join') === 'join'
    && parseInterestGroupAction('leave') === 'leave', 'membership actions are accepted');
checkInterestGroup(parseInterestGroupAction('delete') === null
    && parseInterestGroupAction([]) === null, 'invalid membership action is rejected');
checkInterestGroup(parseInterestGroupRole('member') === 'member'
    && parseInterestGroupRole('admin') === 'admin', 'valid group roles are accepted');
foreach ([null, '', 'owner', 'Admin', 1, []] as $role) {
    checkInterestGroup(parseInterestGroupRole($role) === null, 'invalid group role is rejected');
}
checkInterestGroup(validateInterestGroupName('  AI Club  ', 'Group name', 150) === 'AI Club', 'name is trimmed');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupName('   ', 'Group name', 150), 'blank name is rejected');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupName('   ', 'Interest name', 100), 'blank interest is rejected');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupName(str_repeat('a', 151), 'Group name', 150), 'long group name is rejected');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupName(str_repeat('a', 101), 'Interest name', 100), 'long interest name is rejected');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupSearch(str_repeat('a', 151)), 'long search is rejected');
checkInterestGroup(validateInterestGroupPostBody("  Hello everyone!  ") === 'Hello everyone!', 'post text is trimmed');
foreach ([null, '', '   ', "\u{2003}"] as $body) {
    expectInterestGroupException(InvalidArgumentException::class,
        fn() => validateInterestGroupPostBody($body), 'empty post is rejected');
}
expectInterestGroupException(InvalidArgumentException::class,
    fn() => validateInterestGroupPostBody(str_repeat('a', 2001)), 'post over 2000 characters is rejected');
checkInterestGroup(mb_strlen(validateInterestGroupPostBody(str_repeat('é', 2000)), 'UTF-8') === 2000,
    'post length counts characters rather than bytes');

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] Database fixture tests require PDO SQLite.\n";
    exit($failures === 0 ? 0 : 1);
}

// Separate, in-memory fixtures avoid modifying any project or shared database.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(file_get_contents(__DIR__ . '/fixtures/interest_groups_sqlite.sql'));

$pdo->exec(file_get_contents(__DIR__ . '/fixtures/interest_group_post_interactions_sqlite.sql'));

checkInterestGroup(studentIdForCourseUser($pdo, 1) === 101, 'student identity resolves from session user ID');
checkInterestGroup(studentIdForCourseUser($pdo, 99) === null, 'unknown user cannot use a fallback student ID');

foreach ([null, 0, -1, true, [], '01', '1.0', 'abc', '9223372036854775808'] as $invalidId) {
    checkInterestGroup(parseInterestGroupPostId($invalidId) === null, 'invalid post ID rejected');
}
checkInterestGroup(parseInterestGroupPostId(1) === 1 && parseInterestGroupPostId('2147483648') === 2147483648,
    'post IDs support positive integers beyond group INT range');

// Isolated mutation group: two admins and one ordinary member.
$mutationGroup = createInterestGroup($pdo, 101, 'Post mutations', 'Testing');
$mutationGroupId = $mutationGroup['group_id'];
$mutationGroupIds = [$mutationGroupId];
joinInterestGroup($pdo, 102, $mutationGroupId);
joinInterestGroup($pdo, 103, $mutationGroupId);
$pdo->exec('UPDATE interest_group_memberships SET role = "admin" WHERE group_id = ' . $mutationGroupId . ' AND student_id = 102');
$original = createInterestGroupPost($pdo, 101, $mutationGroupId, 'Original');
$targetId = $original['post_id'];
$otherPost = createInterestGroupPost($pdo, 102, $mutationGroupId, 'Keep me');
$storedBefore = $pdo->query('SELECT * FROM interest_group_posts WHERE post_id = ' . $targetId)->fetch(PDO::FETCH_ASSOC);
checkInterestGroup($original['author_student_id'] === 101 && $original['can_manage'] === true, 'create response includes session-relative management information');
checkInterestGroup(array_column(listInterestGroupPosts($pdo, $mutationGroupId, 101),null,'post_id')[$targetId]['can_manage'] === true
    && array_column(listInterestGroupPosts($pdo, $mutationGroupId, 102),null,'post_id')[$targetId]['can_manage'] === false,
    'only current author receives management permission, not another admin');
$saved = mutateInterestGroupPost($pdo, 101, $mutationGroupId, $targetId, '  Edited  ');
$storedAfter = $pdo->query('SELECT * FROM interest_group_posts WHERE post_id = ' . $targetId)->fetch(PDO::FETCH_ASSOC);
checkInterestGroup($storedAfter === array_replace($storedBefore, ['body' => 'Edited']), 'update persists only body, retaining ID author group and creation time');
checkInterestGroup($saved['body'] === 'Edited' && $saved['can_manage'] === true
    && array_keys($saved) === array_keys($original), 'update and create share response format');
checkInterestGroup(mutateInterestGroupPost($pdo, 101, $mutationGroupId, $targetId, 'Edited') === $saved,
    'unchanged valid text succeeds');
foreach (['', " \n\t", str_repeat('x', 2001)] as $invalid) {
    expectInterestGroupException(InvalidArgumentException::class,
        fn() => mutateInterestGroupPost($pdo, 101, $mutationGroupId, $targetId, $invalid), 'invalid edit rejected');
}
foreach ([102, 103] as $actor) foreach (['Stolen', null] as $body) {
    expectInterestGroupException(InterestGroupPostAuthorRequiredException::class,
        fn() => mutateInterestGroupPost($pdo, $actor, $mutationGroupId, $targetId, $body),
        'another admin/member cannot edit or delete');
}
foreach (['Wrong group', null] as $body) {
    expectInterestGroupException(InterestGroupPostNotFoundException::class,
        fn() => mutateInterestGroupPost($pdo, 101, $mutationGroupId, $otherPost['post_id'] + 99999, $body), 'missing post rejected');
    $wrongGroup = createInterestGroup($pdo, 101, 'Wrong group ' . ($body ?? 'delete'), 'Testing');
    $mutationGroupIds[] = $wrongGroup['group_id'];
    expectInterestGroupException(InterestGroupPostNotFoundException::class,
        fn() => mutateInterestGroupPost($pdo, 101, $wrongGroup['group_id'], $targetId, $body), 'wrong group/post association rejected');
}
checkInterestGroup(array_column(listInterestGroupPosts($pdo, $mutationGroupId, 103),null,'post_id')[$targetId]['body'] === 'Edited',
    'another member subsequent GET service sees edit and failed requests preserve content');
// Forged identity does not alter the session-to-student resolution used by the controller.
$forgedRequest = ['student_id' => 101, 'author_student_id' => 101, 'user_id' => 1];
$authenticatedSession = ['user_id' => 3, 'role' => 'student'];
$actor = studentIdForCourseUser($pdo, $authenticatedSession['user_id']);
checkInterestGroup($actor !== $forgedRequest['student_id'], 'request identity fields do not supply the authenticated actor');
expectInterestGroupException(InterestGroupPostAuthorRequiredException::class,
    fn() => mutateInterestGroupPost($pdo, $actor, $mutationGroupId, $targetId, 'Forged'), 'forged identity cannot grant author permission');
leaveInterestGroup($pdo, 101, $mutationGroupId);
checkInterestGroup(array_column(listInterestGroupPosts($pdo, $mutationGroupId, 101),null,'post_id')[$targetId]['can_manage'] === false, 'former author receives no management permission');
foreach (['After leaving', null] as $body) {
    expectInterestGroupException(InterestGroupMembershipRequiredException::class,
        fn() => mutateInterestGroupPost($pdo, 101, $mutationGroupId, $targetId, $body), 'former author cannot edit or delete retained post');
}
joinInterestGroup($pdo, 101, $mutationGroupId);
mutateInterestGroupPost($pdo, 101, $mutationGroupId, $targetId, null);
$remaining = listInterestGroupPosts($pdo, $mutationGroupId, 103);
checkInterestGroup(count($remaining) === 1 && $remaining[0]['post_id'] === $otherPost['post_id']
    && $remaining[0]['body'] === 'Keep me', 'deletion persists for another member and preserves unrelated post');

// Restore the empty group fixture expected by the existing listing tests.
foreach ($mutationGroupIds as $id) {
    $statement = $pdo->prepare('DELETE FROM interest_groups WHERE group_id = ?');
    $statement->execute([$id]);
}

$robotics = createInterestGroup($pdo, 102, 'Robotics Club', 'Robotics');
$data = createInterestGroup($pdo, 101, 'Data People', 'Data Science');
checkInterestGroup($data['group_name'] === 'Data People' && $data['is_member']
    && $data['is_admin'] && $data['member_count'] === 1 && $data['matches_interests'],
    'creation adds creator as admin atomically');
checkInterestGroup(count(listInterestGroups($pdo, 101)) === 2
    && listInterestGroups($pdo, 101)[0]['group_id'] === $data['group_id'], 'matching group is prioritized and appears once');
checkInterestGroup(count(listInterestGroups($pdo, 103)) === 2, 'student without interests sees every group');
checkInterestGroup(count(listInterestGroups($pdo, 101, 'ROB')) === 1, 'search matches interest or group name case-insensitively');
checkInterestGroup(count(listInterestGroups($pdo, 101, '%')) === 0, 'search wildcard characters are literal');
checkInterestGroup(count(listInterestGroups($pdo, 101, null, true)) === 1, 'my groups contains only current student membership');
checkInterestGroup(listInterestGroups($pdo, 101, null, true)[0]['joined_at'] !== null, 'my groups includes joined timestamp');
checkInterestGroup(getInterestGroup($pdo, 101, $data['group_id'])['group_id'] === $data['group_id']
    && getInterestGroup($pdo, 101, $data['group_id'])['is_member']
    && getInterestGroup($pdo, 101, $data['group_id'])['is_admin']
    && getInterestGroup($pdo, studentIdForCourseUser($pdo, 1), $data['group_id'])['current_student_id'] === 101,
    'admin detail includes student ID derived from session user');
checkInterestGroup(getInterestGroup($pdo, 103, $data['group_id'])['is_member'] === false
    && getInterestGroup($pdo, 103, $data['group_id'])['is_admin'] === false
    && getInterestGroup($pdo, 103, $data['group_id'])['current_student_id'] === 103,
    'nonmember detail retains their own identity without admin privileges');
checkInterestGroup(!array_key_exists('current_student_id', listInterestGroups($pdo, 101)[0]),
    'current student ID is confined to the group detail response');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => getInterestGroup($pdo, 101, 99999), 'missing individual group is rejected');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => listInterestGroupPosts($pdo, 99999), 'posts for missing group are rejected');

expectInterestGroupException(InterestGroupConflictException::class,
    fn() => createInterestGroup($pdo, 102, '  DATA PEOPLE ', ' data SCIENCE '),
    'normalized duplicate group is rejected');
$sameName = createInterestGroup($pdo, 103, 'Data People', 'Art');
checkInterestGroup($sameName['group_id'] !== $data['group_id'], 'same name under another interest is allowed');
$artPost = createInterestGroupPost($pdo, 103, $sameName['group_id'], 'Art post');
$firstPost = createInterestGroupPost($pdo, 101, $data['group_id'], '  First post  ');
checkInterestGroup($firstPost['body'] === 'First post' && $firstPost['author_name'] === 'Ali Doe',
    'member creates a post with a display name');
checkInterestGroup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_posts WHERE group_id = ' . $data['group_id'])->fetchColumn() === 1,
    'new post persists in the database');
checkInterestGroup(count(listInterestGroupPosts($pdo, $robotics['group_id'])) === 0,
    'post retrieval is scoped to its group');
checkInterestGroup(count(listInterestGroupPosts($pdo, $sameName['group_id'])) === 1
    && listInterestGroupPosts($pdo, $sameName['group_id'])[0]['post_id'] === $artPost['post_id'],
    'posts from another populated group are excluded');
checkInterestGroup(listInterestGroupPosts($pdo, $data['group_id'])[0]['post_id'] === $firstPost['post_id'],
    'another student can retrieve a group post');
expectInterestGroupException(InterestGroupMembershipRequiredException::class,
    fn() => createInterestGroupPost($pdo, 103, $data['group_id'], 'Not a member'),
    'nonmember cannot create a post');
checkInterestGroup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_posts WHERE group_id = ' . $data['group_id'])->fetchColumn() === 1,
    'nonmember rejection does not insert a post');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => createInterestGroupPost($pdo, 101, 99999, 'Missing group'),
    'post to missing group is rejected');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => createInterestGroupPost($pdo, 101, $data['group_id'], '   '),
    'service rejects whitespace-only post');
expectInterestGroupException(PDOException::class,
    fn() => $pdo->exec("INSERT INTO interest_groups (group_name, interest_name) VALUES (' data people ', 'DATA SCIENCE')"),
    'database unique key rejects direct duplicate insert');

joinInterestGroup($pdo, 102, $data['group_id']);
checkInterestGroup(listInterestGroups($pdo, 101, null, false, $data['group_id'])[0]['member_count'] === 2,
    'join updates member count');
$members = listInterestGroupMembers($pdo, 101, $data['group_id']);
checkInterestGroup(count($members) === 2
    && $members[0] === ['student_id' => 101, 'full_name' => 'Alice Doe', 'role' => 'admin']
    && $members[1] === ['student_id' => 102, 'full_name' => 'Bob Smith', 'role' => 'member'],
    'member sees accurate directory with admin first and no private fields');
checkInterestGroup(listInterestGroupMembers($pdo, 102, $robotics['group_id'])
    === [['student_id' => 102, 'full_name' => 'Bob Smith', 'role' => 'admin']],
    'directory includes only members of the requested group');
checkInterestGroup(getInterestGroup($pdo, 102, $data['group_id'])['is_member']
    && !getInterestGroup($pdo, 102, $data['group_id'])['is_admin']
    && getInterestGroup($pdo, studentIdForCourseUser($pdo, 2), $data['group_id'])['current_student_id'] === 102,
    'regular member detail has their own identity and no admin privileges');
expectInterestGroupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMembers($pdo, 103, $data['group_id']), 'nonmember cannot read directory');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => listInterestGroupMembers($pdo, 101, 99999), 'missing group has no directory');
expectInterestGroupException(InterestGroupAdminRequiredException::class,
    fn() => setInterestGroupMemberRole($pdo, 102, $data['group_id'], 102, 'admin'),
    'regular member cannot promote self');
expectInterestGroupException(InterestGroupAdminRequiredException::class,
    fn() => setInterestGroupMemberRole($pdo, 102, $data['group_id'], 101, 'member'),
    'regular member cannot demote an admin');
expectInterestGroupException(InterestGroupAdminRequiredException::class,
    fn() => setInterestGroupMemberRole($pdo, 103, $data['group_id'], 102, 'admin'),
    'nonmember cannot change group roles');
expectInterestGroupException(InterestGroupMembershipNotFoundException::class,
    fn() => setInterestGroupMemberRole($pdo, 101, $data['group_id'], 103, 'admin'),
    'target must belong to the requested group');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => setInterestGroupMemberRole($pdo, 101, 99999, 102, 'admin'),
    'role change rejects missing group');
expectInterestGroupException(InvalidArgumentException::class,
    fn() => setInterestGroupMemberRole($pdo, 101, $data['group_id'], 102, 'owner'),
    'service rejects invalid role');
expectInterestGroupException(InterestGroupConflictException::class,
    fn() => setInterestGroupMemberRole($pdo, 101, $data['group_id'], 101, 'member'),
    'last admin cannot demote self');
expectInterestGroupException(InterestGroupConflictException::class,
    fn() => leaveInterestGroup($pdo, 101, $data['group_id']),
    'last admin cannot leave');
$promoted = setInterestGroupMemberRole($pdo, 101, $data['group_id'], 102, 'admin');
checkInterestGroup($promoted === ['student_id' => 102, 'full_name' => 'Bob Smith', 'role' => 'admin']
    && getInterestGroup($pdo, 102, $data['group_id'])['is_admin'],
    'admin promotes current member and detail reflects new role');
checkInterestGroup(count(array_filter(listInterestGroupMembers($pdo, 101, $data['group_id']),
    fn($member) => $member['role'] === 'admin')) === 2, 'directory shows both admins');
leaveInterestGroup($pdo, 101, $data['group_id']);
checkInterestGroup(!getInterestGroup($pdo, 101, $data['group_id'])['is_member']
    && getInterestGroup($pdo, 102, $data['group_id'])['is_admin'],
    'admin may leave when another admin remains');
joinInterestGroup($pdo, 101, $data['group_id']);
checkInterestGroup(!getInterestGroup($pdo, 101, $data['group_id'])['is_admin'],
    'rejoining a group does not restore admin privileges');
setInterestGroupMemberRole($pdo, 102, $data['group_id'], 101, 'admin');
$demoted = setInterestGroupMemberRole($pdo, 102, $data['group_id'], 101, 'member');
checkInterestGroup($demoted['role'] === 'member'
    && listInterestGroupMembers($pdo, 101, $data['group_id'])[0]['student_id'] === 102
    && !getInterestGroup($pdo, 101, $data['group_id'])['is_admin'],
    'admin demotes another admin and directory sorts remaining admin first');
expectInterestGroupException(InterestGroupConflictException::class,
    fn() => leaveInterestGroup($pdo, 102, $data['group_id']),
    'remaining admin cannot leave while another member remains');
setInterestGroupMemberRole($pdo, 102, $data['group_id'], 101, 'admin');
setInterestGroupMemberRole($pdo, 101, $data['group_id'], 102, 'member');
checkInterestGroup(listInterestGroupMembers($pdo, 101, $data['group_id'])[1]['role'] === 'member',
    'role changes persist and directory returns actual role');
$secondPost = createInterestGroupPost($pdo, 102, $data['group_id'], 'Second post');
checkInterestGroup($secondPost['author_name'] === 'Bob Smith'
    && count(listInterestGroupPosts($pdo, $data['group_id'])) === 2,
    'another member creates a post visible to everyone');
$pdo->exec("UPDATE interest_group_posts SET created_at = '2026-01-02 12:00:00' WHERE post_id = " . $firstPost['post_id']);
$pdo->exec("UPDATE interest_group_posts SET created_at = '2026-01-01 12:00:00' WHERE post_id = " . $secondPost['post_id']);
checkInterestGroup(listInterestGroupPosts($pdo, $data['group_id'])[0]['post_id'] === $firstPost['post_id'],
    'posts sort newest first');
$pdo->exec("UPDATE interest_group_posts SET created_at = '2026-01-01 12:00:00' WHERE group_id = " . $data['group_id']);
$orderedPosts = listInterestGroupPosts($pdo, $data['group_id']);
checkInterestGroup($orderedPosts[0]['post_id'] === $secondPost['post_id']
    && $orderedPosts[1]['post_id'] === $firstPost['post_id'],
    'posts with equal timestamps sort by post ID');
expectInterestGroupException(InterestGroupConflictException::class,
    fn() => joinInterestGroup($pdo, 102, $data['group_id']), 'repeat join is rejected');
expectInterestGroupException(PDOException::class,
    fn() => $pdo->exec('INSERT INTO interest_group_memberships (group_id, student_id) VALUES (' . $data['group_id'] . ', 102)'),
    'database primary key rejects duplicate membership');
expectInterestGroupException(InterestGroupNotFoundException::class,
    fn() => joinInterestGroup($pdo, 103, 99999), 'missing group cannot be joined');

leaveInterestGroup($pdo, 102, $data['group_id']);
checkInterestGroup(listInterestGroups($pdo, 101, null, false, $data['group_id'])[0]['member_count'] === 1
    && count(listInterestGroups($pdo, 102, null, true)) === 1, 'leave removes only caller membership');
expectInterestGroupException(InterestGroupMembershipRequiredException::class,
    fn() => listInterestGroupMembers($pdo, 102, $data['group_id']), 'former member cannot read directory');
checkInterestGroup(count(listInterestGroupPosts($pdo, $data['group_id'])) === 2,
    'leaving a group retains earlier posts');
expectInterestGroupException(InterestGroupMembershipRequiredException::class,
    fn() => createInterestGroupPost($pdo, 102, $data['group_id'], 'After leaving'),
    'former member cannot post');
expectInterestGroupException(InterestGroupMembershipNotFoundException::class,
    fn() => leaveInterestGroup($pdo, 102, $data['group_id']), 'leaving absent membership is rejected');
expectInterestGroupException(InterestGroupConflictException::class,
    fn() => leaveInterestGroup($pdo, 101, $data['group_id']),
    'creator cannot leave when still the last admin');
checkInterestGroup(interestGroupExists($pdo, $data['group_id'])
    && count(listInterestGroups($pdo, 101, null, true)) === 1, 'blocked departure retains group and admin');

// Simulate a membership insert failure to prove the group insert rolls back.
$pdo->exec("CREATE TEMP TRIGGER reject_membership BEFORE INSERT ON interest_group_memberships
    WHEN NEW.student_id = 103 BEGIN SELECT RAISE(ABORT, 'injected membership failure'); END");
expectInterestGroupException(PDOException::class,
    fn() => createInterestGroup($pdo, 103, 'Rollback Club', 'Art'), 'membership failure propagates');
checkInterestGroup(!interestGroupNamesExist($pdo, 'Rollback Club', 'Art'), 'failed creation leaves no group');
$pdo->exec('DROP TRIGGER reject_membership');

$pdo->exec('DELETE FROM students WHERE student_id = 101');
checkInterestGroup(interestGroupExists($pdo, $data['group_id']), 'creator deletion preserves group');
checkInterestGroup(array_column(listInterestGroupPosts($pdo, $data['group_id']),null,'post_id')[$firstPost['post_id']]['author_name'] === 'Former student',
    'student deletion preserves post without exposing a missing author');
checkInterestGroup($pdo->query('SELECT author_student_id FROM interest_group_posts WHERE post_id = ' . $firstPost['post_id'])->fetchColumn() === null,
    'student deletion clears post author foreign key');
$creator = $pdo->query('SELECT created_by_student_id FROM interest_groups WHERE group_id = ' . $data['group_id'])->fetchColumn();
checkInterestGroup($creator === null, 'creator deletion clears creator foreign key');
$pdo->exec('DELETE FROM students WHERE student_id = 102');
checkInterestGroup(listInterestGroups($pdo, 103, null, false, $robotics['group_id'])[0]['member_count'] === 0,
    'student deletion cascades membership');
$pdo->exec('DELETE FROM interest_groups WHERE group_id = ' . $sameName['group_id']);
checkInterestGroup(count(listInterestGroups($pdo, 103, null, true)) === 0,
    'group deletion cascades membership');
checkInterestGroup((int)$pdo->query('SELECT COUNT(*) FROM interest_group_posts WHERE post_id = ' . $artPost['post_id'])->fetchColumn() === 0,
    'group deletion cascades posts');

// A failure while assembling the response must not commit an otherwise valid group.
$pdo->exec('DROP TABLE student_interests');
expectInterestGroupException(PDOException::class,
    fn() => createInterestGroup($pdo, 103, 'Response Failure Club', 'Art'),
    'response read failure propagates');
checkInterestGroup(!interestGroupNamesExist($pdo, 'Response Failure Club', 'Art'),
    'response read failure rolls back group and membership');

echo $failures === 0 ? "All student interest group tests passed.\n" : "$failures student interest group test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
