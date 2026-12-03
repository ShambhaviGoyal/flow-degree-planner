<?php

ini_set('display_errors', '0');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function advisorDashboardResponse(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    advisorDashboardResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if ($userId === false || $userId === null) {
    advisorDashboardResponse(401, ['success' => false, 'message' => 'Authentication required.']);
}
if (($_SESSION['role'] ?? '') !== 'advisor') {
    advisorDashboardResponse(403, ['success' => false, 'message' => 'Advisor access required.']);
}
session_write_close();

try {
    $configPath = dirname(__DIR__, 2) . '/config/database_information.php';
    if (!file_exists($configPath)) {
        throw new RuntimeException('Database configuration file was not found.');
    }
    $config = require $configPath;
    foreach (['host', 'database', 'username', 'password'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key])) {
            throw new RuntimeException('Database configuration is invalid.');
        }
    }

    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $statement = $pdo->prepare(
        "SELECT u.id, u.email, ap.first_name, ap.last_name,
                ap.department, ap.office_number
         FROM users AS u
         JOIN advisor_profiles AS ap ON ap.user_id = u.id
         WHERE u.id = ? AND u.role = 'advisor'
         LIMIT 1"
    );
    $statement->execute([(int)$userId]);
    $advisor = $statement->fetch();
    if ($advisor === false) {
        advisorDashboardResponse(404, ['success' => false, 'message' => 'Advisor profile not found.']);
    }

    // Appointment DATETIME values are stored as UTC. Compare against UTC and
    // append Z to the JSON timestamps so browsers do not treat them as local.
    $statement = $pdo->prepare(
        "SELECT a.appointment_id, a.starts_at, a.ends_at, a.status, a.location,
                s.student_id, s.first_name, s.last_name, s.preferred_name
         FROM appointments AS a
         JOIN students AS s ON s.student_id = a.student_id
         WHERE a.advisor_user_id = ?
           AND a.status = 'Scheduled'
           AND a.starts_at > ?
         ORDER BY a.starts_at ASC, a.appointment_id ASC"
    );
    $statement->execute([(int)$userId, gmdate('Y-m-d H:i:s')]);
    $appointments = [];
    foreach ($statement->fetchAll() as $row) {
        $preferredName = trim($row['preferred_name'] ?? '');
        $appointments[] = [
            'id' => (int)$row['appointment_id'],
            'student' => [
                'id' => (int)$row['student_id'],
                'displayName' => $preferredName !== ''
                    ? $preferredName
                    : trim($row['first_name'] . ' ' . $row['last_name']),
            ],
            'startsAt' => str_replace(' ', 'T', $row['starts_at']) . 'Z',
            'endsAt' => str_replace(' ', 'T', $row['ends_at']) . 'Z',
            'status' => $row['status'],
            'location' => $row['location'],
        ];
    }

    advisorDashboardResponse(200, [
        'success' => true,
        'advisor' => [
            'displayName' => trim($advisor['first_name'] . ' ' . $advisor['last_name']),
            'email' => $advisor['email'],
            'department' => $advisor['department'],
            'officeNumber' => $advisor['office_number'],
        ],
        'upcomingAppointments' => $appointments,
    ]);
} catch (Throwable $error) {
    error_log('Advisor dashboard database error: ' . $error->getMessage());
    advisorDashboardResponse(500, ['success' => false, 'message' => 'Unable to load advisor dashboard right now.']);
}
