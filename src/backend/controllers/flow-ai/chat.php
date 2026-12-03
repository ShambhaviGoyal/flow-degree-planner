<?php
// Card #151: GET issues a CSRF token; POST answers one question from the signed-in student.
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
// A PHP notice must never be printed into the JSON response.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/courses/course_catalog.php';
require_once __DIR__ . '/../../features/courses/student_catalog.php';
require_once __DIR__ . '/../../features/flow-ai/chat.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$access = studentCourseAccessStatus($_SESSION);
if ($access !== null) {
    courseResponse($access, ['success' => false, 'message' => $access === 401 ? 'Authentication required.' : 'Student access required.']);
}
$_SESSION['flow_ai_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['flow_ai_csrf'];
if ($method === 'GET') {
    courseResponse(200, ['success' => true, 'csrfToken' => $token]);
}
if (!flowAiCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    courseResponse(403, ['success' => false, 'message' => 'Reload the page and try again.']);
}

try {
    // Validate and rate limit before touching the database or the provider.
    $question = flowAiValidateQuestion($_POST['question'] ?? null);
    $history = flowAiValidateHistory($_POST['history'] ?? null);
    if (!flowAiRateLimitAllow($_SESSION, time())) {
        courseResponse(429, ['success' => false, 'message' => 'You have asked a lot of questions. Please wait a few minutes and try again.']);
    }
    $userId = (int)$_SESSION['user_id'];
    session_write_close();

    $config = flowAiLoadConfig();
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    $summaryText = flowAiSummaryToText(flowAiBuildStudentSummary($pdo, $studentId, $userId));
    $answer = flowAiRequestAnswer($config, flowAiBuildMessages($summaryText, $question, null, $history));
    courseResponse(200, ['success' => true, 'answer' => $answer]);
} catch (FlowAiQuestionException $error) {
    courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (FlowAiUnavailableException $error) {
    error_log('Flow AI unavailable: ' . $error->getMessage());
    courseResponse($error->busy ? 429 : 503, ['success' => false, 'message' => $error->busy
        ? 'Flow AI is busy right now. Please try again in a minute.'
        : 'Flow AI is not available right now. Please try again later.']);
} catch (Throwable $error) {
    error_log('Flow AI error: ' . get_class($error));
    courseResponse(503, ['success' => false, 'message' => 'Flow AI is not available right now. Please try again later.']);
}
