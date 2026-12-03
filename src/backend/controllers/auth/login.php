<?php

require_once __DIR__ . '/../../features/auth/session_cookie.php';
configureSessionCookie();
session_start();

header("Content-Type: application/json; charset=UTF-8");


/*
 * Only allow POST requests
 */
if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Method not allowed."
    ]);

    exit;
}


/*
 * Read JSON sent from login.js
 */
$rawData = file_get_contents("php://input");

$data = json_decode($rawData, true);


if (!is_array($data)) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Invalid request data."
    ]);

    exit;
}


foreach (['email','password','role'] as $key) if (!is_string($data[$key] ?? null)) {
    http_response_code(422); echo json_encode(['success'=>false,'message'=>'Email, password and role must be text.']); exit;
}

/*
 * Get login information
 */
$email = strtolower(
    trim($data["email"] ?? "")
);

$password =
    $data["password"] ?? "";

$role = strtolower(
    trim($data["role"] ?? "")
);


/*
 * Check required fields
 */
if (!is_string($password) || strlen($password)>4096 || strlen($email)>254) {
    http_response_code(422); echo json_encode(['success'=>false,'message'=>'Email must be 254 characters or fewer and password must be 4096 bytes or fewer.']); exit;
}
if (
    $email === "" ||
    $password === "" ||
    $role === ""
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" =>
            "Email, password, and account type are required."
    ]);

    exit;
}


/*
 * Validate email format
 */
if (
    !filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    )
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" =>
            "Invalid email address."
    ]);

    exit;
}


/*
 * Require @buffalo.edu email
 */
$requiredDomain = "@buffalo.edu";

if (
    substr(
        $email,
        -strlen($requiredDomain)
    ) !== $requiredDomain
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" =>
            "Please use your @buffalo.edu email."
    ]);

    exit;
}


/*
 * Validate account type
 */
$allowedRoles = [
    "student",
    "advisor"
];

if (
    !in_array(
        $role,
        $allowedRoles,
        true
    )
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" =>
            "Invalid account type."
    ]);

    exit;
}


/*
 * Shared configuration lives at src/config/database_information.php.
 * This endpoint lives at src/backend/controllers/auth/login.php.
 */
$configPath =
    dirname(__DIR__, 2) .
    "/config/database_information.php";


if (!file_exists($configPath)) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" =>
            "Database configuration was not found."
    ]);

    exit;
}


$config = require $configPath;


try {

    /*
     * Connect to MySQL
     */
    $dsn =
        "mysql:host=" .
        $config["host"] .
        ";dbname=" .
        $config["database"] .
        ";charset=utf8mb4";


    $pdo = new PDO(
        $dsn,
        $config["username"],
        $config["password"]
    );


    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );


    // Real prepared statements: the database receives the query and the data separately.
    $pdo->setAttribute(
        PDO::ATTR_EMULATE_PREPARES,
        false
    );


    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );


    /*
     * Find matching user
     */
    $statement = $pdo->prepare("
        SELECT
            id,
            email,
            password_hash,
            role

        FROM users

        WHERE email = :email
        AND role = :role

        LIMIT 1
    ");


    $statement->execute([
        ":email" => $email,
        ":role" => $role
    ]);


    $user =
        $statement->fetch();

    /*
     * Wrong email / password / role
     */
    if (
        !$user ||
        !password_verify(
            $password,
            $user["password_hash"]
        )
    ) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" =>
                "Incorrect email, password, or account type."
        ]);

        exit;
    }
$user["role"] = strtolower($user["role"]);

/*
 * Advisors must still be approved and active.
 */
if ($user["role"] === "advisor") {

    $advisorStatement = $pdo->prepare("
        SELECT 1
        FROM approved_advisors
        WHERE email = :email
        AND active = 1
        AND registered = 1
        LIMIT 1
    ");

    $advisorStatement->execute([
        ":email" => $email
    ]);

    $approvedAdvisor =
        $advisorStatement->fetch();

    if (!$approvedAdvisor) {

        http_response_code(403);

        echo json_encode([
            "success" => false,
            "message" =>
                "This Advisor account is not currently authorized."
        ]);

        exit;
    }
}

    /*
     * Login successful
     */
    session_regenerate_id(true);


    $_SESSION["user_id"] =
        $user["id"];

    $_SESSION["email"] =
        $user["email"];

    $_SESSION["role"] =
        $user["role"];


    /*
     * Redirect user based on role
     */
    if ($user["role"] === "student") {

    $redirect =
        "/CSE442/2026-Fall/cse-442d/app/#/dashboard";

} elseif ($user["role"] === "advisor") {

    /*
     * Advisor dashboard has not been implemented yet.
     * The React login page handles this state.
     */
    $redirect =
        "/CSE442/2026-Fall/cse-442d/app/#/login";

} else {

    $redirect =
        "/CSE442/2026-Fall/cse-442d/app/#/login";
}


    /*
     * Send successful response
     */
    echo json_encode([
        "success" => true,
        "message" => "Login successful.",
        "role" => $user["role"],
        "redirect" => $redirect
    ]);

    exit;


} catch (PDOException $error) {

    error_log(
        "Login database error: " .
        $error->getMessage()
    );


    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" =>
            "Database login error."
    ]);

    exit;
}
