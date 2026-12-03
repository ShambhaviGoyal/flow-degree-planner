<?php

declare(strict_types=1);
ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/advisor-relationships/relationships.php';

function advisorRelationshipResponse(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    advisorRelationshipResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false || $userId === null) advisorRelationshipResponse(401, ['success' => false, 'message' => 'Authentication required.']);
if (($_SESSION['role'] ?? '') !== 'advisor') advisorRelationshipResponse(403, ['success' => false, 'message' => 'Advisor access required.']);
$_SESSION['advisor_relationship_csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['advisor_relationship_csrf'];
if ($method === 'POST' && !hash_equals($csrf, (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    advisorRelationshipResponse(403, ['success' => false, 'message' => 'Please refresh the page and try again.']);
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

    if ($method === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        if (!is_array($data)) advisorRelationshipResponse(400, ['success' => false, 'message' => 'Invalid request body.']);
        $requestId = filter_var($data['requestId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $action = (string)($data['action'] ?? '');
        if ($requestId === false || $requestId === null || !in_array($action, ['accept', 'decline'], true)) {
            advisorRelationshipResponse(422, ['success' => false, 'message' => 'Choose a valid request action.']);
        }
        try {
            $result = advisorRelationshipDecideRequest($pdo, (int)$userId, (int)$requestId, $action);
        } catch (OutOfBoundsException $error) {
            advisorRelationshipResponse(404, ['success' => false, 'message' => $error->getMessage()]);
        } catch (DomainException $error) {
            advisorRelationshipResponse(409, ['success' => false, 'message' => $error->getMessage()]);
        }
        advisorRelationshipResponse(200, [
            'success' => true,
            'message' => $action === 'accept' ? 'Student advisor request accepted.' : 'Student advisor request declined.',
            'decision' => $result,
        ]);
    }

    advisorRelationshipResponse(200, [
        'success' => true,
        'csrfToken' => $csrf,
        'pendingRequests' => advisorRelationshipPendingForAdvisor($pdo, (int)$userId),
        'currentStudents' => advisorRelationshipCurrentStudents($pdo, (int)$userId),
    ]);
} catch (Throwable $error) {
    error_log('Advisor relationship management error: ' . $error->getMessage());
    advisorRelationshipResponse(503, ['success' => false, 'message' => 'Student advisor requests are unavailable right now.']);
}
