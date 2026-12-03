<?php

const PASSWORD_RESET_MINIMUM_LENGTH = 8;
const PASSWORD_RESET_MAXIMUM_LENGTH = 72;

/**
 * Validate a submitted OTP and new password.
 */
function validatePasswordResetSubmission(array $formData): array
{
    $otp = isset($formData['otp'])
        ? trim((string) $formData['otp'])
        : '';

    $newPassword = isset($formData['new_password'])
        ? (string) $formData['new_password']
        : '';

    $confirmPassword = isset($formData['confirm_password'])
        ? (string) $formData['confirm_password']
        : '';

    if ($otp === '') {
        return [
            'valid' => false,
            'message' => 'Verification code is required.',
        ];
    }

    if (!preg_match('/\A[0-9]{6}\z/', $otp)) {
        return [
            'valid' => false,
            'message' => 'Enter a valid 6-digit verification code.',
        ];
    }

    if ($newPassword === '') {
        return [
            'valid' => false,
            'message' => 'New password is required.',
        ];
    }

    $passwordLength = strlen($newPassword);

    if ($passwordLength < PASSWORD_RESET_MINIMUM_LENGTH) {
        return [
            'valid' => false,
            'message' => 'New password must be at least 8 characters.',
        ];
    }

    if ($passwordLength > PASSWORD_RESET_MAXIMUM_LENGTH) {
        return [
            'valid' => false,
            'message' => 'New password must be 72 bytes or fewer.',
        ];
    }

    if (str_contains($newPassword, "\0")) return ['valid'=>false,'message'=>'Passwords cannot contain null characters.'];
    if ($confirmPassword === '') {
        return [
            'valid' => false,
            'message' => 'Please confirm your new password.',
        ];
    }

    if (!hash_equals($newPassword, $confirmPassword)) {
        return [
            'valid' => false,
            'message' => 'Passwords must match.',
        ];
    }

    return [
        'valid' => true,
        'message' => null,
        'otp' => $otp,
        'new_password' => $newPassword,
    ];
}