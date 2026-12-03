<?php

// RESPONSE SETUP
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

// STUDENT IDENTIFICATION
// Temporary server-only test identity until the team's login task is integrated.
// TODO: Use the authenticated session user ID and query students.user_id instead.
$studentId = filter_var(
    getenv('STUDENT_HOME_DEV_STUDENT_ID'),
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($studentId === false) {
    http_response_code(401);
    echo json_encode(['error' => 'Student identification is unavailable.']);
    exit;
}

try {
    // DATABASE CONNECTION
    $configPath = __DIR__ . '/../database_information.php';

    if (!file_exists($configPath)) {
        throw new RuntimeException('Database configuration file was not found.');
    }

    $config = require $configPath;

    foreach (['host', 'database', 'username', 'password'] as $key) {
        if (!isset($config[$key]) || !is_string($config[$key])) {
            throw new RuntimeException('Database configuration is invalid.');
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['database']
    );

    $pdo = new PDO(
        $dsn,
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // STUDENT HOMEPAGE QUERY
    // Keep major filters in the join so students without a major still appear.
    $statement = $pdo->prepare(
        "SELECT s.first_name, s.preferred_name,
                p.program_id, p.program_name, p.department, p.catalog_year, p.status
         FROM students AS s
         LEFT JOIN student_programs AS p
             ON p.student_id = s.student_id
             AND p.program_type = 'Major'
             AND p.status = 'Active'
         WHERE s.student_id = ?
         ORDER BY p.program_id ASC
         LIMIT 1"
    );
    $statement->execute([$studentId]);
    $student = $statement->fetch();

    // RESPONSE
    if ($student === false) {
        http_response_code(404);
        echo json_encode(['error' => 'Student not found.']);
        exit;
    }

    $preferredName = trim($student['preferred_name'] ?? '');
    $response = [
        'studentName' => $preferredName !== ''
            ? $preferredName
            : $student['first_name'],
        'degree' => $student['program_id'] === null ? null : [
            'programName' => $student['program_name'],
            'department' => $student['department'],
            'catalogYear' => $student['catalog_year'],
            'status' => $student['status'],
        ],
    ];

    $json = json_encode($response, JSON_THROW_ON_ERROR);
    http_response_code(200);
    echo $json;
    
} catch (Throwable $error) {
    error_log('Student-homepage database error: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Unable to load student homepage right now.']);
}
