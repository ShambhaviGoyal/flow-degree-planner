<?php
require_once __DIR__ . '/../../features/courses/course_catalog.php';
require_once __DIR__ . '/../../features/advisor-profile/profile.php';
function advisorAccountResponse(int $status, array $body): never {
    http_response_code($status); header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store');
    echo json_encode($body, JSON_THROW_ON_ERROR); exit;
}
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) { header('Allow: GET, POST'); advisorAccountResponse(405, ['error' => 'Method not allowed.']); }
if (!isset($_SESSION['user_id'])) advisorAccountResponse(401, ['error' => 'Please log in to view your advisor profile.']);
if (($_SESSION['role'] ?? '') !== 'advisor') advisorAccountResponse(403, ['error' => 'Please use an advisor account.']);
$_SESSION['advisor_profile_csrf'] ??= bin2hex(random_bytes(32));
if ($method === 'POST' && !hash_equals($_SESSION['advisor_profile_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    advisorAccountResponse(403, ['error' => 'Reload your advisor profile before saving.']);
}
$session = $_SESSION; session_write_close();
try {
    $pdo = connectCourseDatabase(); $id = (int)$session['user_id'];
    if ($method === 'POST') {
        $raw = $_POST['revision'] ?? null;
        if (!is_string($raw) || !preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/D', $raw)) throw new InvalidArgumentException('Reload your advisor profile before saving.');
        $input = $_POST;
        if (!is_string($input['action'] ?? null)) throw new InvalidArgumentException('Choose a valid advisor profile action.');
        if (($input['action'] ?? '') === 'save_profile') {
            $rawInterests = $input['interests'] ?? '';
            if (!is_string($rawInterests) || strlen($rawInterests) > 15000) throw new InvalidArgumentException('Advisor interests are too large.');
            $input['interests'] = json_decode($rawInterests, true, 32, JSON_THROW_ON_ERROR);
        }
        $profile = saveAdvisorAccountProfile($pdo, $id, (int)$raw, $input['action'] ?? '', $input);
    } else $profile = readAdvisorAccountProfile($pdo, $id);
    advisorAccountResponse(200, ['success' => true, 'csrfToken' => $session['advisor_profile_csrf'], 'profile' => $profile]);
} catch (AdvisorProfileConflict $error) { advisorAccountResponse(409, ['error' => $error->getMessage()]); }
catch (InvalidArgumentException | JsonException $error) { advisorAccountResponse(422, ['error' => $error instanceof JsonException ? 'Enter valid advisor interests.' : $error->getMessage()]); }
catch (Throwable $error) { error_log('Advisor account profile: ' . $error->getMessage()); advisorAccountResponse(503, ['error' => 'Unable to load or save your advisor profile. Please try again.']); }
