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
session_write_close();

try {
    $courseId = parseCourseId($_POST['courseId'] ?? '');
    deleteCourse(connectCourseDatabase(), $courseId);
    courseResponse(200, ['success'=>true, 'message'=>'Course removed from the catalog.']);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (CourseNotFoundException $error) {
    courseResponse(404, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (Throwable $error) {
    if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1451) {
        courseResponse(409, ['success'=>false, 'message'=>'This course is referenced by protected records and cannot be deleted.']);
    }
    error_log('Delete course error: ' . $error->getMessage());
    courseResponse(503, ['success'=>false, 'message'=>'Unable to remove the course right now.']);
}
