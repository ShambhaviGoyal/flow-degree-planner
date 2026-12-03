<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/courses/course_catalog.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
$status = courseAccessStatus($_SESSION);
if ($status !== null) courseResponse($status, ['success'=>false, 'message'=>courseAccessMessage($status)]);
$csrfToken = courseManagementToken($_SESSION);
session_write_close();

try {
    courseResponse(200, ['success'=>true, 'csrfToken'=>$csrfToken, 'courses'=>listCourses(connectCourseDatabase())]);
} catch (Throwable $error) {
    error_log('List courses error: ' . $error->getMessage());
    courseResponse(503, ['success'=>false, 'message'=>'Unable to load courses right now.']);
}
