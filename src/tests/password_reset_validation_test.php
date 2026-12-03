<?php

require_once __DIR__
    . '/../backend/features/password-recovery/password_reset_validation.php';

$testCases = [
    [
        'name' => 'accepts a valid OTP and matching password',
        'input' => [
            'otp' => '123456',
            'new_password' => 'secure-pass-123',
            'confirm_password' => 'secure-pass-123',
        ],
        'expectedValid' => true,
        'expectedMessage' => null,
    ],
    [
        'name' => 'requires a verification code',
        'input' => [
            'otp' => '',
            'new_password' => 'secure-pass-123',
            'confirm_password' => 'secure-pass-123',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'Verification code is required.',
    ],
    [
        'name' => 'requires exactly six OTP digits',
        'input' => [
            'otp' => '12a456',
            'new_password' => 'secure-pass-123',
            'confirm_password' => 'secure-pass-123',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'Enter a valid 6-digit verification code.',
    ],
    [
        'name' => 'requires a new password',
        'input' => [
            'otp' => '123456',
            'new_password' => '',
            'confirm_password' => '',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'New password is required.',
    ],
    [
        'name' => 'requires at least eight password characters',
        'input' => [
            'otp' => '123456',
            'new_password' => 'short',
            'confirm_password' => 'short',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'New password must be at least 8 characters.',
    ],
    [
        'name' => 'limits password length',
        'input' => [
            'otp' => '123456',
            'new_password' => str_repeat('a', 129),
            'confirm_password' => str_repeat('a', 129),
        ],
        'expectedValid' => false,
        'expectedMessage' => 'New password must be 72 bytes or fewer.',
    ],
    [
        'name' => 'requires password confirmation',
        'input' => [
            'otp' => '123456',
            'new_password' => 'secure-pass-123',
            'confirm_password' => '',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'Please confirm your new password.',
    ],
    [
        'name' => 'requires matching passwords',
        'input' => [
            'otp' => '123456',
            'new_password' => 'secure-pass-123',
            'confirm_password' => 'different-pass-123',
        ],
        'expectedValid' => false,
        'expectedMessage' => 'Passwords must match.',
    ],
];

$failureCount = 0;

foreach ($testCases as $testCase) {
    $result = validatePasswordResetSubmission($testCase['input']);

    $validMatches =
        $result['valid'] === $testCase['expectedValid'];

    $messageMatches =
        $result['message'] === $testCase['expectedMessage'];

    if ($validMatches && $messageMatches) {
        echo "[PASS] {$testCase['name']}\n";
        continue;
    }

    $failureCount++;

    echo "[FAIL] {$testCase['name']}\n";
    echo '  Expected valid: '
        . var_export($testCase['expectedValid'], true)
        . "\n";
    echo '  Actual valid:   '
        . var_export($result['valid'], true)
        . "\n";
    echo '  Expected message: '
        . var_export($testCase['expectedMessage'], true)
        . "\n";
    echo '  Actual message:   '
        . var_export($result['message'], true)
        . "\n";
}

echo "\n";

if ($failureCount === 0) {
    echo "All password-reset validation tests passed.\n";
    exit(0);
}

echo "{$failureCount} password-reset validation test(s) failed.\n";
exit(1);