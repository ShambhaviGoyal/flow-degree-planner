<?php
$controller = realpath(__DIR__ . '/../backend/controllers/advisor-grades/grades.php');
$cases = [
    ['GET', [], 401],
    ['GET', ['user_id' => 1, 'role' => 'student'], 403],
    ['GET', ['user_id' => 1, 'role' => 'admin'], 403],
    ['POST', ['user_id' => 1, 'role' => 'advisor', 'advisor_grades_csrf' => 'expected'], 403],
];
foreach ($cases as [$method, $session, $status]) {
    $code = 'session_start(); $_SESSION=' . var_export($session, true)
        . '; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true)
        . '; register_shutdown_function(function(){ echo "\nSTATUS:".http_response_code(); });'
        . ' require ' . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), $lines, $exit);
    [$body, $actual] = array_pad(explode("\nSTATUS:", implode("\n", $lines)), 2, null);
    if ($exit !== 0 || (int)$actual !== $status || (json_decode($body, true)['success'] ?? null) !== false) {
        throw new RuntimeException("Expected advisor grades $method to return $status");
    }
    echo "[PASS] Advisor grades $method returns $status\n";
}
