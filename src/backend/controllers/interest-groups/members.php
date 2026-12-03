<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_groups.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $groupId = parseInterestGroupId($_GET['group_id'] ?? null);
    if ($groupId === null) {
        courseResponse(400, ['success' => false, 'message' => 'A valid group ID is required.']);
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    courseResponse(200, ['success' => true, 'members' => listInterestGroupMembers($pdo, $studentId, $groupId)]);
} catch (InterestGroupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
} catch (InterestGroupMembershipRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group members error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to load group members right now.']);
}
