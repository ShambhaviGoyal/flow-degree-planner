<?php
declare(strict_types=1);
if (!is_file(__DIR__.'/../../config/school_runtime.php')) { http_response_code(404); exit; }
require_once __DIR__.'/../../features/school-runtime/bootstrap.php';
require_once __DIR__.'/../../features/school-runtime/catalog_drafts.php';
require_once __DIR__.'/../../features/courses/course_catalog.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
$status = courseAccessStatus($_SESSION);
if ($status !== null) courseResponse($status, ['success'=>false, 'message'=>courseAccessMessage($status)]);
session_write_close();
try {
    $runtime = require __DIR__.'/../../config/school_runtime.php';
    courseResponse(200, ['success'=>true, 'drafts'=>schoolCatalogDrafts(connectCourseDatabase(), $runtime['school'])]);
} catch (Throwable $error) {
    error_log('School course drafts: '.get_class($error));
    courseResponse(503, ['success'=>false, 'message'=>'Course drafts could not be loaded.']);
}
