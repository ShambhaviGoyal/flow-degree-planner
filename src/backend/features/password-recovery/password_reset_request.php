<?php

require_once __DIR__ . '/password_reset_validation.php';
require_once __DIR__ . '/password_reset_otp_service.php';

/**
 * Validate and process a submitted password-reset request.
 */
function processPasswordResetSubmission(
    array $formData,
    string $otpSecret,
    callable $completePasswordReset,
    ?DateTimeImmutable $now = null
): array {
    $validation = validatePasswordResetSubmission($formData);

    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    $otpHash = hashPasswordResetOtp(
        $validation['otp'],
        $otpSecret
    );

    $passwordHash = password_hash(
        $validation['new_password'],
        PASSWORD_DEFAULT
    );

    if ($passwordHash === false) {
        throw new RuntimeException(
            'Unable to securely hash the new password.'
        );
    }

    $utc = new DateTimeZone('UTC');
    $completedAt = $now === null
        ? new DateTimeImmutable('now', $utc)
        : $now->setTimezone($utc);

    $completed = $completePasswordReset(
        $otpHash,
        $passwordHash,
        $completedAt->format('Y-m-d H:i:s')
    );

    if (!$completed) {
        return [
            'success' => false,
            'message' => 'The verification code is invalid or has expired.',
        ];
    }

    return [
        'success' => true,
        'message' => 'Your password has been reset successfully.',
    ];
}