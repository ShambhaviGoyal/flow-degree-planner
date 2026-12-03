<?php

declare(strict_types=1);
ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/advisor-relationships/relationships.php';

function studentAdvisorResponse(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    studentAdvisorResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false || $userId === null) studentAdvisorResponse(401, ['success' => false, 'message' => 'Authentication required.']);
if (($_SESSION['role'] ?? '') !== 'student') studentAdvisorResponse(403, ['success' => false, 'message' => 'Student access required.']);
$_SESSION['advisor_request_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['advisor_request_csrf'];
if ($method === 'POST' && !hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    studentAdvisorResponse(403, ['success' => false, 'message' => 'Please refresh the page and try again.']);
}
session_write_close();

try {
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!is_file($configPath)) throw new RuntimeException('Database configuration file not found.');
    $config = require $configPath;
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $studentId = advisorRelationshipStudentId($pdo, (int)$userId);
    if ($studentId === null) studentAdvisorResponse(404, ['success' => false, 'message' => 'Student profile not found.']);

    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) studentAdvisorResponse(400, ['success' => false, 'message' => 'Invalid request body.']);
        $advisorId = filter_var($data['advisorId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($advisorId === false || $advisorId === null) studentAdvisorResponse(422, ['success' => false, 'message' => 'Select an advisor.']);
        try {
            $requestId = advisorRelationshipCreateRequest($pdo, $studentId, (int)$advisorId);
        } catch (InvalidArgumentException $error) {
            studentAdvisorResponse(422, ['success' => false, 'message' => $error->getMessage()]);
        } catch (DomainException $error) {
            studentAdvisorResponse(409, ['success' => false, 'message' => $error->getMessage()]);
        }
        studentAdvisorResponse(201, [
            'success' => true,
            'message' => 'Advisor request sent.',
            'requestId' => $requestId,
        ]);
    }

    studentAdvisorResponse(200, [
        'success' => true,
        'csrfToken' => $csrf,
        'advisors' => advisorRelationshipAvailableAdvisors($pdo),
        'currentAdvisor' => advisorRelationshipCurrentAdvisor($pdo, $studentId),
        'request' => advisorRelationshipLatestRequest($pdo, $studentId),
    ]);
} catch (Throwable $error) {
    error_log('Student advisor relationship error: ' . $error->getMessage());
    studentAdvisorResponse(503, ['success' => false, 'message' => 'Advisor requests are unavailable right now.']);
}
