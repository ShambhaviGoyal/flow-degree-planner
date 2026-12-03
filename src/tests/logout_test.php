<?php
require __DIR__ . '/../backend/features/auth/logout.php';
require __DIR__ . '/../backend/features/courses/course_catalog.php';
$failures = 0;
function checkLogout(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}
session_save_path(sys_get_temp_dir());
// Hold output until the end; printing early would stop sessions from restarting.
ob_start();

foreach (['student', 'advisor'] as $role) {
    session_start();
    $_SESSION = ['user_id'=>5, 'email'=>"$role@buffalo.edu", 'role'=>$role];
    $id = session_id();
    session_write_close();

    // Reopen the saved session the way the next request would.
    session_id($id);
    session_start();
    checkLogout(($_SESSION['role'] ?? '') === $role, "a logged-in $role session exists before logging out");
    endUserSession();
    checkLogout(session_status() === PHP_SESSION_NONE, "ends the session for the $role");
    checkLogout($_SESSION === [], "clears the login details for the $role");

    session_id($id);
    session_start();
    checkLogout(!isset($_SESSION['user_id']), "the old $role session cannot be reused after logging out");
    checkLogout(courseAccessStatus($_SESSION) === 401, "advisor-only pages treat the old $role session as logged out");
    session_destroy();
}

// Logging out again when nobody is logged in must not fail.
endUserSession();
checkLogout(session_status() === PHP_SESSION_NONE, 'logging out with no session does not fail');

echo $failures === 0 ? "All logout tests passed.\n" : "$failures logout test(s) failed.\n";
ob_end_flush();
exit($failures === 0 ? 0 : 1);
