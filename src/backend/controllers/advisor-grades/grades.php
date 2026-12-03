<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/advisor-grades/advisor_grades.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$advisorId = parseStudentCourseId((string)($_SESSION['user_id'] ?? ''));
if (!$advisorId) courseResponse(401, ['success' => false, 'message' => 'Authentication required.']);
if (($_SESSION['role'] ?? '') !== 'advisor') {
    courseResponse(403, ['success' => false, 'message' => 'Academic advisor access required.']);
}
$_SESSION['advisor_grades_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['advisor_grades_csrf'];
session_write_close();

try {
    if ($method === 'POST') {
        if (!hash_equals($token, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            courseResponse(403, ['success' => false, 'message' => 'Reload the page before saving grades.']);
        }
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) throw new InvalidArgumentException('Submit valid grade details.');
        $studentId = parseStudentCourseId($input['studentId'] ?? null);
        if (!$studentId) throw new InvalidArgumentException('Select a student.');
        $pdo = connectCourseDatabase();
        finalizeAdvisorGrades($pdo, $advisorId, $studentId, $input['term'] ?? null, $input['year'] ?? null, $input['grades'] ?? null);
        courseResponse(200, ['success' => true]);
    }
    $pdo = connectCourseDatabase();
    if (isset($_GET['studentId'])) {
        $studentId = parseStudentCourseId($_GET['studentId']);
        if (!$studentId) throw new InvalidArgumentException('Select a student.');
        courseResponse(200, ['success' => true, 'entries' => advisorGradeEntries($pdo, $advisorId, $studentId)]);
    }
    courseResponse(200, ['success' => true, 'students' => advisorGradeStudents($pdo, $advisorId), 'csrfToken' => $token]);
} catch (AdvisorGradeAccessException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (DegreePlanConflictException | DegreePlanGradeLockedException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Advisor grades error: ' . $error->getMessage());
    courseResponse(503, ['success' => false, 'message' => 'Unable to load or save final grades right now.']);
}
