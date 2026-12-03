<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/courses/student_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
$favoritesOnly = $_GET['favoritesOnly'] ?? null;
if ($favoritesOnly !== null && $favoritesOnly !== '1') {
    courseResponse(400, ['success' => false, 'message' => 'Invalid favorites filter.']);
}
$userId = (int)$_SESSION['user_id'];
$_SESSION['course_favorites_csrf'] ??= bin2hex(random_bytes(32));
$csrfToken = $_SESSION['course_favorites_csrf'];
session_write_close();

try {
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    courseResponse(200, ['success' => true,
        'courses' => listStudentCourses($pdo, $studentId, $favoritesOnly === '1'),
        'csrfToken' => $csrfToken]);
} catch (Throwable $error) {
    error_log('Student course catalog error: ' . $error->getMessage());
    courseResponse(503, ['success' => false, 'message' => 'Unable to load courses right now.']);
}
