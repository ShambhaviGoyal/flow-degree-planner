<?php
// Public signup rejects malformed input before opening a database connection.
$controller = realpath(__DIR__ . '/../backend/controllers/student-registration/student-create-account.php');
$cases = [
    ['{', 'token', 422],
    ['null', 'token', 422],
    [json_encode(['email' => 'student@example.com', 'password' => 'SecurePass123!']), 'token', 422],
    [json_encode(['email' => 'student@buffalo.edu', 'password' => ['bad']]), 'token', 422],
    [json_encode(['email' => 'student@buffalo.edu', 'password' => 'short']), 'token', 422],
    ['{}', 'wrong-token', 403],
];
$failures = 0;
foreach ($cases as [$profile, $token, $expected]) {
    $code = 'session_start(); $_SESSION=["account_csrf"=>"token"];'
        . '$_SERVER["REQUEST_METHOD"]="POST";'
        . '$_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true) . ';'
        . '$_POST["profile"]=' . var_export($profile, true) . ';'
        . 'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();}); require '
        . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d '
        . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r '
        . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    $body = json_decode($parts[0], true);
    $ok = $exit === 0 && (int)($parts[1] ?? 0) === $expected
        && ($body['success'] ?? null) === false && !empty($body['message']);
    echo ($ok ? '[PASS] ' : '[FAIL] ') . "invalid signup request returns JSON $expected\n";
    $failures += !$ok;
}
exit($failures ? 1 : 0);
