<?php
// Exercise real controller guards before any database connection is made.
$controller = realpath(__DIR__ . '/../backend/controllers/degree-programs/imported-catalog.php');
$failures = 0;
$cases = [
    ['GET', [], [], 401, 'Please log in to view imported degree programs.'],
    ['GET', ['user_id' => 1, 'role' => 'student'], [], 403, 'Only advisors and admins can view imported degree programs.'],
    ['POST', ['user_id' => 2, 'role' => 'advisor'], [], 405, 'Method not allowed.'],
    ['DELETE', ['user_id' => 2, 'role' => 'admin'], [], 405, 'Method not allowed.'],
    ['GET', ['user_id' => 2, 'role' => 'advisor'], ['key' => "bad key' OR 1=1"], 422, 'Select a valid imported degree program.'],
    ['GET', ['user_id' => 2, 'role' => 'admin'], ['key' => ['invalid']], 422, 'Select a valid imported degree program.'],
];
foreach ($cases as [$method, $session, $query, $status, $message]) {
    $code = 'session_start(); $_SESSION=' . var_export($session, true) . '; $_GET=' . var_export($query, true) . '; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . '; register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();}); require ' . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r ' . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    $body = json_decode($parts[0], true);
    $ok = $exit === 0 && (int)($parts[1] ?? 0) === $status && ($body['success'] ?? null) === false && ($body['message'] ?? '') === $message;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . "imported catalog $method guard returns $status and exact message\n";
    $failures += !$ok;
}
exit($failures ? 1 : 0);
