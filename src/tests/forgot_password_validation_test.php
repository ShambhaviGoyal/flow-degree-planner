<?php

require_once __DIR__ . '/../backend/features/password-recovery/forgot_password_validation.php';

$testCases = [
    [
        'name' => 'accepts a valid UB email',
        'email' => 'student@buffalo.edu',
        'expected' => null,
    ],
    [
        'name' => 'accepts an uppercase UB domain',
        'email' => 'student@BUFFALO.EDU',
        'expected' => null,
    ],
    [
        'name' => 'rejects an empty email',
        'email' => '',
        'expected' => 'Email address is required.',
    ],
    [
        'name' => 'rejects an email containing only spaces',
        'email' => '   ',
        'expected' => 'Email address is required.',
    ],
    [
        'name' => 'rejects a non-UB email',
        'email' => 'student@gmail.com',
        'expected' => 'Enter a valid @buffalo.edu email address.',
    ],
    [
        'name' => 'rejects a malformed UB email',
        'email' => 'student@buffalo',
        'expected' => 'Enter a valid @buffalo.edu email address.',
    ],
    [
        'name' => 'rejects a UB subdomain',
        'email' => 'student@mail.buffalo.edu',
        'expected' => 'Enter a valid @buffalo.edu email address.',
    ],
    [
        'name' => 'rejects a misleading domain suffix',
        'email' => 'student@buffalo.edu.example.com',
        'expected' => 'Enter a valid @buffalo.edu email address.',
    ],
];

$failureCount = 0;

foreach ($testCases as $testCase) {
    $actual = validateForgotPasswordEmail($testCase['email']);

    if ($actual === $testCase['expected']) {
        echo "[PASS] {$testCase['name']}\n";
        continue;
    }

    $failureCount++;

    echo "[FAIL] {$testCase['name']}\n";
    echo '  Expected: ' . var_export($testCase['expected'], true) . "\n";
    echo '  Actual:   ' . var_export($actual, true) . "\n";
}

echo "\n";

if ($failureCount === 0) {
    echo "All forgot-password validation tests passed.\n";
    exit(0);
}

echo "{$failureCount} forgot-password validation test(s) failed.\n";
exit(1);