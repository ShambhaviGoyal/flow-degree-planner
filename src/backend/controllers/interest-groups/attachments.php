<?php
// Keep storage/runtime warnings out of JSON and binary responses.
ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once __DIR__.'/../../features/interest-groups/interest_groups.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET'); courseResponse(405, ['success'=>false, 'message'=>'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) courseResponse($status, ['success'=>false, 'message'=>$status === 401 ? 'Authentication required.' : 'Student access required.']);
$user = (int)$_SESSION['user_id'];
session_write_close();
try {
    $id = parseInterestGroupPostId($_GET['attachment_id'] ?? null);
    if ($id === null) courseResponse(400, ['success'=>false, 'message'=>'A valid attachment ID is required.']);
    $pdo = connectCourseDatabase();
    $student = studentIdForCourseUser($pdo, $user);
    if ($student === null) courseResponse(404, ['success'=>false, 'message'=>'Student profile not found.']);
    $file = openInterestGroupAttachment($pdo, $student, $id);
    $metadata = $file['metadata'];
    header('Content-Type: '.$metadata['mime_type']);
    header('Content-Disposition: '.interestGroupAttachmentDisposition($metadata));
    header('Content-Length: '.$metadata['size_bytes']);
    header("Content-Security-Policy: default-src 'none'; sandbox");
    try { fpassthru($file['handle']); } finally { fclose($file['handle']); }
} catch (InterestGroupMembershipRequiredException $e) {
    courseResponse(403, ['success'=>false, 'message'=>$e->getMessage()]);
} catch (InterestGroupPostNotFoundException | InterestGroupNotFoundException $e) {
    courseResponse(404, ['success'=>false, 'message'=>'Attachment not found.']);
} catch (InterestGroupUploadUnavailableException $e) {
    courseResponse(503, ['success'=>false, 'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Attachment read failed: '.get_class($e));
    courseResponse(503, ['success'=>false, 'message'=>'Attachment is unavailable. Please try again later.']);
}
