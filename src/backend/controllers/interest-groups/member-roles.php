<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_groups.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
if (!interestGroupCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    courseResponse(403, ['success' => false, 'message' => 'Reload groups before making changes.']);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    $input = interestGroupJsonInput();
    $groupId = parseInterestGroupId($input['group_id'] ?? null);
    $targetStudentId = parseInterestGroupId($input['student_id'] ?? null);
    $role = parseInterestGroupRole($input['role'] ?? null);
    if ($groupId === null || $targetStudentId === null || $role === null) {
        courseResponse(400, ['success' => false, 'message' => 'Valid group ID, student ID, and role are required.']);
    }
    $pdo = connectCourseDatabase();
    $actorStudentId = studentIdForCourseUser($pdo, $userId);
    if ($actorStudentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    $member = setInterestGroupMemberRole($pdo, $actorStudentId, $groupId, $targetStudentId, $role);
    courseResponse(200, ['success' => true, 'member' => $member]);
} catch (InvalidArgumentException $error) {
    courseResponse(400, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
} catch (InterestGroupMembershipNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Membership not found.']);
} catch (InterestGroupAdminRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group member role error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to update group member role right now.']);
}
