<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/courses/student_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
if (!studentCourseCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    courseResponse(403, ['success' => false, 'message' => 'Reload the course catalog before changing favorites.']);
}
$action = $_POST['action'] ?? null;
$courseId = parseStudentCourseId($_POST['courseId'] ?? null);
if (!in_array($action, ['add', 'remove'], true) || $courseId === null) {
    courseResponse(400, ['success' => false, 'message' => 'A valid action and course ID are required.']);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    if ($action === 'add') {
        addStudentCourseFavorite($pdo, $studentId, $courseId);
        courseResponse(201, ['success' => true, 'courseId' => $courseId, 'isFavorite' => true]);
    }
    removeStudentCourseFavorite($pdo, $studentId, $courseId);
    courseResponse(200, ['success' => true, 'courseId' => $courseId, 'isFavorite' => false]);
} catch (StudentCourseNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Course not found.']);
} catch (StudentFavoriteNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Favorite not found.']);
} catch (StudentFavoriteConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => 'Course is already favorited.']);
} catch (Throwable $error) {
    error_log('Student course favorite error: ' . $error->getMessage());
    courseResponse(503, ['success' => false, 'message' => 'Unable to update favorites right now.']);
}
