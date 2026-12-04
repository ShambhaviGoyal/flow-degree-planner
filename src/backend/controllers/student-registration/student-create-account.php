<?php
require_once __DIR__ . '/../../features/auth/session_cookie.php';
configureSessionCookie();
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/student-registration/account.php';

function accountResponse(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    accountResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}
$_SESSION['account_csrf'] ??= bin2hex(random_bytes(32));
if ($method === 'GET') {
    accountResponse(200, ['success' => true, 'csrfToken' => $_SESSION['account_csrf']]);
}
if (!hash_equals($_SESSION['account_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    accountResponse(403, ['success' => false, 'message' => 'Please reload the page before creating your account.']);
}
try {
    $input = json_decode($_POST['profile'] ?? '', true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new InvalidArgumentException('Submit valid student information.');
    $account = validateStudentAccount($input);
    validateStudentRegistration($input, $account['email']);
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!file_exists($configPath)) throw new RuntimeException('Database configuration is unavailable.');
    $config = require $configPath;
    $pdo = new PDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    $created = createStudentAccount($pdo, $input);
    session_regenerate_id(true);
    $_SESSION = ['user_id' => $created['userId'], 'email' => $created['email'], 'role' => 'student'];
    accountResponse(201, ['success' => true, 'message' => 'Your account has been created. You are now signed in.', 'studentId' => $created['studentId']]);
} catch (InvalidArgumentException | JsonException $error) {
    accountResponse(422, ['success' => false, 'message' => $error instanceof JsonException ? 'Submit valid student information.' : $error->getMessage()]);
} catch (PDOException $error) {
    error_log('Student account database error: ' . $error->getMessage());
    $duplicate = (string)$error->getCode() === '23000';
    accountResponse($duplicate ? 409 : 503, ['success' => false, 'message' => $duplicate
        ? 'That email or student ID is already in use. Please log in or use different information.'
        : 'Unable to create your account right now.']);
} catch (Throwable $error) {
    error_log('Student account error: ' . $error->getMessage());
    accountResponse(503, ['success' => false, 'message' => 'Unable to create your account right now.']);
}
