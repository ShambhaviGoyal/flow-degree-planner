<?php
// Keep storage/runtime warnings out of JSON and binary responses.
ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_groups.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PATCH, DELETE');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
if ($method === 'POST' && interestGroupRequestTooLarge($_SERVER)) {
    courseResponse(413, ['success'=>false, 'code'=>'request_too_large', 'message'=>'The post upload is too large. Attachments may total 6 MiB; submit a smaller request.']);
}
if ($method !== 'GET' && !interestGroupCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    courseResponse(403, ['success' => false, 'message' => 'Reload groups before making changes.']);
}
$userId = (int)$_SESSION['user_id'];
if ($method === 'GET') {
    $_SESSION['interest_groups_csrf'] ??= bin2hex(random_bytes(32));
    $csrfToken = $_SESSION['interest_groups_csrf'];
}
session_write_close();

try {
    $uploads = [];
    $multipart = str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
    if ($multipart && $method !== 'POST') courseResponse(415, ['success'=>false, 'message'=>'Multipart uploads are supported only when creating a post.']);
    if ($method !== 'GET') $input = $multipart ? $_POST : interestGroupJsonInput();
    if ($method === 'POST' && $multipart) $uploads = validateInterestGroupUploads($_FILES);
    $groupId = parseInterestGroupId($method === 'GET' ? ($_GET['group_id'] ?? null) : ($input['group_id'] ?? null));
    if ($groupId === null) {
        courseResponse(400, ['success' => false, 'message' => 'A valid group ID is required.']);
    }
    if (in_array($method, ['POST', 'PATCH'], true)) $body = validateInterestGroupPostBody($input['body'] ?? null);
    if (in_array($method, ['PATCH', 'DELETE'], true)) {
        $postId = parseInterestGroupPostId($input['post_id'] ?? null);
        if ($postId === null) courseResponse(400, ['success' => false, 'message' => 'A valid post ID is required.']);
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    if ($method === 'GET') {
        $limit=isset($_GET['limit']) ? parseInterestGroupId($_GET['limit']) : null;
        $offset=isset($_GET['offset']) && $_GET['offset']!=='0' ? parseInterestGroupId($_GET['offset']) : 0;
        if ((isset($_GET['limit']) && ($limit===null || $limit>100)) || $offset===null || ($offset && $limit===null)) courseResponse(400,['success'=>false,'message'=>'Invalid post page.']);
        courseResponse(200, ['success' => true, 'posts' => listInterestGroupPosts($pdo, $groupId, $studentId, $limit, $offset),
            'csrfToken' => $csrfToken]);
    }
    if ($method === 'PATCH' || $method === 'DELETE') {
        $post = mutateInterestGroupPost($pdo, $studentId, $groupId, $postId, $method === 'PATCH' ? $body : null);
        courseResponse(200, $method === 'PATCH' ? ['success' => true, 'post' => $post]
            : ['success' => true, 'post_id' => $postId, 'group_id' => $groupId]);
    }
    courseResponse(201, ['success' => true, 'post' => createInterestGroupPost($pdo, $studentId, $groupId, $body, $uploads)]);
} catch (InterestGroupUploadTooLargeException $error) {
    courseResponse(413, ['success'=>false, 'code'=>'attachment_too_large', 'message'=>$error->getMessage()]);
} catch (InterestGroupUploadUnavailableException $error) {
    courseResponse(503, ['success'=>false, 'message'=>$error->getMessage()]);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
} catch (InterestGroupPostNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Post not found in this group.']);
} catch (InterestGroupPostAuthorRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupMembershipRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group posts error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to process group posts right now.']);
}
