<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/interest-groups/interest_group_meetups.php';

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
session_write_close();

try {
    if ($method !== 'GET') $input = interestGroupJsonInput();
    $groupId = parseInterestGroupId($method === 'GET' ? ($_GET['group_id'] ?? null) : ($input['group_id'] ?? null));
    if ($groupId === null) courseResponse(400, ['success' => false, 'message' => 'A valid group ID is required.']);
    if ($method === 'POST') {
        $slotId = parseInterestGroupId($input['slot_id'] ?? null);
        if ($slotId === null) courseResponse(400, ['success' => false, 'message' => 'A valid slot ID is required.']);
    }
    if ($method === 'PATCH' || $method === 'DELETE') {
        $meetupId = parseInterestGroupId($input['meetup_id'] ?? null);
        $version = parseInterestGroupId($input['version'] ?? null);
        if ($meetupId === null || $version === null) courseResponse(400, ['success' => false, 'message' => 'Valid meetup ID and version are required.']);
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    if ($method === 'GET') {
        courseResponse(200, ['success' => true, 'meetups' => listInterestGroupMeetups($pdo, $studentId, $groupId),
            'display_timezone' => INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE]);
    }
    if ($method === 'PATCH' || $method === 'DELETE') {
        $result = manageInterestGroupMeetup($pdo, $studentId, $groupId, $meetupId, $version, $method === 'PATCH' ? $input : null);
        courseResponse(200, ['success' => true, ...$result, 'display_timezone' => INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE]);
    }
    $meetup = publishInterestGroupMeetup($pdo, $studentId, $groupId, $slotId,
        $input['title'] ?? null, $input['location'] ?? null);
    $replayed = $meetup['replayed'];
    unset($meetup['replayed']);
    courseResponse($replayed ? 200 : 201, ['success' => true, 'replayed' => $replayed, 'meetup' => $meetup, 'source_slot_id' => $slotId, 'source_slot_state' => 'consumed',
        'display_timezone' => INTEREST_GROUP_MEETUP_DISPLAY_TIMEZONE]);
} catch (InterestGroupPublicationUnavailableException $error) {
    courseResponse(503, ['success' => false, 'message' => $error->getMessage()]);
} catch (InvalidArgumentException $error) {
    $status = $error->getMessage() === 'A JSON object is required.' ? 400 : 422;
    courseResponse($status, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupMeetupNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Meetup not found.']);
} catch (InterestGroupNotFoundException | InterestGroupMeetupSlotNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => $error instanceof InterestGroupNotFoundException
        ? 'Group not found.' : 'Meetup slot not found.']);
} catch (InterestGroupMembershipRequiredException | InterestGroupAdminRequiredException $error) {
    courseResponse(403, ['success' => false, 'message' => $error->getMessage()]);
} catch (InterestGroupConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Interest group meetups error: ' . $error->getMessage());
    courseResponse(500, ['success' => false, 'message' => 'Unable to process group meetups right now.']);
}
