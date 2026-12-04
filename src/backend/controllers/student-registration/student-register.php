<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/student-registration/registration.php';
function registrationResponse(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET','POST'], true)) {
    header('Allow: GET, POST');
    registrationResponse(405, ['success'=>false,'message'=>'Method not allowed.']);
}
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'student') {
    registrationResponse(401, ['success'=>false,'message'=>'Please log in with a student account before saving your information.']);
}
$_SESSION['registration_csrf'] ??= bin2hex(random_bytes(32));
if ($method === 'GET') {
    registrationResponse(200, ['success'=>true,'csrfToken'=>$_SESSION['registration_csrf'],'email'=>$_SESSION['email'] ?? '']);
}
if (!hash_equals($_SESSION['registration_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    registrationResponse(403, ['success'=>false,'message'=>'Please reload the page before saving.']);
}
try {
    $input = json_decode($_POST['profile'] ?? '', true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new InvalidArgumentException('Submit valid student information.');
    $data = $input;
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!file_exists($configPath)) throw new RuntimeException('Database configuration is unavailable.');
    $config = require $configPath;
    $pdo = new PDO("mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4", $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]);
    $id = saveStudentRegistration($pdo, (int)$_SESSION['user_id'], $data);
    registrationResponse(200, ['success'=>true,'message'=>'Your student information has been saved.','studentId'=>$id]);
} catch (InvalidArgumentException | JsonException $error) {
    registrationResponse(422, ['success'=>false,'message'=>$error instanceof JsonException ? 'Submit valid student information.' : $error->getMessage()]);
} catch (PDOException $error) {
    error_log('Student registration database error: '.$error->getMessage());
    registrationResponse($error->getCode() === '23000' ? 409 : 503, ['success'=>false,'message'=>$error->getCode() === '23000' ? 'That student ID or email is already associated with another profile.' : 'Unable to save your student information right now.']);
} catch (Throwable $error) {
    error_log('Student registration error: '.$error->getMessage());
    registrationResponse(503, ['success'=>false,'message'=>'Unable to save your student information right now.']);
}
