<?php

require_once __DIR__ . '/forgot_password_validation.php';

/**
 * Validate a forgot-password request and delegate valid requests to
 * the OTP workflow.
 *
 * Valid UB addresses receive the same public response whether or not
 * an account exists. The OTP workflow privately determines whether an
 * email should be sent.
 */
function processForgotPasswordRequest(
    array $formData,
    callable $requestOtp
): array {
    $email = isset($formData['email'])
        ? trim((string) $formData['email'])
        : '';

    $validationError = validateForgotPasswordEmail($email);

    if ($validationError !== null) {
        return [
            'success' => false,
            'message' => $validationError,
            'email' => $email,
        ];
    }

    $requestOtp($email);

    return [
        'success' => true,
        'message' => 'Your recovery request has been received.',
        'email' => $email,
    ];
}