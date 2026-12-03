<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../features/auth/current_user.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success'=>false, 'message'=>'Method not allowed.']);
    exit;
}
$session = $_SESSION;
session_write_close();

$pdo = null;
try {
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (file_exists($configPath)) {
        $config = require $configPath;
        $pdo = new PDO(
            "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
            $config['username'], $config['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false]
        );
    }
} catch (Throwable $error) {
    // Without the database the navigation bar still works, showing the email name.
    error_log('Session database error: ' . $error->getMessage());
}

$user = describeCurrentUser($session, $pdo);
if ($user === null) {
    http_response_code(401);
    echo json_encode(['success'=>false, 'message'=>'Please log in.']);
    exit;
}
echo json_encode(['success'=>true, 'user'=>$user]);
