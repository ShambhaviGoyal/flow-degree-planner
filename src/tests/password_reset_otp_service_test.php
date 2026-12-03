<?php

require_once __DIR__
    . '/../backend/features/password-recovery/password_reset_otp_service.php';

$failureCount = 0;

$check = function (
    bool $condition,
    string $name
) use (&$failureCount): void {
    if ($condition) {
        echo "[PASS] {$name}\n";
        return;
    }

    $failureCount++;
    echo "[FAIL] {$name}\n";
};

$otpValuesAreValid = true;

for ($index = 0; $index < 100; $index++) {
    $generatedOtp = generatePasswordResetOtp();

    if (!preg_match('/\A[0-9]{6}\z/', $generatedOtp)) {
        $otpValuesAreValid = false;
        break;
    }
}

$check(
    $otpValuesAreValid,
    'generates six-digit OTP values'
);

$otpSecret = str_repeat('a', 64);
$hashedOtp = hashPasswordResetOtp('123456', $otpSecret);

$check(
    strlen($hashedOtp) === 64,
    'creates a 64-character OTP hash'
);
$check(
    $hashedOtp !== '123456',
    'does not store the plaintext OTP'
);
$check(
    hashPasswordResetOtp('123456', $otpSecret) === $hashedOtp,
    'creates a stable hash for verification'
);
$check(
    hashPasswordResetOtp('123456', str_repeat('b', 64))
        !== $hashedOtp,
    'uses the private OTP secret'
);

$storedOtp = [];
$emailedOtp = null;
$invalidatedOtpId = null;

$registeredResult = issuePasswordResetOtp(
    'student@buffalo.edu',
    $otpSecret,
    function (string $email): ?array {
        return [
            'student_id' => 17,
            'email' => $email,
        ];
    },
    function (int $studentId, string $notBefore): bool {
        return false;
    },
    function (
        int $studentId,
        string $otpHash,
        string $expiresAt,
        string $createdAt
    ) use (&$storedOtp): int {
        $storedOtp = [
            'student_id' => $studentId,
            'otp_hash' => $otpHash,
            'expires_at' => $expiresAt,
            'created_at' => $createdAt,
        ];

        return 42;
    },
    function (
        int $otpId,
        string $invalidatedAt
    ) use (&$invalidatedOtpId): void {
        $invalidatedOtpId = $otpId;
    },
    function (
        string $email,
        string $otp
    ) use (&$emailedOtp): bool {
        $emailedOtp = $otp;
        return true;
    },
    new DateTimeImmutable(
        '2026-09-29 01:00:00',
        new DateTimeZone('UTC')
    )
);

$check(
    $registeredResult['sent'] === true,
    'sends an OTP for a registered student'
);
$check(
    $storedOtp['student_id'] === 17,
    'associates the OTP with the student'
);
$check(
    $storedOtp['created_at'] === '2026-09-29 01:00:00',
    'stores the OTP creation time'
);
$check(
    $storedOtp['expires_at'] === '2026-09-29 01:10:00',
    'sets a ten-minute expiration'
);
$check(
    is_string($emailedOtp)
        && preg_match('/\A[0-9]{6}\z/', $emailedOtp) === 1,
    'sends a six-digit OTP'
);
$check(
    $storedOtp['otp_hash']
        === hashPasswordResetOtp($emailedOtp, $otpSecret),
    'stores the hash of the emailed OTP'
);
$check(
    $invalidatedOtpId === null,
    'keeps a successfully delivered OTP active'
);

$unexpectedOperations = 0;

$unregisteredResult = issuePasswordResetOtp(
    'missing@buffalo.edu',
    $otpSecret,
    function (): ?array {
        return null;
    },
    function () use (&$unexpectedOperations): bool {
        $unexpectedOperations++;
        return false;
    },
    function () use (&$unexpectedOperations): int {
        $unexpectedOperations++;
        return 1;
    },
    function () use (&$unexpectedOperations): void {
        $unexpectedOperations++;
    },
    function () use (&$unexpectedOperations): bool {
        $unexpectedOperations++;
        return true;
    }
);

$check(
    $unregisteredResult['account_found'] === false,
    'handles an unregistered address privately'
);
$check(
    $unexpectedOperations === 0,
    'does not store or email an OTP for an unregistered address'
);

$rateLimitedOperations = 0;

$rateLimitedResult = issuePasswordResetOtp(
    'student@buffalo.edu',
    $otpSecret,
    function (string $email): ?array {
        return [
            'student_id' => 17,
            'email' => $email,
        ];
    },
    function (): bool {
        return true;
    },
    function () use (&$rateLimitedOperations): int {
        $rateLimitedOperations++;
        return 1;
    },
    function () use (&$rateLimitedOperations): void {
        $rateLimitedOperations++;
    },
    function () use (&$rateLimitedOperations): bool {
        $rateLimitedOperations++;
        return true;
    }
);

$check(
    $rateLimitedResult['rate_limited'] === true,
    'limits rapid repeat requests'
);
$check(
    $rateLimitedOperations === 0,
    'does not store or email a rate-limited OTP'
);

$failedOtpId = null;

$deliveryFailureResult = issuePasswordResetOtp(
    'student@buffalo.edu',
    $otpSecret,
    function (string $email): ?array {
        return [
            'student_id' => 17,
            'email' => $email,
        ];
    },
    function (): bool {
        return false;
    },
    function (): int {
        return 99;
    },
    function (
        int $otpId,
        string $invalidatedAt
    ) use (&$failedOtpId): void {
        $failedOtpId = $otpId;
    },
    function (): bool {
        return false;
    }
);

$check(
    $deliveryFailureResult['delivery_failed'] === true,
    'reports an email-delivery failure internally'
);
$check(
    $failedOtpId === 99,
    'invalidates an OTP whose email was not delivered'
);

echo "\n";

if ($failureCount === 0) {
    echo "All password-reset OTP service tests passed.\n";
    exit(0);
}

echo "{$failureCount} password-reset OTP service test(s) failed.\n";
exit(1);