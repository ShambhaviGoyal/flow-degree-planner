<?php
$controller = realpath(__DIR__ . '/../backend/controllers/degree-plan/plan.php');
$failures = 0;
$student = ['user_id' => 7, 'role' => 'student', 'degree_plan_csrf' => 'test-token'];
$cases = [
    ['GET', [], [], '', 401], ['POST', [], [], '', 401],
    ['DELETE', $student, [], '', 405],
    ['GET', ['user_id' => 7, 'role' => 'advisor'], [], '', 403],
    ['POST', ['user_id' => 7, 'role' => 'admin'], [], '', 403],
    ['POST', $student, [], '', 403], ['POST', $student, [], 'wrong', 403],
    ['POST', $student, ['action' => 'unknown'], 'test-token', 422],
    ['POST', $student, ['action' => 'remove', 'courseId' => '0'], 'test-token', 422],
    ['POST', $student, ['action' => 'add', 'courseId' => '1', 'term' => 'Fall', 'year' => '2201', 'status' => 'planned'], 'test-token', 422],
];
foreach ($cases as [$method, $session, $post, $token, $status]) {
    $code = 'session_start(); $_SESSION=' . var_export($session, true)
        . '; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true)
        . '; $_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true)
        . '; $_POST=' . var_export($post, true) . ';'
        . 'register_shutdown_function(function(){echo "\\nSTATUS:".http_response_code();});require ' . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r ' . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    $json = json_decode($parts[0], true);
    $ok = $exit === 0 && (int)($parts[1] ?? 0) === $status && ($json['success'] ?? null) === false && is_string($json['message'] ?? null);
    echo ($ok ? '[PASS] ' : '[FAIL] ') . "degree plan $method guard returns $status\n";
    $failures += !$ok;
}
exit($failures ? 1 : 0);
