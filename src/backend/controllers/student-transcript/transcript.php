<?php

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/student-transcript/transcript.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$access = studentCourseAccessStatus($_SESSION);
if ($access !== null) {
    courseResponse($access, [
        'success' => false,
        'message' => $access === 401 ? 'Authentication required.' : 'Student access required.',
    ]);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $transcript = loadStudentTranscript(connectCourseDatabase(), $userId);
    if ($transcript === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    courseResponse(200, ['success' => true, 'transcript' => $transcript]);
} catch (Throwable $error) {
    error_log('Student transcript error: ' . $error->getMessage());
    courseResponse(503, ['success' => false, 'message' => 'Unable to load your transcript. Please try again.']);
}
