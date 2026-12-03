<?php

/**
 * Find the student account associated with an email address.
 */
function findStudentForPasswordReset(
    PDO $pdo,
    string $email
): ?array {
    $statement = $pdo->prepare(
        'SELECT student_id, email
         FROM students
         WHERE email = ?
         LIMIT 1'
    );

    $statement->execute([$email]);
    $student = $statement->fetch();

    return $student === false ? null : $student;
}

/**
 * Determine whether this student recently requested another OTP.
 */
function passwordResetOtpWasRecentlyRequested(
    PDO $pdo,
    int $studentId,
    string $notBefore
): bool {
    $statement = $pdo->prepare(
        'SELECT 1
         FROM password_reset_otps
         WHERE student_id = ?
           AND created_at >= ?
         ORDER BY created_at DESC
         LIMIT 1'
    );

    $statement->execute([$studentId, $notBefore]);

    return $statement->fetchColumn() !== false;
}

/**
 * Invalidate every unused OTP previously issued to the student.
 */
function invalidateActivePasswordResetOtps(
    PDO $pdo,
    int $studentId,
    string $invalidatedAt
): void {
    $statement = $pdo->prepare(
        'UPDATE password_reset_otps
         SET invalidated_at = ?
         WHERE student_id = ?
           AND used_at IS NULL
           AND invalidated_at IS NULL'
    );

    $statement->execute([$invalidatedAt, $studentId]);
}

/**
 * Store a new password-reset OTP and return its database identifier.
 */
function createPasswordResetOtp(
    PDO $pdo,
    int $studentId,
    string $otpHash,
    string $expiresAt,
    string $createdAt
): int {
    $statement = $pdo->prepare(
        'INSERT INTO password_reset_otps (
            student_id,
            otp_hash,
            expires_at,
            created_at
         ) VALUES (?, ?, ?, ?)'
    );

    $statement->execute([
        $studentId,
        $otpHash,
        $expiresAt,
        $createdAt,
    ]);

    return (int) $pdo->lastInsertId();
}

/**
 * Invalidate a specific OTP, including one whose email could not be sent.
 */
function invalidatePasswordResetOtp(
    PDO $pdo,
    int $otpId,
    string $invalidatedAt
): void {
    $statement = $pdo->prepare(
        'UPDATE password_reset_otps
         SET invalidated_at = ?
         WHERE otp_id = ?
           AND used_at IS NULL
           AND invalidated_at IS NULL'
    );

    $statement->execute([$invalidatedAt, $otpId]);
}

/**
 * Atomically replace all active OTPs with a newly generated OTP.
 */
function replaceActivePasswordResetOtp(
    PDO $pdo,
    int $studentId,
    string $otpHash,
    string $expiresAt,
    string $createdAt
): int {
    $pdo->beginTransaction();

    try {
        invalidateActivePasswordResetOtps(
            $pdo,
            $studentId,
            $createdAt
        );

        $otpId = createPasswordResetOtp(
            $pdo,
            $studentId,
            $otpHash,
            $expiresAt,
            $createdAt
        );

        $pdo->commit();

        return $otpId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}