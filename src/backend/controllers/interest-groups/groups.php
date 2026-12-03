<?php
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
    if ($method === 'GET') {
        $singleGroup = array_key_exists('group_id', $_GET);
        if ($singleGroup) {
            $groupId = parseInterestGroupId($_GET['group_id']);
            if ($groupId === null) {
                courseResponse(400, ['success' => false, 'message' => 'A valid group ID is required.']);
            }
        } else $search = validateInterestGroupSearch($_GET['search'] ?? null);
    } else {
        $input = interestGroupJsonInput();
        if ($method === 'POST') {
            $groupName = validateInterestGroupName($input['group_name'] ?? null, 'Group name', 150);
            $interestName = validateInterestGroupName($input['interest_name'] ?? null, 'Interest name', 100);
            $visibility = validateInterestGroupVisibility(array_key_exists('visibility', $input) ? $input['visibility'] : 'Public');
        } else {
            $groupId = parseInterestGroupId($input['group_id'] ?? null);
            $version = parseInterestGroupId($input['version'] ?? null);
            if ($groupId === null || $version === null) courseResponse(400, ['success' => false, 'message' => 'Valid group ID and version are required.']);
        }
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) {
        courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    if ($method === 'GET') {
        if ($singleGroup) {
            courseResponse(200, ['success' => true, 'group' => getInterestGroup($pdo, $studentId, $groupId),
                'csrfToken' => $csrfToken]);
        }
        courseResponse(200, ['success' => true, 'groups' => listInterestGroups($pdo, $studentId, $search),
            'csrfToken' => $csrfToken]);
    }
    if ($method === 'PATCH' || $method === 'DELETE') {
        $result = manageInterestGroup($pdo, $studentId, $groupId, $version, $method === 'PATCH' ? $input : null);
        courseResponse(200, ['success' => true, ...$result]);
    }
    courseResponse(201, ['success' => true, 'group' => createInterestGroup($pdo, $studentId, $groupName, $interestName, $visibility)]);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Group not found.']);
} catch (InterestGroupMembershipRequiredException | InterestGroupAdminRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupDetailConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage(), 'code' => $error->conflictCode]);
} catch (InterestGroupConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest groups error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to process groups right now.']);
}
