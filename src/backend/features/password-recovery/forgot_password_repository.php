<?php

/**
 * Create the database connection used by forgot-password requests.
 */
function createForgotPasswordDatabaseConnection(string $configPath): PDO
{
    if (!file_exists($configPath)) {
        throw new RuntimeException('Database configuration file was not found.');
    }

    $config = require $configPath;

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

$pdo->exec("SET time_zone = '+00:00'");

return $pdo;
}

/**
 * Determine whether a student account exists for an email address.
 */
function forgotPasswordAccountExists(PDO $pdo, string $email): bool
{
    $statement = $pdo->prepare(
        'SELECT 1 FROM students WHERE LOWER(email) = LOWER(?) LIMIT 1'
    );

    $statement->execute([$email]);

    return $statement->fetchColumn() !== false;
}