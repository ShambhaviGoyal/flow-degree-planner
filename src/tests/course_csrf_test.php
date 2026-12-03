<?php
// CSRF checks: the advisor course controllers are run as separate requests with a real session.
require __DIR__ . '/../backend/features/courses/course_catalog.php';
$failures = 0;
function checkCsrf(bool $condition, string $message): void {
    global $failures;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $message . "\n";
    if (!$condition) $failures++;
}

$savePath = sys_get_temp_dir() . '/course_csrf_' . bin2hex(random_bytes(4));
mkdir($savePath);
$bootstrap = $savePath . '/request.php';
file_put_contents($bootstrap, '<?php
session_save_path(' . var_export($savePath, true) . ');
session_id(getenv("TEST_SESSION_ID"));
$_SERVER["REQUEST_METHOD"] = getenv("TEST_METHOD");
if (getenv("TEST_TOKEN") !== false) $_SERVER["HTTP_X_CSRF_TOKEN"] = getenv("TEST_TOKEN");
$_POST = ["courseId" => "1", "courseCode" => "MGA 201", "title" => "Accounting", "credits" => "3",
    "professor" => "Jane Smith", "meetingTime" => "MWF 9:00 AM", "location" => "Jacobs 101"];
');

// Session files are written by hand: the test process prints results, so it cannot start sessions itself.
function startSession(string $id, string $savePath, array $data): void {
    $contents = '';
    foreach ($data as $key => $value) $contents .= $key . '|' . serialize($value);
    file_put_contents($savePath . '/sess_' . $id, $contents);
}
function sessionValue(string $id, string $savePath, string $key) {
    $contents = (string)@file_get_contents($savePath . '/sess_' . $id);
    return preg_match('/(?:^|;)' . preg_quote($key, '/') . '\|s:\d+:"([^"]*)";/', $contents, $match) ? $match[1] : null;
}
function callController(string $name, string $method, string $sessionId, ?string $token, string $bootstrap): array {
    $env = ['TEST_SESSION_ID' => $sessionId, 'TEST_METHOD' => $method] + ($token !== null ? ['TEST_TOKEN' => $token] : []);
    $command = escapeshellarg(PHP_BINARY) . ' -d display_errors=0 -d auto_prepend_file=' . escapeshellarg($bootstrap)
        . ' ' . escapeshellarg(__DIR__ . '/../backend/controllers/courses/' . $name . '.php');
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + ['PATH' => getenv('PATH')]);
    $output = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($process);
    return json_decode($output, true) ?? ['raw' => $output];
}

$advisor = ['user_id' => 7, 'role' => 'advisor'];
$reload = 'Reload the page and try again.';

// Bug: an advisor's browser can be tricked into changing the catalog from another site
startSession('advisor1', $savePath, $advisor + ['course_management_csrf' => str_repeat('a', 64)]);
$good = str_repeat('a', 64);
foreach (['add-course', 'update-course', 'delete-course', 'requirements', 'import-csv'] as $endpoint) {
    $noToken = callController($endpoint, 'POST', 'advisor1', null, $bootstrap);
    checkCsrf(($noToken['message'] ?? '') === $reload, "$endpoint rejects a request with no token");
    $wrong = callController($endpoint, 'POST', 'advisor1', str_repeat('b', 64), $bootstrap);
    checkCsrf(($wrong['message'] ?? '') === $reload, "$endpoint rejects a wrong token");
    $empty = callController($endpoint, 'POST', 'advisor1', '', $bootstrap);
    checkCsrf(($empty['message'] ?? '') === $reload, "$endpoint rejects an empty token");
    $accepted = callController($endpoint, 'POST', 'advisor1', $good, $bootstrap);
    checkCsrf(($accepted['message'] ?? '') !== $reload && isset($accepted['success']), "$endpoint accepts the session's own token and carries on");
}

// Bug: a session with no token yet accepts an empty token (empty equals empty)
startSession('advisor2', $savePath, $advisor);
foreach (['add-course', 'update-course', 'delete-course', 'requirements', 'import-csv'] as $endpoint) {
    $result = callController($endpoint, 'POST', 'advisor2', '', $bootstrap);
    checkCsrf(($result['message'] ?? '') === $reload, "$endpoint rejects an empty token when the session has none");
}

// Bug: the login check or the other checks are skipped
startSession('nobody', $savePath, []);
checkCsrf(($r = callController('delete-course', 'POST', 'nobody', $good, $bootstrap))['message'] === courseAccessMessage(401), 'logged-out visitors still get the login message, not a token hint');
startSession('student1', $savePath, ['user_id' => 9, 'role' => 'student', 'course_management_csrf' => $good]);
checkCsrf(($r = callController('delete-course', 'POST', 'student1', $good, $bootstrap))['message'] === courseAccessMessage(403), 'students are refused even with a token');

foreach (['requirements','import-csv'] as $endpoint) {
    checkCsrf(callController($endpoint, 'POST', 'nobody', $good, $bootstrap)['message'] === courseAccessMessage(401), "$endpoint rejects logged-out visitors");
    checkCsrf(callController($endpoint, 'POST', 'student1', $good, $bootstrap)['message'] === courseAccessMessage(403), "$endpoint rejects students with valid tokens");
    checkCsrf(callController($endpoint, 'DELETE', 'advisor1', $good, $bootstrap)['message'] === 'Method not allowed.', "$endpoint rejects unsupported methods");
}

// Bug: the advisor's page never receives a token, or every advisor shares one
startSession('advisor3', $savePath, $advisor);
$list = callController('list-courses', 'GET', 'advisor3', null, $bootstrap);
$saved = sessionValue('advisor3', $savePath, 'course_management_csrf');
checkCsrf(is_string($saved) && strlen($saved) === 64, 'listing courses creates a 64-character token in the session');
startSession('advisor4', $savePath, $advisor);
callController('list-courses', 'GET', 'advisor4', null, $bootstrap);
checkCsrf(sessionValue('advisor4', $savePath, 'course_management_csrf') !== $saved, 'each session gets its own token');
startSession('advisor5', $savePath, $advisor + ['course_management_csrf' => $good]);
callController('list-courses', 'GET', 'advisor5', null, $bootstrap);
checkCsrf(sessionValue('advisor5', $savePath, 'course_management_csrf') === $good, 'reloading the page keeps the same token');
$session = $advisor;
$token = courseManagementToken($session);
checkCsrf(courseManagementCsrfValid($session, $token) && !courseManagementCsrfValid($session, $token . 'x') && !courseManagementCsrfValid($session, null) && !courseManagementCsrfValid([], ''), 'token check accepts only the exact token');

foreach (glob($savePath . '/*') as $file) unlink($file);
rmdir($savePath);
exit($failures === 0 ? 0 : 1);
