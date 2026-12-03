<?php
require_once __DIR__ . '/registration.php';

function validateStudentAccount(array $input): array
{
    $email = $input['email'] ?? null;
    $password = $input['password'] ?? null;
    if (!is_string($email) || strlen($email) > 255
        || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
        || !preg_match('/@buffalo\.edu$/i', trim($email))) {
        throw new InvalidArgumentException('Enter a valid @buffalo.edu email address.');
    }
    // PASSWORD_DEFAULT currently uses bcrypt, which accepts at most 72 bytes.
    if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72
        || str_contains($password, "\0")) {
        throw new InvalidArgumentException('Use a password between 8 and 72 bytes without null characters.');
    }
    return ['email' => strtolower(trim($email)), 'password' => $password];
}

/** Create the account and every profile section in a single transaction. */
function createStudentAccount(PDO $pdo, array $input): array
{
    $account = validateStudentAccount($input);
    $profile = validateStudentRegistration($input, $account['email']);
    $hash = password_hash($account['password'], PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        // Do not adopt a pre-existing profile through this public signup flow.
        $existing = $pdo->prepare('SELECT student_id FROM students WHERE email = ?');
        $existing->execute([$account['email']]);
        if ($existing->fetchColumn() !== false) {
            throw new InvalidArgumentException('An account or profile already uses this email. Please log in or recover your password.');
        }
        $query = $pdo->prepare('INSERT INTO users (email, password_hash, role) VALUES (?, ?, ?)');
        $query->execute([$account['email'], $hash, 'student']);
        $userId = (int)$pdo->lastInsertId();
        $studentId = saveStudentRegistration($pdo, $userId, $profile, false);
        $pdo->commit();
        return ['userId' => $userId, 'studentId' => $studentId, 'email' => $account['email']];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
