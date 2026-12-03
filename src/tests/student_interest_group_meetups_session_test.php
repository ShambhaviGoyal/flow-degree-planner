<?php
$slotsController = realpath(__DIR__ . '/../backend/controllers/interest-groups/meetup-slots.php');
$availabilityController = realpath(__DIR__ . '/../backend/controllers/interest-groups/meetup-availability.php');
$meetupsController = realpath(__DIR__ . '/../backend/controllers/interest-groups/meetups.php');
$student = ['user_id' => 7, 'role' => 'student', 'interest_groups_csrf' => 'test-token'];
$cases = [];
foreach ([$slotsController, $availabilityController, $meetupsController] as $controller) {
    $writeMethod = $controller === $availabilityController ? 'PUT' : 'POST';
    $unsupported = $controller === $availabilityController ? 'POST' : 'PUT';
    $cases[] = [$controller, $unsupported, $student, [], '', 405];
    $cases[] = [$controller, 'GET', [], ['group_id' => '1'], '', 401];
    $cases[] = [$controller, $writeMethod, [], [], '', 401];
    $cases[] = [$controller, 'GET', ['user_id' => 7, 'role' => 'advisor'], ['group_id' => '1'], '', 403];
    $cases[] = [$controller, $writeMethod, ['user_id' => 7, 'role' => 'advisor'], [], '', 403];
    $cases[] = [$controller, $writeMethod, $student, [], '', 403];
    $cases[] = [$controller, $writeMethod, $student, [], 'wrong', 403];
    $cases[] = [$controller, 'GET', $student, [], '', 400];
    $cases[] = [$controller, 'GET', $student, ['group_id' => '0'], '', 400];
    $cases[] = [$controller, 'GET', $student, ['group_id' => 'abc'], '', 400];
    $cases[] = [$controller, $writeMethod, $student, [], 'test-token', 400];
}
foreach (['PATCH', 'DELETE'] as $method) {
    $cases[] = [$meetupsController, $method, [], [], '', 401];
    $cases[] = [$meetupsController, $method, ['user_id'=>7,'role'=>'advisor'], [], '', 403];
    $cases[] = [$meetupsController, $method, $student, [], '', 403];
    $cases[] = [$meetupsController, $method, $student, [], 'wrong', 403];
    $cases[] = [$meetupsController, $method, $student, [], 'test-token', 400];
}
$failures = 0;
foreach ($cases as [$controller, $method, $session, $query, $token, $expected]) {
    $code = 'session_start(); $_SESSION=' . var_export($session, true)
        . '; $_SERVER["REQUEST_METHOD"]=' . var_export($method, true)
        . '; $_SERVER["HTTP_X_CSRF_TOKEN"]=' . var_export($token, true)
        . '; $_GET=' . var_export($query, true) . ';'
        . 'register_shutdown_function(function(){echo "\nSTATUS:".http_response_code();}); require '
        . var_export($controller, true) . ';';
    $lines = [];
    exec(escapeshellarg(PHP_BINARY) . ' -d '
        . escapeshellarg('session.save_path=' . sys_get_temp_dir()) . ' -r '
        . escapeshellarg($code), $lines, $exit);
    $parts = explode("\nSTATUS:", implode("\n", $lines));
    $body = json_decode($parts[0], true);
    $ok = $exit === 0 && (int)($parts[1] ?? 0) === $expected
        && ($body['success'] ?? null) === false && is_string($body['message'] ?? null);
    echo ($ok ? '[PASS] ' : '[FAIL] ') . basename($controller) . " $method guard returns $expected\n";
    $failures += !$ok;
}
exit($failures ? 1 : 0);
