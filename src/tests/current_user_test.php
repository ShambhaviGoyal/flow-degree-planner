<?php
require __DIR__ . '/../backend/features/auth/current_user.php';
$failures = 0;
function checkUser(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER, first_name TEXT,
    last_name TEXT, preferred_name TEXT, email TEXT);
CREATE TABLE advisor_profiles (user_id INTEGER, first_name TEXT, last_name TEXT);
INSERT INTO students VALUES (1, 10, 'Alex', 'Morgan', NULL, 'amorgan@buffalo.edu'),
    (2, 11, 'Alexander', 'Smith', 'Alex', 'asmith@buffalo.edu'),
    (3, NULL, 'Email', 'Only', '', 'emailonly@buffalo.edu');
INSERT INTO advisor_profiles VALUES (20, 'Bob', 'Sponge')");

// Bug: navbar shows a name for someone who is not logged in
checkUser(describeCurrentUser([], $pdo) === null, 'nobody logged in returns no user');
checkUser(describeCurrentUser(['user_id'=>5, 'role'=>'hacker'], $pdo) === null, 'an unknown role returns no user');
checkUser(describeCurrentUser(['role'=>'student'], $pdo) === null, 'a session without a user id returns no user');

// Bug: wrong name or role shown
$user = describeCurrentUser(['user_id'=>10, 'role'=>'student', 'email'=>'amorgan@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'Alex Morgan' && $user['role'] === 'student', 'shows a student\'s first and last name');
$user = describeCurrentUser(['user_id'=>11, 'role'=>'student', 'email'=>'asmith@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'Alex', 'prefers a student\'s preferred name');
$user = describeCurrentUser(['user_id'=>12, 'role'=>'student', 'email'=>'emailonly@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'Email Only', 'finds a student profile by email when it is not linked by user id');
$user = describeCurrentUser(['user_id'=>20, 'role'=>'advisor', 'email'=>'bob@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'Bob Sponge' && $user['role'] === 'advisor', 'shows an advisor\'s profile name');
$user = describeCurrentUser(['user_id'=>21, 'role'=>'admin', 'email'=>'admin1@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'admin1' && $user['role'] === 'admin', 'treats admins like advisors');

// Bug: navbar breaks when no name is available
$user = describeCurrentUser(['user_id'=>99, 'role'=>'student', 'email'=>'newstudent@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'newstudent', 'falls back to the email name when no profile exists');
$user = describeCurrentUser(['user_id'=>98, 'role'=>'advisor', 'email'=>'amorgan+advisor@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'amorgan', 'drops the +tag from an email name');
$user = describeCurrentUser(['user_id'=>98, 'role'=>'advisor', 'email'=>''], $pdo);
checkUser($user['displayName'] === 'Flow user', 'uses "Flow user" when there is no email');
$user = describeCurrentUser(['user_id'=>20, 'role'=>'advisor', 'email'=>'bob@buffalo.edu'], null);
checkUser($user['displayName'] === 'bob', 'still works when the database is unavailable');
$pdo->exec('DROP TABLE advisor_profiles');
$user = describeCurrentUser(['user_id'=>20, 'role'=>'advisor', 'email'=>'bob@buffalo.edu'], $pdo);
checkUser($user['displayName'] === 'bob', 'still works when the advisor profile table is missing');

// Bug: injection through the session email
$user = describeCurrentUser(['user_id'=>97, 'role'=>'student', 'email'=>"x' OR '1'='1"], $pdo);
checkUser($user['displayName'] === "x' OR '1'='1", 'does not match other students through an injected email');

echo $failures === 0 ? "All current user tests passed.\n" : "$failures current user test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
