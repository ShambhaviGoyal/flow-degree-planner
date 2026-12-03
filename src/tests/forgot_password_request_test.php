<?php

require_once __DIR__ . '/../backend/features/password-recovery/forgot_password_request.php';

$testCases = [
    [
        'name' => 'accepts a valid UB recovery request',
        'input' => ['email' => 'student@buffalo.edu'],
        'expectedSuccess' => true,
        'expectedMessage' => 'Your recovery request has been received.',
        'expectedOtpRequest' => true,
    ],
    [
        'name' => 'accepts uppercase UB email characters',
        'input' => ['email' => 'STUDENT@BUFFALO.EDU'],
        'expectedSuccess' => true,
        'expectedMessage' => 'Your recovery request has been received.',
        'expectedOtpRequest' => true,
    ],
    [
        'name' => 'uses the generic response for an unregistered UB email',
        'input' => ['email' => 'notregistered@buffalo.edu'],
        'expectedSuccess' => true,
        'expectedMessage' => 'Your recovery request has been received.',
        'expectedOtpRequest' => true,
    ],
    [
        'name' => 'rejects a missing email field',
        'input' => [],
        'expectedSuccess' => false,
        'expectedMessage' => 'Email address is required.',
        'expectedOtpRequest' => false,
    ],
    [
        'name' => 'rejects an empty email',
        'input' => ['email' => ''],
        'expectedSuccess' => false,
        'expectedMessage' => 'Email address is required.',
        'expectedOtpRequest' => false,
    ],
    [
        'name' => 'rejects a non-UB email',
        'input' => ['email' => 'student@gmail.com'],
        'expectedSuccess' => false,
        'expectedMessage' => 'Enter a valid @buffalo.edu email address.',
        'expectedOtpRequest' => false,
    ],
    [
        'name' => 'rejects a malformed email',
        'input' => ['email' => 'student@buffalo'],
        'expectedSuccess' => false,
        'expectedMessage' => 'Enter a valid @buffalo.edu email address.',
        'expectedOtpRequest' => false,
    ],
];

$failureCount = 0;

foreach ($testCases as $testCase) {
    $requestedEmails = [];

    $requestOtp = function (
        string $email
    ) use (&$requestedEmails): void {
        $requestedEmails[] = $email;
    };

    $result = processForgotPasswordRequest(
        $testCase['input'],
        $requestOtp
    );

    $successMatches =
        $result['success'] === $testCase['expectedSuccess'];

    $messageMatches =
        $result['message'] === $testCase['expectedMessage'];

    $otpRequestMatches =
        (count($requestedEmails) === 1)
        === $testCase['expectedOtpRequest'];

    if (
        $successMatches
        && $messageMatches
        && $otpRequestMatches
    ) {
        echo "[PASS] {$testCase['name']}\n";
        continue;
    }

    $failureCount++;

    echo "[FAIL] {$testCase['name']}\n";
    echo '  Expected success: '
        . var_export($testCase['expectedSuccess'], true)
        . "\n";
    echo '  Actual success:   '
        . var_export($result['success'], true)
        . "\n";
    echo "  Expected message: {$testCase['expectedMessage']}\n";
    echo "  Actual message:   {$result['message']}\n";
    echo '  Expected OTP request: '
        . var_export($testCase['expectedOtpRequest'], true)
        . "\n";
    echo '  Actual OTP requests:  '
        . count($requestedEmails)
        . "\n";
}

echo "\n";

if ($failureCount === 0) {
    echo "All forgot-password request tests passed.\n";
    exit(0);
}

echo "{$failureCount} forgot-password request test(s) failed.\n";
exit(1);