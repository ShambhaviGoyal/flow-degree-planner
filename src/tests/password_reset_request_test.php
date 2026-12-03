<?php

require_once __DIR__
    . '/../backend/features/password-recovery/password_reset_request.php';

$otpSecret = str_repeat('a', 64);
$fixedTime = new DateTimeImmutable(
    '2026-09-28 22:30:00',
    new DateTimeZone('UTC')
);

$validForm = [
    'otp' => '123456',
    'new_password' => 'secure-pass-123',
    'confirm_password' => 'secure-pass-123',
];

$failureCount = 0;

function recordPasswordResetTest(
    bool $condition,
    string $name,
    int &$failureCount
): void {
    if ($condition) {
        echo "[PASS] {$name}\n";
        return;
    }

    $failureCount++;
    echo "[FAIL] {$name}\n";
}

$capturedOtpHash = null;
$capturedPasswordHash = null;
$capturedCompletedAt = null;

$successResult = processPasswordResetSubmission(
    $validForm,
    $otpSecret,
    function (
        string $otpHash,
        string $passwordHash,
        string $completedAt
    ) use (
        &$capturedOtpHash,
        &$capturedPasswordHash,
        &$capturedCompletedAt
    ): bool {
        $capturedOtpHash = $otpHash;
        $capturedPasswordHash = $passwordHash;
        $capturedCompletedAt = $completedAt;

        return true;
    },
    $fixedTime
);

recordPasswordResetTest(
    $successResult['success'] === true
        && $successResult['message']
            === 'Your password has been reset successfully.',
    'returns success after completing the reset',
    $failureCount
);

recordPasswordResetTest(
    $capturedOtpHash
        === hash_hmac('sha256', '123456', $otpSecret),
    'uses the keyed OTP hash for lookup',
    $failureCount
);

recordPasswordResetTest(
    is_string($capturedPasswordHash)
        && $capturedPasswordHash !== 'secure-pass-123'
        && password_verify(
            'secure-pass-123',
            $capturedPasswordHash
        ),
    'securely hashes the new password',
    $failureCount
);

recordPasswordResetTest(
    $capturedCompletedAt === '2026-09-28 22:30:00',
    'passes a UTC completion timestamp',
    $failureCount
);

$invalidCodeResult = processPasswordResetSubmission(
    $validForm,
    $otpSecret,
    function (): bool {
        return false;
    },
    $fixedTime
);

recordPasswordResetTest(
    $invalidCodeResult['success'] === false
        && $invalidCodeResult['message']
            === 'The verification code is invalid or has expired.',
    'returns one message for invalid expired or used codes',
    $failureCount
);

$callbackCalledForInvalidInput = false;

$invalidInputResult = processPasswordResetSubmission(
    [
        'otp' => 'invalid',
        'new_password' => 'secure-pass-123',
        'confirm_password' => 'secure-pass-123',
    ],
    $otpSecret,
    function () use (&$callbackCalledForInvalidInput): bool {
        $callbackCalledForInvalidInput = true;
        return true;
    },
    $fixedTime
);

recordPasswordResetTest(
    $invalidInputResult['success'] === false
        && !$callbackCalledForInvalidInput,
    'rejects invalid input before database processing',
    $failureCount
);

echo "\n";

if ($failureCount === 0) {
    echo "All password-reset request tests passed.\n";
    exit(0);
}

echo "{$failureCount} password-reset request test(s) failed.\n";
exit(1);