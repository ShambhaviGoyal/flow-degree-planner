<?php

header('Content-Type: application/json; charset=UTF-8');

$allowedOrigins = [
    'https://aptitude.cse.buffalo.edu',
    'http://localhost:5173',
    'http://127.0.0.1:5173',
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed.',
    ]);
    exit;
}

require_once __DIR__ . '/advisor_database.php';
require_once __DIR__ . '/advisor_verification_service.php';

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request body.',
    ]);
    exit;
}

$email = strtolower(trim((string) ($data['email'] ?? '')));
$code = trim((string) ($data['code'] ?? ''));

if ($email === '' || !preg_match('/\A[0-9]{6}\z/', $code)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter the 6-digit verification code.',
    ]);
    exit;
}

$configPath =
    dirname(__DIR__, 2) .
    '/config/database_information.php';
try {
    $pdo = createAdvisorDatabaseConnection($configPath);
    $config = require $configPath;

    $statement = $pdo->prepare("
        SELECT *
        FROM advisor_registration_otps
        WHERE LOWER(email) = LOWER(?)
        LIMIT 1
    ");

    $statement->execute([$email]);
    $registration = $statement->fetch();

    if ($registration === false) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'No pending Advisor registration was found.',
        ]);
        exit;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $expiresAt = new DateTimeImmutable(
        $registration['expires_at'],
        new DateTimeZone('UTC')
    );

    if ($expiresAt <= $now) {
        $delete = $pdo->prepare("
            DELETE FROM advisor_registration_otps
            WHERE LOWER(email) = LOWER(?)
        ");
        $delete->execute([$email]);

        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' =>
                'The verification code has expired. Please request a new code.',
        ]);
        exit;
    }

    $submittedHash = hashAdvisorOtp(
        $code,
        (string) $config['otp_secret']
    );

    if (!hash_equals(
        (string) $registration['otp_hash'],
        $submittedHash
    )) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Incorrect verification code.',
        ]);
        exit;
    }

    // Re-check whitelist at account creation time.
    $approved = $pdo->prepare("
        SELECT advisor_id, active, registered
        FROM approved_advisors
        WHERE LOWER(email) = LOWER(?)
        LIMIT 1
    ");

    $approved->execute([$email]);
    $approvedAdvisor = $approved->fetch();

    if (
        $approvedAdvisor === false ||
        (int) $approvedAdvisor['active'] !== 1
    ) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' =>
                'This email is no longer approved for Advisor registration.',
        ]);
        exit;
    }

    if ((int) $approvedAdvisor['registered'] === 1) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'An Advisor account already exists for this email.',
        ]);
        exit;
    }

    $pdo->beginTransaction();

    $insertUser = $pdo->prepare("
        INSERT INTO users (
            email,
            password_hash,
            role
        )
        VALUES (?, ?, 'advisor')
    ");

    $insertUser->execute([
        $email,
        $registration['password_hash'],
    ]);

    $userId = (int) $pdo->lastInsertId();

    $insertProfile = $pdo->prepare("
        INSERT INTO advisor_profiles (
            user_id,
            first_name,
            last_name,
            department,
            office_number,
            availability
        )
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $insertProfile->execute([
        $userId,
        $registration['first_name'],
        $registration['last_name'],
        $registration['department'],
        $registration['office_number'],
        $registration['availability'],
    ]);

    $markRegistered = $pdo->prepare("
        UPDATE approved_advisors
        SET registered = 1
        WHERE LOWER(email) = LOWER(?)
    ");
    $markRegistered->execute([$email]);

    // OTP can be used only once.
    $deleteOtp = $pdo->prepare("
        DELETE FROM advisor_registration_otps
        WHERE LOWER(email) = LOWER(?)
    ");
    $deleteOtp->execute([$email]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Advisor account created successfully.',
    ]);

} catch (Throwable $error) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Advisor verification error: ' .
        $error->getMessage()
    );

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to verify Advisor account.',
    ]);
}
