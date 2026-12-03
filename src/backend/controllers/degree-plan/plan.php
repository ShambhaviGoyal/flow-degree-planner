<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/degree-plan/degree_plan.php';
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    courseResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$access = studentCourseAccessStatus($_SESSION);
if ($access !== null) courseResponse($access, ['success' => false, 'message' => $access === 401 ? 'Authentication required.' : 'Student access required.']);
if ($method === 'POST' && !degreePlanCsrfValid($_SESSION, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    courseResponse(403, ['success' => false, 'message' => 'Reload your degree plan before saving.']);
}
$_SESSION['degree_plan_csrf'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['degree_plan_csrf'];
$userId = (int)$_SESSION['user_id'];
session_write_close();
try {
    // Validate before opening the database; identity always comes from the session.
    if ($method === 'POST') {
        $action = $_POST['action'] ?? null;
        if (!in_array($action, ['add', 'update', 'remove'], true)) throw new InvalidArgumentException('Invalid plan action.');
        if ($action === 'remove') {
            $courseId = parseStudentCourseId($_POST['courseId'] ?? null);
            if ($courseId === null) throw new InvalidArgumentException('Select a valid course.');
        } else validateDegreePlanEntry($_POST,null,$action==='add');
    }
    $pdo = connectCourseDatabase();
    $studentId = studentIdForCourseUser($pdo, $userId);
    if ($studentId === null) courseResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    if ($method === 'POST') {
        if ($action !== 'remove') {
            $courseId=parseStudentCourseId($_POST['courseId'] ?? null);
            $saved=$action==='update' && $courseId ? flowSavedPlan($pdo,$studentId,$courseId) : null;
            $entry=validateDegreePlanEntry($_POST,$saved);
        }
        if ($action === 'remove') removeDegreePlanEntry($pdo, $studentId, $courseId);
        else saveDegreePlanEntry($pdo, $studentId, $entry, $action === 'update');
    }
    courseResponse($method === 'POST' && $action === 'add' ? 201 : 200,
        ['success' => true, 'entries' => listDegreePlan($pdo, $studentId), 'csrfToken' => $token]);
} catch (InvalidArgumentException $error) {
    courseResponse(422, ['success' => false, 'message' => $error->getMessage()]);
} catch (DegreePlanGradeLockedException $error) {
    courseResponse(409, ['success' => false, 'message' => $error->getMessage()]);
} catch (StudentCourseNotFoundException | DegreePlanNotFoundException $error) {
    courseResponse(404, ['success' => false, 'message' => 'Course not found in the catalog or your plan.']);
} catch (DegreePlanConflictException $error) {
    courseResponse(409, ['success' => false, 'message' => 'Course is already in your degree plan.']);
} catch (Throwable $error) {
    error_log('Degree plan error: ' . $error->getMessage());
    courseResponse(503, ['success' => false, 'message' => 'Unable to load or save your degree plan right now. Please try again.']);
}
