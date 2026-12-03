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
require_once __DIR__ . '/advisor_verification_email.php';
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
foreach (['email','password','firstName','lastName','officeNumber','availability'] as $key) if (isset($data[$key]) && !is_string($data[$key])) {
    http_response_code(422); echo json_encode(['success'=>false,'message'=>'Registration fields must be text.']); exit;
}
$password = (string) ($data['password'] ?? '');
$firstNameInput = trim((string) ($data['firstName'] ?? ''));
$lastNameInput = trim((string) ($data['lastName'] ?? ''));
$officeNumber = trim((string) ($data['officeNumber'] ?? ''));
$availability = trim((string) ($data['availability'] ?? ''));

if (
    $email === '' ||
    $password === '' ||
    $firstNameInput === '' ||
    $lastNameInput === ''
) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please complete all required fields.',
    ]);
    exit;
}

if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please use a valid @buffalo.edu email.',
    ]);
    exit;
}

$atPosition = strrpos($email, '@');
$domain = strtolower(substr($email, $atPosition + 1));

if ($domain !== 'buffalo.edu') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Please use a valid @buffalo.edu email.',
    ]);
    exit;
}

if (strlen($email)>254 || mb_strlen($firstNameInput)>100 || mb_strlen($lastNameInput)>100 || mb_strlen($officeNumber)>100 || mb_strlen($availability)>1000) {
    http_response_code(422); echo json_encode(['success'=>false,'message'=>'Email/name/office/availability exceeds its allowed length (254/100/100/1000).']); exit;
}
if (strlen($password) < 8 || strlen($password)>72 || str_contains($password,"\0")) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Password must contain 8 to 72 bytes without null characters.',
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
        SELECT
            advisor_id,
            first_name,
            last_name,
            email,
            department,
            active,
            registered
        FROM approved_advisors
        WHERE LOWER(email) = LOWER(?)
        LIMIT 1
    ");

    $statement->execute([$email]);
    $approvedAdvisor = $statement->fetch();

    if (
        $approvedAdvisor === false ||
        (int) $approvedAdvisor['active'] !== 1
    ) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' =>
                'This email is not approved for Advisor registration. ' .
                'Please use your pre-approved university email.',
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

    $statement = $pdo->prepare("
        SELECT id
        FROM users
        WHERE LOWER(email) = LOWER(?)
          AND role = 'advisor'
        LIMIT 1
    ");

    $statement->execute([$email]);

    if ($statement->fetch() !== false) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'An Advisor account already exists for this email.',
        ]);
        exit;
    }

    $recent = $pdo->prepare("
        SELECT created_at
        FROM advisor_registration_otps
        WHERE LOWER(email) = LOWER(?)
          AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 60 SECOND)
        LIMIT 1
    ");

    $recent->execute([$email]);

    if ($recent->fetch() !== false) {
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'message' =>
                'A verification code was recently requested. ' .
                'Please wait one minute and try again.',
        ]);
        exit;
    }

    // Use approved database identity instead of user-entered identity.
    $firstName = (string) $approvedAdvisor['first_name'];
    $lastName = (string) $approvedAdvisor['last_name'];
    $department = (string) ($approvedAdvisor['department'] ?? '');

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    if ($passwordHash === false) {
        throw new RuntimeException('Unable to securely hash the password.');
    }

    $otp = generateAdvisorOtp();

    $otpHash = hashAdvisorOtp(
        $otp,
        (string) $config['otp_secret']
    );

    $utc = new DateTimeZone('UTC');
    $createdAt = new DateTimeImmutable('now', $utc);
    $expiresAt = $createdAt->add(
        new DateInterval(
            'PT' . ADVISOR_OTP_EXPIRATION_MINUTES . 'M'
        )
    );

    $statement = $pdo->prepare("
        INSERT INTO advisor_registration_otps (
            email,
            password_hash,
            first_name,
            last_name,
            department,
            office_number,
            availability,
            otp_hash,
            expires_at,
            created_at
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)

        ON DUPLICATE KEY UPDATE
            password_hash = VALUES(password_hash),
            first_name = VALUES(first_name),
            last_name = VALUES(last_name),
            department = VALUES(department),
            office_number = VALUES(office_number),
            availability = VALUES(availability),
            otp_hash = VALUES(otp_hash),
            expires_at = VALUES(expires_at),
            created_at = VALUES(created_at)
    ");

    $statement->execute([
        $email,
        $passwordHash,
        $firstName,
        $lastName,
        $department,
        $officeNumber,
        $availability,
        $otpHash,
        $expiresAt->format('Y-m-d H:i:s'),
        $createdAt->format('Y-m-d H:i:s'),
    ]);

    $advisorMailFrom =
    $config['advisor_mail_from']
    ?? $config['mail_from'];

$advisorMailFrom =
    $config['advisor_mail_from']
    ?? $config['mail_from'];

$emailSent = sendAdvisorVerificationEmail(
    $email,
    $otp,
    (string) $advisorMailFrom
);
    if (!$emailSent) {
        $delete = $pdo->prepare("
            DELETE FROM advisor_registration_otps
            WHERE LOWER(email) = LOWER(?)
        ");
        $delete->execute([$email]);

        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' =>
                'The verification email could not be sent. Please try again.',
        ]);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' =>
            'A 6-digit verification code was sent to your @buffalo.edu email.',
    ]);

} catch (Throwable $error) {
    error_log(
        'Advisor registration error: ' .
        $error->getMessage()
    );

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to complete Advisor registration.',
    ]);
}
