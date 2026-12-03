<?php
require_once __DIR__ . '/../backend/features/interest-groups/interest_groups.php';
$failures = 0;
function checkInteraction(bool $ok, string $message): void {
    global $failures;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$ok) $failures++;
}
function rejectsInteraction(string $class, callable $fn, string $message): void {
    try { $fn(); checkInteraction(false, $message); }
    catch (Throwable $e) { checkInteraction($e instanceof $class, $message); }
}
foreach ([null, [], 1, true, "\xFF", '', " \n\t", str_repeat('é', 2001)] as $body) {
    rejectsInteraction(InvalidArgumentException::class, fn() => validateInterestGroupCommentBody($body), 'invalid comment body rejected');
}
checkInteraction(mb_strlen(validateInterestGroupCommentBody(str_repeat('é', 1999)), 'UTF-8') === 1999, '1999 Unicode characters accepted');
checkInteraction(validateInterestGroupCommentBody('  Hello  ') === 'Hello', 'comment trimmed');
checkInteraction(mb_strlen(validateInterestGroupCommentBody(str_repeat('😀', 2000)), 'UTF-8') === 2000, '2000 Unicode code points accepted');
foreach ([null, [], '', 'has space', 'é', str_repeat('a', 65)] as $key) {
    rejectsInteraction(InvalidArgumentException::class, fn() => validateInterestGroupCommentRequestKey($key), 'invalid request key rejected');
}
checkInteraction(validateInterestGroupCommentRequestKey(str_repeat('A', 64)) === str_repeat('A', 64), '64-character key accepted');
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "[SKIP] Interaction database fixtures require PDO SQLite.\n";
    exit($failures ? 1 : 0);
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON;
CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE, first_name TEXT, last_name TEXT, preferred_name TEXT);
CREATE TABLE student_interests (student_id INTEGER, interest_name TEXT);
CREATE TABLE interest_groups (visibility TEXT NOT NULL DEFAULT "Public", group_id INTEGER PRIMARY KEY, version INTEGER NOT NULL DEFAULT 1, group_name TEXT, interest_name TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE interest_group_memberships (group_id INTEGER REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 student_id INTEGER REFERENCES students(student_id) ON DELETE CASCADE, role TEXT DEFAULT "member", joined_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(group_id,student_id));
CREATE TABLE interest_group_posts (post_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 author_student_id INTEGER REFERENCES students(student_id) ON DELETE SET NULL, body TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
INSERT INTO students VALUES (101,1,"Alice","Author",NULL),(102,2,"Bob","Member",NULL),(103,3,"Casey","Admin",NULL),(104,4,"Dana","Nonmember",NULL);
INSERT INTO interest_groups (group_id,group_name,interest_name) VALUES (42,"Test","Testing"),(43,"Other","Testing");
INSERT INTO interest_group_memberships (group_id,student_id,role) VALUES (42,101,"member"),(42,102,"member"),(42,103,"admin"),(43,101,"member");
INSERT INTO interest_group_posts (post_id,group_id,author_student_id,body) VALUES (7,42,101,"Original"),(8,42,102,"Unrelated");');
$pdo->exec('
CREATE TABLE interest_group_membership_requests (
 group_id INTEGER NOT NULL REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 student_id INTEGER NOT NULL REFERENCES students(student_id) ON DELETE CASCADE,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(group_id,student_id));
');
$pdo->exec(file_get_contents(__DIR__ . '/fixtures/interest_group_post_interactions_sqlite.sql'));
$act = fn($student, $op, $body = null, $key = null, $group = 42, $post = 7) => interestGroupPostInteraction($pdo, $student, $group, $post, $op, $body, $key);
$a = $act(102, 'comment', '  Hello  ', 'request-1');
checkInteraction($a['comment']['body'] === 'Hello' && $a['comment']['author_student_id'] === 102 && !$a['replayed'], 'member creates persisted comment with own identity');
rejectsInteraction(PDOException::class, fn() => $pdo->exec("INSERT INTO interest_group_post_comments (post_id,author_student_id,request_key,body) VALUES (7,102,'request-1','Duplicate')"), 'database enforces scoped request-key uniqueness');
$again = $act(102, 'comment', 'Hello', 'request-1');
checkInteraction($again['replayed'] && $again['comment'] === $a['comment'] && $again['comment_count'] === 1, 'normalized retry returns original, no duplicate');
rejectsInteraction(InterestGroupCommentConflictException::class, fn() => $act(102, 'comment', 'Different', 'request-1'), 'key with changed content conflicts');
$b = $act(103, 'comment', str_repeat('😀', 2000), 'request-1');
checkInteraction($b['comment']['author_student_id'] === 103 && $b['comment_count'] === 2, 'nonauthor admin can comment as ordinary member; key scoped by student');
$act(102, 'comment', 'Different post', 'request-1', 42, 8);
checkInteraction($act(101, 'comments')['comment_count'] === 2, 'key scoped by post');
$pdo->exec("UPDATE interest_group_post_comments SET created_at='2026-01-02 12:00:00' WHERE post_id=7");
$pdo->exec("UPDATE interest_group_post_comments SET created_at='2026-01-01 12:00:00' WHERE comment_id=" . $b['comment']['comment_id']);
checkInteraction($act(101, 'comments')['comments'][0]['comment_id'] === $b['comment']['comment_id'], 'older timestamps precede newer comments');
$pdo->exec("UPDATE interest_group_post_comments SET created_at='2026-01-01 12:00:00' WHERE post_id=7");
$comments = $act(101, 'comments')['comments'];
checkInteraction(array_column($comments, 'comment_id') === [$a['comment']['comment_id'], $b['comment']['comment_id']], 'comments order by timestamp then ID');
foreach (['', " \n\t", [], 123, str_repeat('x', 2001)] as $invalid) {
    rejectsInteraction(InvalidArgumentException::class, fn() => $act(102, 'comment', $invalid, 'bad'), 'invalid body never changes stored comments');
}
checkInteraction($act(101, 'comments')['comment_count'] === 2, 'invalid writes preserve comments');
foreach (['comments', 'comment', 'like', 'unlike'] as $op) {
    rejectsInteraction(InterestGroupMembershipRequiredException::class, fn() => $act(104, $op, 'No', 'key'), 'nonmember denied ' . $op);
}
checkInteraction($act(104, 'likes')['can_like'] === false, 'nonmember can read aggregate likes');
foreach (['comment', 'like', 'unlike', 'comments', 'likes'] as $op) {
    rejectsInteraction(InterestGroupPostNotFoundException::class, fn() => $act(101, $op, 'Wrong', 'wrong', 43), 'wrong group/post rejected ' . $op);
    rejectsInteraction(InterestGroupPostNotFoundException::class, fn() => $act(101, $op, 'Missing', 'missing', 42, 999), 'missing post rejected ' . $op);
    rejectsInteraction(InterestGroupNotFoundException::class, fn() => $act(101, $op, 'Missing', 'missing', 999), 'missing group rejected ' . $op);
}
checkInteraction($act(102, 'like')['like_count'] === 1 && $act(102, 'like')['like_count'] === 1, 'PUT-like is idempotent');
rejectsInteraction(PDOException::class, fn() => $pdo->exec('INSERT INTO interest_group_post_likes (post_id,student_id) VALUES (7,102)'), 'database enforces one like per member/post');
checkInteraction($act(103, 'like')['like_count'] === 2, 'admin has one ordinary like');
checkInteraction($act(101, 'likes')['liked_by_me'] === false && $act(102, 'likes')['liked_by_me'] === true, 'viewer selection scoped to viewer');
$posts = listInterestGroupPosts($pdo, 42, 102);
checkInteraction($posts[0]['comment_count'] === 2 && $posts[0]['like_count'] === 2 && $posts[0]['liked_by_me'] && !$posts[0]['can_manage'] && $posts[0]['can_comment'], 'post summaries have unmultipled counts and separate permissions');
$public = listInterestGroupPosts($pdo, 42, 104)[0];
checkInteraction(!$public['can_comment'] && !$public['can_like'] && !isset($public['comments']) && $public['like_count'] === 2, 'public post summary contains no comment contents or author details');
$created = createInterestGroupPost($pdo, 101, 42, 'New');
$updated = mutateInterestGroupPost($pdo, 101, 42, $created['post_id'], 'Updated');
checkInteraction(array_keys($created) === array_keys($updated) && array_keys($created) === array_keys($posts[0]), 'list/create/update share format');
$before = $act(102, 'likes');
leaveInterestGroup($pdo, 102, 42);
checkInteraction($act(101, 'likes')['like_count'] === 2 && $act(101, 'comments')['comment_count'] === 2, 'leaving retains comments and likes');
foreach (['comments', 'comment', 'like', 'unlike'] as $op) {
    rejectsInteraction(InterestGroupMembershipRequiredException::class, fn() => $act(102, $op, 'Hello', 'request-1'), 'departed member denied including replay ' . $op);
}
checkInteraction(!$act(102, 'likes')['can_like'] && $act(102, 'likes')['liked_by_me'], 'departed viewer retains selection without mutation permission');
joinInterestGroup($pdo, 102, 42);
checkInteraction($act(102, 'comment', 'Hello', 'request-1')['replayed'], 'rejoining permits retry of retained comment');
checkInteraction($act(102, 'unlike')['like_count'] === 1 && $act(102, 'unlike')['like_count'] === 1, 'DELETE-like idempotent');
$act(102, 'like');
$pdo->exec('DELETE FROM students WHERE student_id=102');
$deletedAuthor = $act(101, 'comments')['comments'][0];
checkInteraction($deletedAuthor['author_student_id'] === null && $deletedAuthor['author_name'] === 'Former student' && $act(101, 'likes')['like_count'] === 1, 'student deletion retains anonymized comment and removes like');
mutateInterestGroupPost($pdo, 101, 42, 7, null);
checkInteraction((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_comments WHERE post_id=7')->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_likes WHERE post_id=7')->fetchColumn() === 0, 'authorized #190 deletion cascades comments and likes');
checkInteraction((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_comments WHERE post_id=8')->fetchColumn() === 1, 'unrelated post interaction retained');
$pdo->exec('DELETE FROM interest_groups WHERE group_id=42');
checkInteraction((int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_comments')->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM interest_group_post_likes')->fetchColumn() === 0, 'group deletion cascades through posts');
exit($failures ? 1 : 0);
