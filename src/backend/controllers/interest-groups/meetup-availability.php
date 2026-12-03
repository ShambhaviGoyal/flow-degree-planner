<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_group_meetups.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'PUT'], true)) {
    header('Allow: GET, PUT');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$status = studentCourseAccessStatus($_SESSION);
if ($status !== null) {
    courseResponse($status, ['success' => false, 'message' => $status === 401
        ? 'Authentication required.' : 'Student access required.']);
}
if ($method === 'PUT' && !interestGroupCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    courseResponse(403, ['success' => false, 'message' => 'Reload groups before making changes.']);
}
$userId = (int)$_SESSION['user_id'];
session_write_close();

try {
    if ($method === 'PUT') $input = interestGroupJsonInput();
    $groupId = parseInterestGroupId($method === 'GET' ? ($_GET['group_id'] ?? null) : ($input['group_id'] ?? null));
    if ($groupId === null) courseResponse(400, ['success' => false, 'message' => 'A valid group ID is required.']);
    if ($method === 'PUT') {
        $slotId = parseInterestGroupId($input['slot_id'] ?? null);
        if ($slotId === null) courseResponse(400, ['success' => false, 'message' => 'A valid slot ID is required.']);
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    if ($method === 'GET') {
        courseResponse(200, ['success' => true,
            'slots' => listInterestGroupMeetupAvailability($pdo, $studentId, $groupId),
            'display_timezone' => INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE]);
    }
    courseResponse(200, ['success' => true,
        'availability' => saveInterestGroupMeetupAvailability($pdo, $studentId, $groupId,
            $slotId, $input['status'] ?? null)]);
} catch (InvalidArgumentException $error) {
    $status = $error->getMessage() === 'A JSON object is required.' ? 400 : 422;
    courseResponse($status, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupNotFoundException | InterestGroupMeetupSlotNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => $error instanceof InterestGroupNotFoundException
        ? 'Group not found.' : 'Meetup slot not found.']);
} catch (InterestGroupMembershipRequiredException | InterestGroupAdminRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group meetup availability error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to process meetup availability right now.']);
}
