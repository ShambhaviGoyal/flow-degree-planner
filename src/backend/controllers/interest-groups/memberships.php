<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_groups.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
if ($method === 'POST' && !interestGroupCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    courseResponse(403, ['success' => false, 'message' => 'Reload groups before making changes.']);
}
$userId = (int)$_SESSION['user_id'];
if ($method === 'GET') {
    $_SESSION['interest_groups_csrf'] ??= bin2hex(random_bytes(32));
    $csrfToken = $_SESSION['interest_groups_csrf'];
}
session_write_close();

try {
    if ($method === 'POST') {
        $input = interestGroupJsonInput();
        $action = parseInterestGroupAction($input['action'] ?? null);
        $groupId = parseInterestGroupId($input['group_id'] ?? null);
        if ($action === null || $groupId === null) {
            courseResponse(400, ['success' => false, 'message' => 'A valid action and group ID are required.']);
        }
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    if ($method === 'GET') {
        courseResponse(200, ['success' => true, 'groups' => listInterestGroups($pdo, $studentId, null, true),
            'csrfToken' => $csrfToken]);
    }
    if ($action === 'request') {
        $group = requestInterestGroupMembership($pdo, $studentId, $groupId);
        courseResponse(200, ['success' => true, 'group_id' => $groupId, 'is_member' => false, 'admission_state' => 'pending', 'group' => $group]);
    }
    if ($action === 'join') joinInterestGroup($pdo, $studentId, $groupId);
    else leaveInterestGroup($pdo, $studentId, $groupId);
    courseResponse(200, ['success' => true, 'group_id' => $groupId, 'is_member' => $action === 'join', 'group' => getInterestGroup($pdo, $studentId, $groupId)]);
} catch (InvalidArgumentException $error) {
    courseResponse(400, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
} catch (InterestGroupMembershipNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Membership not found.']);
} catch (InterestGroupMembershipRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group membership error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to update group membership right now.']);
}
