<?php

declare(strict_types=1);
ini_set('display_errors', '0');
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../features/auth/student_identity.php';
require_once __DIR__ . '/../../features/student-flowsheet/student_flowsheet.php';
require_once __DIR__ . '/../../features/advisor-relationships/relationships.php';

function flowsheetResponse(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    flowsheetResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
if (!isset($_SESSION['user_id'])) {
    flowsheetResponse(401, ['success' => false, 'message' => 'Authentication required.']);
}
$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['student', 'advisor'], true)) {
    flowsheetResponse(403, ['success' => false, 'message' => 'Access denied.']);
}
$userId = (int)$_SESSION['user_id'];

try {
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Database configuration file not found.');
    }
    $config = require $configPath;
    foreach (['host','database','username','password'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key])) {
            throw new RuntimeException('Database configuration invalid.');
        }
    }
    $pdo = new PDO(
        sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['database']),
        $config['username'], $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $studentId = null;
    $viewedStudent = null;
    if ($role === 'student') {
        $studentId = resolveStudentId($pdo);
    } else {
        $candidate = filter_input(INPUT_GET, 'studentId', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($candidate === false || $candidate === null) {
            flowsheetResponse(422, ['success' => false, 'message' => 'Choose a current student to view their flowsheet.']);
        }
        $studentId = (int)$candidate;
        if (!advisorCanViewStudentFlowsheet($pdo, $userId, $studentId)) {
            flowsheetResponse(403, ['success' => false, 'message' => 'You can only view flowsheets for students you currently advise.']);
        }
        $studentStatement = $pdo->prepare(
            'SELECT first_name, last_name, preferred_name FROM students WHERE student_id = ? LIMIT 1'
        );
        $studentStatement->execute([$studentId]);
        $studentRow = $studentStatement->fetch(PDO::FETCH_ASSOC);
        if ($studentRow === false) {
            flowsheetResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
        }
        $preferred = trim((string)($studentRow['preferred_name'] ?? ''));
        $viewedStudent = [
            'id' => $studentId,
            'displayName' => $preferred !== ''
                ? $preferred
                : trim($studentRow['first_name'] . ' ' . $studentRow['last_name']),
        ];
    }

    if ($studentId === null) {
        flowsheetResponse(404, ['success' => false, 'message' => 'Student profile not found.']);
    }
    $body = getStudentFlowsheet($pdo, $studentId);
    $body['viewerRole'] = $role;
    $body['readOnly'] = $role === 'advisor';
    if ($viewedStudent !== null) $body['student'] = $viewedStudent;
    flowsheetResponse(200, $body);
} catch (Throwable $error) {
    error_log('Student flowsheet error: ' . $error->getMessage());
    flowsheetResponse(500, ['success' => false, 'message' => 'Unable to load the flowsheet right now.']);
}
