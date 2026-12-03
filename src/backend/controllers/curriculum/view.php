<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__.'/../../features/curriculum/curriculum.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405,['success'=>false,'message'=>'Method not allowed.']);
}
$status = curriculumAccessStatus($_SESSION);
if ($status !== null) courseResponse($status,['success'=>false,'message'=>$status === 401 ? 'Please log in to view a curriculum.' : 'This account cannot view curricula.']);
session_write_close();
try {
    $programId = isset($_GET['programId']) ? degreeProgramId($_GET['programId']) : null;
    $pdo = connectCourseDatabase();
    courseResponse(200,['success'=>true]+($programId === null
        ? ['programs'=>curriculumPrograms($pdo)] : curriculumGraph($pdo,$programId)));
} catch (InvalidArgumentException $e) {
    courseResponse(422,['success'=>false,'message'=>$e->getMessage()]);
} catch (DegreeProgramNotFoundException $e) {
    courseResponse(404,['success'=>false,'message'=>'Published degree program not found.']);
} catch (Throwable $e) {
    error_log('Curriculum viewer: '.$e->getMessage());
    courseResponse(503,['success'=>false,'message'=>'Unable to load the curriculum. Please try again.']);
}
