<?php

/** Resolve the signed-in student, or an explicitly configured server-side demo ID. */
function resolveStudentId(PDO $pdo): ?int
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'student') {
        $statement = $pdo->prepare(
            'SELECT student_id FROM students WHERE user_id = ? OR email = ?
             ORDER BY (user_id = ?) DESC LIMIT 1'
        );
        $statement->execute([
            $_SESSION['user_id'], $_SESSION['email'] ?? '', $_SESSION['user_id'],
        ]);
        $id = $statement->fetchColumn();
        return $id === false ? null : (int) $id;
    }
    // This is configured by the server, never supplied in a request.
    $id = filter_var(getenv('STUDENT_HOME_DEV_STUDENT_ID'), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}
