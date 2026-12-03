<?php

/**
 * Use an active OTP and atomically update the student's password hash.
 */
function completeStudentPasswordReset(
    PDO $pdo,
    string $otpHash,
    string $passwordHash,
    string $completedAt
): bool {
    $pdo->beginTransaction();

    try {
        $findOtp = $pdo->prepare(
            'SELECT otp_id, student_id
             FROM password_reset_otps
             WHERE otp_hash = ?
               AND used_at IS NULL
               AND invalidated_at IS NULL
               AND expires_at > ?
             ORDER BY created_at DESC, otp_id DESC
             LIMIT 1
             FOR UPDATE'
        );

        $findOtp->execute([
            $otpHash,
            $completedAt,
        ]);

        $otpRecord = $findOtp->fetch();

        if ($otpRecord === false) {
            $pdo->rollBack();
            return false;
        }

        $otpId = (int) $otpRecord['otp_id'];
        $studentId = (int) $otpRecord['student_id'];

        $updatePassword = $pdo->prepare(
            'UPDATE students AS s
             INNER JOIN users AS u
                 ON u.id = s.user_id
             SET s.password_hash = ?,
                 u.password_hash = ?
             WHERE s.student_id = ?'
        );

        $updatePassword->execute([
            $passwordHash,
            $passwordHash,
            $studentId,
        ]);

        if ($updatePassword->rowCount() < 1) {
            throw new RuntimeException(
                'The student account is not linked to a login account.'
            );
        }

        $markOtpUsed = $pdo->prepare(
            'UPDATE password_reset_otps
             SET used_at = ?
             WHERE otp_id = ?
               AND used_at IS NULL
               AND invalidated_at IS NULL'
        );

        $markOtpUsed->execute([
            $completedAt,
            $otpId,
        ]);

        if ($markOtpUsed->rowCount() !== 1) {
            throw new RuntimeException(
                'The OTP could not be marked as used.'
            );
        }

        $invalidateOtherOtps = $pdo->prepare(
            'UPDATE password_reset_otps
             SET invalidated_at = ?
             WHERE student_id = ?
               AND otp_id <> ?
               AND used_at IS NULL
               AND invalidated_at IS NULL'
        );

        $invalidateOtherOtps->execute([
            $completedAt,
            $studentId,
            $otpId,
        ]);

        $pdo->commit();

        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}