<?php
// Exercise request guards without connecting to MySQL or sending email.
$cases = [
    ['student-registration/student-create-account.php', 'POST', 403, 'message'],
    ['student-registration/student-create-account.php', 'DELETE', 405, 'message'],
    ['student-registration/student-register.php', 'GET', 401, 'message'],
    ['student-registration/student-register.php', 'POST', 401, 'message'],
    ['student-registration/student-register.php', 'DELETE', 405, 'message'],
    ['auth/login.php', 'GET', 405, 'message'],
    ['password-recovery/stu-forgot-password.php', 'GET', 405, 'message'],
    ['password-recovery/stu-reset-password.php', 'GET', 405, 'message'],
    ['student-profile/student-profile.php', 'DELETE', 405, 'error'],
    ['student-profile/student-profile.php', 'GET', 401, 'error'],
    ['student-dashboard/student-home.php', 'GET', 401, 'error'],
    ['courses/student-catalog.php', 'GET', 401, 'message'],
    ['courses/student-catalog.php', 'POST', 405, 'message'],
    ['courses/student-favorites.php', 'POST', 401, 'message'],
    ['courses/student-favorites.php', 'GET', 405, 'message'],
    ['database-status.php', 'POST', 405, 'error'],
];
$failures = 0;
foreach ($cases as [$path, $method, $expectedStatus, $messageKey]) {
    $controller = realpath(__DIR__ . '/../backend/controllers/' . $path);
    $code = 'putenv("STUDENT_HOME_DEV_STUDENT_ID");'
        . '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . ';'
        . 'register_shutdown_function(function () { echo "\\nSTATUS:" . http_response_code(); });'
        . 'require ' . var_export($controller, true) . ';';
    $command = escapeshellarg(PHP_BINARY)
        . ' -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir())
        . ' -r ' . escapeshellarg($code);
    $lines = [];
    exec($command, $lines, $exitCode);
    $output = implode("\n", $lines);
    $parts = explode("\nSTATUS:", $output);
    $data = json_decode($parts[0], true);
    $passed = $exitCode === 0 && isset($parts[1])
        && (int) $parts[1] === $expectedStatus
        && is_array($data) && !empty($data[$messageKey]);
    echo ($passed ? '[PASS] ' : '[FAIL] ') . "$method $path returns JSON $expectedStatus\n";
    $failures += $passed ? 0 : 1;
}
exit($failures ? 1 : 0);
