<?php
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$databaseMessage = "Database config file was not found.";
$databaseStatus = "not-connected";
$helloMessage = "";

$configPath = dirname(__DIR__) . "/config/database_information.php";

if (file_exists($configPath)) {
    $config = require $configPath;

    $host = $config["host"];
    $database = $config["database"];
    $username = $config["username"];
    $password = $config["password"];

    try {
        $dsn = "mysql:host=$host;dbname=$database;charset=utf8mb4";

        $pdo = new PDO($dsn, $username, $password, [PDO::ATTR_EMULATE_PREPARES => false]);

        $stmt = $pdo->query("SELECT message FROM messages LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $helloMessage = $row["message"];
            $databaseMessage = "Database connected successfully.";
            $databaseStatus = "connected";
        } else {
            $databaseMessage = "Database connected, but no data was found.";
            $databaseStatus = "not-connected";
        }
    } catch (PDOException $error) {
        $databaseMessage = "Database connection failed.";
        $databaseStatus = "not-connected";

        error_log("Database error: " . $error->getMessage());
    }
}

echo json_encode(compact('databaseMessage', 'databaseStatus', 'helloMessage'), JSON_THROW_ON_ERROR);
