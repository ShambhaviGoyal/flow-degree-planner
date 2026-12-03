<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/courses/course_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    courseResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
$status = courseAccessStatus($_SESSION);
if ($status !== null) courseResponse($status, ['success'=>false, 'message'=>courseAccessMessage($status)]);
if (!courseManagementCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    courseResponse(403, ['success'=>false, 'message'=>'Reload the page and try again.']);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $data = validateCourse($_POST);
    $course = addCourse(connectCourseDatabase(), $data, $userId);
    courseResponse(201, ['success'=>true, 'message'=>'Course added to the catalog.', 'course'=>$course]);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (DuplicateCourseException $error) {
    courseResponse(409, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (Throwable $error) {
    error_log('Add course error: ' . $error->getMessage());
    courseResponse(503, ['success'=>false, 'message'=>'Unable to add the course right now.']);
}
